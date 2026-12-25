<?php

namespace App\Http\Requests\Documents;

use App\Enums\DocumentCategory;
use App\Enums\UserRole;
use App\Models\ClaimDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('uploadDocument', $this->route('claim'));
    }

    public function rules(): array
    {
        $categories = $this->user()->hasRole(UserRole::Expert)
            ? DocumentCategory::expertUploadable()
            : DocumentCategory::cases();

        return [
            // « mimetypes » compare le type détecté sur le contenu, pas celui annoncé par le navigateur
            'file' => [
                'required', 'file', 'max:10240',
                'mimetypes:'.implode(',', array_keys(ClaimDocument::MIME_EXTENSIONS)),
            ],
            'category' => ['required', Rule::enum(DocumentCategory::class)->only($categories)],
        ];
    }
}