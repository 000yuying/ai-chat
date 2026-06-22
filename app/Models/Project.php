<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'name', 'slug', 'constitution', 'domain_scope', 'rejection_tone', 'settings', 'is_active', 'openai_api_key',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'openai_api_key' => 'encrypted',
        ];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'project_document')
            ->withPivot('priority')
            ->withTimestamps();
    }
}
