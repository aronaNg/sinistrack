<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documents\DeleteDocument;
use App\Actions\Documents\UploadDocument;
use App\Enums\DocumentCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\StoreDocumentRequest;
use App\Http\Resources\ClaimDocumentResource;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request, Claim $claim): AnonymousResourceCollection
    {
        Gate::authorize('view', $claim);

        $request->validate(['category' => ['nullable', Rule::enum(DocumentCategory::class)]]);

        $documents = $claim->documents()
            ->with('uploader:id,first_name,last_name,role')
            ->when($request->query('category'), fn (Builder $q, string $category) => $q->where('category', $category))
            ->latest('id')
            ->get();

        return ClaimDocumentResource::collection($documents);
    }

    public function store(StoreDocumentRequest $request, Claim $claim, UploadDocument $action): ClaimDocumentResource
    {
        $document = $action->handle(
            $claim,
            $request->file('file'),
            DocumentCategory::from($request->validated('category')),
            $request->user(),
        );

        return new ClaimDocumentResource($document->load('uploader:id,first_name,last_name,role'));
    }

    /** Téléchargement en pièce jointe, après contrôle des droits sur le dossier, et audité. */
    public function download(Request $request, ClaimDocument $document, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = Storage::disk('documents');
        abort_unless($disk->exists($document->stored_path), 404, 'Fichier introuvable.');

        $audit->record('document.downloaded', $document, null, [
            'claim_number' => $document->claim->claim_number,
        ], $request->user());

        return $disk->download($document->stored_path, $document->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, ClaimDocument $document, DeleteDocument $action): Response
    {
        Gate::authorize('delete', $document);

        $action->handle($document, $request->user());

        return response()->noContent();
    }
}