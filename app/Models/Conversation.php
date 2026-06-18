<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use BelongsToProject;
    use HasFactory;
    use HasUuids;

    protected $fillable = ['project_id', 'external_user_id', 'context_summary'];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
