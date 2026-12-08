<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClaimDocument extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'claim_id', 'uploaded_by', 'category', 'original_name',
        'stored_path', 'mime_type', 'file_size',
    ];

    protected $hidden = ['stored_path'];

    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'file_size' => 'integer',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
