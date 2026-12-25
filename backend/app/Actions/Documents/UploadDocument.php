<?php

namespace App\Actions\Documents;

use App\Enums\DocumentCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class UploadDocument
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Claim $claim, UploadedFile $file, DocumentCategory $category, User $actor): ClaimDocument
    {
        $disk = Storage::disk('documents');
        $storedPath = null;

        try {
            return DB::transaction(function () use ($claim, $file, $category, $actor, $disk, &$storedPath) {
                $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);

                if ($claim->status->isFinal()) {
                    throw new ConflictHttpException('Aucun document ne peut être ajouté à un dossier clôturé ou annulé.');
                }

                // Le nom stocké est généré : rien de ce que l'utilisateur envoie ne devient un chemin
                $mime = (string) $file->getMimeType();
                $extension = ClaimDocument::MIME_EXTENSIONS[$mime] ?? 'bin';
                $storedPath = $disk->putFileAs("claims/{$claim->id}", $file, Str::uuid().'.'.$extension);

                $document = $claim->documents()->create([
                    'uploaded_by' => $actor->id,
                    'category' => $category,
                    'original_name' => $this->cleanName($file->getClientOriginalName()),
                    'stored_path' => $storedPath,
                    'mime_type' => $mime,
                    'file_size' => $file->getSize(),
                ]);

                $this->audit->record('document.uploaded', $document, null, [
                    'claim_number' => $claim->claim_number,
                    'category' => $category->value,
                ], $actor);

                return $document;
            });
        } catch (Throwable $e) {
            // Aucun fichier orphelin si l'enregistrement en base échoue
            if ($storedPath) {
                $disk->delete($storedPath);
            }

            throw $e;
        }
    }

    /** Nom d'affichage : sans séparateur de chemin ni caractère de contrôle, 255 caractères au plus. */
    private function cleanName(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $name) ?? '';
        $clean = Str::limit(trim($clean), 255, '');

        return $clean !== '' ? $clean : 'document';
    }
}