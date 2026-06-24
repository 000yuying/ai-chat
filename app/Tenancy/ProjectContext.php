<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Project;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

class ProjectContext
{
    private ?string $projectId = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function setProject(Project|string $project): void
    {
        $id = $project instanceof Project ? $project->id : $project;
        if (! Str::isUuid($id)) {
            throw new \InvalidArgumentException("Invalid project id for tenant context: {$id}");
        }
        $this->projectId = $id;
        $this->connection->statement("set app.current_project_id = '{$id}'");
    }

    #[\NoDiscard]
    public function currentId(): ?string
    {
        return $this->projectId;
    }

    public function forget(): void
    {
        $this->projectId = null;
        $this->connection->statement("set app.current_project_id = ''");
    }
}
