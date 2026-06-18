<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pgvector\Laravel\Vector;

/**
 * @property float|null $similarity cosine similarity computed by SQL (1 - cosine_distance)
 * @property float|null $final_score similarity + priority × boost, set in-memory by RetrievalService
 * @property int|null $priority project_document.priority joined by RetrievalService
 */
class DocumentChunk extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['document_id', 'chunk_index', 'content', 'metadata', 'embedding'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'chunk_index' => 'integer',
            'embedding' => Vector::class,
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
