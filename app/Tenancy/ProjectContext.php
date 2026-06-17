<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Project;
use Illuminate\Database\ConnectionInterface;

class ProjectContext
{
    private ?string $projectId = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function setProject(Project|string $project): void
    {
        $id = $project instanceof Project ? $project->id : $project;
        $this->projectId = $id;
        $this->connection->statement("set app.current_project_id = '{$id}'");
    }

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
