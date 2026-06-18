<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Project;
use App\Tenancy\ProjectContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToProject
{
    public static function bootBelongsToProject(): void
    {
        static::addGlobalScope('project', function (Builder $builder): void {
            $projectId = app(ProjectContext::class)->currentId();
            if ($projectId !== null) {
                $builder->where($builder->getModel()->getTable().'.project_id', $projectId);
            }
        });

        static::creating(function (Model $model): void {
            if (empty($model->getAttribute('project_id'))) {
                $projectId = app(ProjectContext::class)->currentId();
                if ($projectId !== null) {
                    $model->setAttribute('project_id', $projectId);
                }
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
