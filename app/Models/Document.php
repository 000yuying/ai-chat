<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmbeddingStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['title', 'source', 'metadata', 'embedding_status'];

    protected function casts(): array
    {
        return [
            'metadata'         => 'array',
            'embedding_status' => EmbeddingStatus::class,
        ];
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_document')
            ->withPivot('priority')
            ->withTimestamps();
    }
}
