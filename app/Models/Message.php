<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageRole;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToProject;
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'conversation_id', 'project_id', 'role', 'content', 'max_retrieval_score', 'usage',
    ];

    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'usage' => 'array',
            'max_retrieval_score' => 'float',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
