<?php

namespace Tests\Feature\Documents;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\DocumentCategory;
use App\Enums\UserRole;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Expert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
    }

    private function upload(Claim $claim, UploadedFile $file, string $category = 'photo'): TestResponse
    {
        return $this->post(
            "/api/v1/claims/{$claim->id}/documents",
            ['file' => $file, 'category' => $category],
            ['Accept' => 'application/json'],
        );
    }

    /** @param array<string, mixed> $overrides */
    private function storedDocument(Claim $claim, array $overrides = []): ClaimDocument
    {
        $document = ClaimDocument::factory()->create(array_merge(['claim_id' => $claim->id], $overrides));
        Storage::disk('documents')->put($document->stored_path, 'contenu binaire');

        return $document;
    }

    private function assignExpert(Claim $claim, ?Expert $expert = null, AssignmentStatus $status = AssignmentStatus::Planned): Expert
    {
        $expert ??= Expert::factory()->create();
        Assignment::factory()->create(['claim_id' => $claim->id, 'expert_id' => $expert->id, 'status' => $status]);

        return $expert;
    }

    private function openClaim(): Claim
    {
        return Claim::factory()->create(['status' => ClaimStatus::UnderAnalysis]);
    }

    // --- Dépôt ---

    public function test_manager_uploads_a_photo_with_a_generated_private_name(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();

        $this->upload($claim, UploadedFile::fake()->image('Constat 2026.jpg', 800, 600))
            ->assertCreated()
            ->assertJsonPath('data.category', 'photo')
            ->assertJsonPath('data.original_name', 'Constat 2026.jpg')
            ->assertJsonPath('data.mime_type', 'image/jpeg')
            ->assertJsonPath('data.uploaded_by.id', $manager->id)
            ->assertJsonMissingPath('data.stored_path');

        $document = ClaimDocument::firstOrFail();

        Storage::disk('documents')->assertExists($document->stored_path);
        $this->assertStringStartsWith("claims/{$claim->id}/", $document->stored_path);
        $this->assertStringEndsWith('.jpg', $document->stored_path);
        $this->assertStringNotContainsString('Constat', $document->stored_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.uploaded', 'user_id' => $manager->id]);
    }

    public function test_manager_uploads_a_pdf_quote(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();

        $this->upload($claim, UploadedFile::fake()->create('devis.pdf', 120, 'application/pdf'), 'quote')
            ->assertCreated()
            ->assertJsonPath('data.category', 'quote')
            ->assertJsonPath('data.mime_type', 'application/pdf');

        $this->assertStringEndsWith('.pdf', ClaimDocument::firstOrFail()->stored_path);
    }

    public function test_dangerous_file_types_are_refused(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();

        foreach ([
            ['virus.exe', 'application/x-msdownload'],
            ['logo.svg', 'image/svg+xml'],
            ['page.html', 'text/html'],
            ['shell.php', 'application/x-php'],
        ] as [$name, $mime]) {
            $this->upload($claim, UploadedFile::fake()->create($name, 10, $mime))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('file');
        }

        $this->assertDatabaseCount('claim_documents', 0);
    }

    public function test_the_real_content_is_checked_not_the_extension(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();

        // Un script PHP renommé en .jpg, avec un type annoncé « image/jpeg »
        $path = tempnam(sys_get_temp_dir(), 'spoof');
        file_put_contents($path, '<?php system($_GET["cmd"]); ?>');
        $file = new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);

        $this->upload($claim, $file)->assertUnprocessable()->assertJsonValidationErrors('file');

        @unlink($path);
        $this->assertDatabaseCount('claim_documents', 0);
    }

    public function test_files_over_ten_megabytes_are_refused(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();

        $this->upload($claim, UploadedFile::fake()->create('gros.pdf', 10241, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_category_is_required_and_must_exist(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();
        $file = fn () => UploadedFile::fake()->image('a.jpg');

        $this->upload($claim, $file(), 'selfie')->assertJsonValidationErrors('category');
        $this->post("/api/v1/claims/{$claim->id}/documents", ['file' => $file()], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('category');
    }

    public function test_supervisor_and_unassigned_expert_cannot_upload(): void
    {
        $claim = $this->openClaim();

        $this->signIn(UserRole::Supervisor);
        $this->upload($claim, UploadedFile::fake()->image('a.jpg'))->assertForbidden();

        $this->signInAsExpert();
        $this->upload($claim, UploadedFile::fake()->image('a.jpg'))->assertForbidden();

        $this->assertDatabaseCount('claim_documents', 0);
    }

    public function test_assigned_expert_uploads_photos_and_reports_but_not_invoices(): void
    {
        $claim = $this->openClaim();
        $expert = $this->assignExpert($claim);
        $this->actingAs($expert->user);

        $this->upload($claim, UploadedFile::fake()->image('avant.jpg'), 'photo')->assertCreated();
        $this->upload($claim, UploadedFile::fake()->create('rapport.pdf', 80, 'application/pdf'), 'expert_report')->assertCreated();

        $this->upload($claim, UploadedFile::fake()->create('facture.pdf', 80, 'application/pdf'), 'invoice')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category');
        $this->upload($claim, UploadedFile::fake()->create('devis.pdf', 80, 'application/pdf'), 'quote')
            ->assertJsonValidationErrors('category');

        $this->assertDatabaseCount('claim_documents', 2);
    }

    public function test_documents_cannot_be_added_to_a_final_claim(): void
    {
        $this->signIn(UserRole::Manager);

        foreach ([ClaimStatus::Closed, ClaimStatus::Cancelled] as $status) {
            $claim = Claim::factory()->create(['status' => $status]);

            $this->upload($claim, UploadedFile::fake()->image('a.jpg'))->assertConflict();
        }

        $this->assertDatabaseCount('claim_documents', 0);
    }

    // --- Liste ---

    public function test_staff_and_assigned_expert_can_list_documents_but_not_others(): void
    {
        $claim = $this->openClaim();
        $this->storedDocument($claim, ['category' => DocumentCategory::Photo]);
        $this->storedDocument($claim, ['category' => DocumentCategory::Invoice]);
        $expert = $this->assignExpert($claim);

        $this->signIn(UserRole::Supervisor);
        $this->getJson("/api/v1/claims/{$claim->id}/documents")->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($expert->user);
        $this->getJson("/api/v1/claims/{$claim->id}/documents")->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs(Expert::factory()->create()->user);
        $this->getJson("/api/v1/claims/{$claim->id}/documents")->assertForbidden();
    }

    public function test_list_can_be_filtered_by_category_and_hides_deleted_documents(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();
        $photo = $this->storedDocument($claim, ['category' => DocumentCategory::Photo]);
        $this->storedDocument($claim, ['category' => DocumentCategory::Quote]);
        $this->storedDocument($claim, ['category' => DocumentCategory::Photo])->delete();

        $this->getJson("/api/v1/claims/{$claim->id}/documents?category=photo")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $photo->id);

        $this->getJson("/api/v1/claims/{$claim->id}/documents?category=nope")->assertJsonValidationErrors('category');
    }

    // --- Téléchargement ---

    public function test_authorized_users_download_the_file_as_an_attachment_and_it_is_audited(): void
    {
        $claim = $this->openClaim();
        $document = $this->storedDocument($claim, ['original_name' => 'plan.jpg']);
        $expert = $this->assignExpert($claim);

        $manager = $this->signIn(UserRole::Manager);
        $response = $this->get("/api/v1/documents/{$document->id}/download")
            ->assertOk()
            ->assertDownload('plan.jpg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('contenu binaire', $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document.downloaded', 'user_id' => $manager->id, 'entity_id' => $document->id,
        ]);

        $this->signIn(UserRole::Supervisor);
        $this->get("/api/v1/documents/{$document->id}/download")->assertOk();

        $this->actingAs($expert->user);
        $this->get("/api/v1/documents/{$document->id}/download")->assertOk();
    }

    public function test_unauthorized_users_cannot_download(): void
    {
        $document = $this->storedDocument($this->openClaim());

        $this->get("/api/v1/documents/{$document->id}/download")->assertUnauthorized();

        // Un expert non affecté ne peut pas deviner l'identifiant d'un document
        $this->signInAsExpert();
        $this->get("/api/v1/documents/{$document->id}/download")->assertForbidden();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'document.downloaded']);
    }

    public function test_download_of_a_missing_or_deleted_document_returns_404(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->openClaim();

        $missingFile = ClaimDocument::factory()->create(['claim_id' => $claim->id]);
        $this->get("/api/v1/documents/{$missingFile->id}/download")->assertNotFound();

        $deleted = $this->storedDocument($claim);
        $deleted->delete();
        $this->get("/api/v1/documents/{$deleted->id}/download")->assertNotFound();
    }

    // --- Suppression ---

    public function test_manager_deletes_a_document_logically_and_the_file_is_kept(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $document = $this->storedDocument($this->openClaim());

        $this->deleteJson("/api/v1/documents/{$document->id}")->assertNoContent();

        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->stored_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.deleted', 'user_id' => $manager->id]);
    }

    public function test_supervisor_cannot_delete_a_document(): void
    {
        $this->signIn(UserRole::Supervisor);
        $document = $this->storedDocument($this->openClaim());

        $this->deleteJson("/api/v1/documents/{$document->id}")->assertForbidden();

        $this->assertNotSoftDeleted($document);
    }

    public function test_expert_only_deletes_their_own_uploads(): void
    {
        $claim = $this->openClaim();
        $expert = $this->assignExpert($claim);
        $own = $this->storedDocument($claim, ['uploaded_by' => $expert->user_id]);
        $others = $this->storedDocument($claim);
        $this->actingAs($expert->user);

        $this->deleteJson("/api/v1/documents/{$others->id}")->assertForbidden();
        $this->deleteJson("/api/v1/documents/{$own->id}")->assertNoContent();

        $this->assertNotSoftDeleted($others);
        $this->assertSoftDeleted($own);
    }

    public function test_documents_of_a_final_claim_cannot_be_deleted(): void
    {
        $this->signIn(UserRole::Admin);
        $document = $this->storedDocument(Claim::factory()->create(['status' => ClaimStatus::Closed]));

        $this->deleteJson("/api/v1/documents/{$document->id}")->assertConflict();

        $this->assertNotSoftDeleted($document);
    }
}