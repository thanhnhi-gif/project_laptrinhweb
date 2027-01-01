<?php

declare(strict_types=1);

namespace Modules\Documents\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    public const STATUS_RECEIVING = 'RECEIVING';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_READY = 'READY';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_HISTORICAL = 'HISTORICAL';

    protected $table = 'doc_versions';

    protected $fillable = [
        'document_id',
        'version_number',
        'private_storage_uri',
        'file_hash_sha256',
        'mime_type',
        'file_size_bytes',
        'change_reason',
        'parse_status',
        'markdown_content',
        'parser_warning',
        'metadata_json',
        'idempotency_key',
        'created_by',
    ];

    protected $casts = [
        'document_id' => 'integer',
        'version_number' => 'integer',
        'file_size_bytes' => 'integer',
        'metadata_json' => 'array',
        'created_by' => 'integer',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForDocument(Builder $query, int $documentId): Builder
    {
        return $query->where('document_id', $documentId);
    }

    public function isReady(): bool
    {
        return $this->parse_status === self::STATUS_READY;
    }

    public function isCurrent(): bool
    {
        return $this->document !== null
            && (int) $this->document->current_version_id === (int) $this->getKey();
    }
}