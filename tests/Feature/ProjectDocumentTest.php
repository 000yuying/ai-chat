<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Tenancy\ProjectContext;
use Illuminate\Database\QueryException;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ProjectDocumentTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_belongs_to_many_with_priority_pivot(): void
    {
        // 以 owner 連線建立資料，確保 owner 連線的 transaction 內可見
        $project = Project::on('pgsql_owner')->create(Project::factory()->make()->toArray());
        $doc = Document::on('pgsql_owner')->create(Document::factory()->make()->toArray());

        // 設定情境：Task 4 為 project_document 加 WITH CHECK 後，寫入須屬當前專案
        app(ProjectContext::class)->setProject($project);
        ProjectDocument::on('pgsql_owner')->create([
            'project_id' => $project->id,
            'document_id' => $doc->id,
            'priority' => 5,
        ]);

        // 走 owner 連線讀取，不受 Task 4 RLS 影響
        $loaded = Document::on('pgsql_owner')->with('projects')->find($doc->id);

        $this->assertCount(1, $loaded->projects);
        $this->assertSame($project->id, $loaded->projects->first()->id);
        $this->assertSame(5, (int) $loaded->projects->first()->pivot->priority);
    }

    public function test_pivot_has_uuid_v7_and_unique_constraint(): void
    {
        $project = Project::factory()->create();
        $doc = Document::factory()->create();

        app(ProjectContext::class)->setProject($project);
        $pivot = ProjectDocument::create([
            'project_id' => $project->id,
            'document_id' => $doc->id,
            'priority' => 0,
        ]);

        $this->assertSame('7', $pivot->id[14]);

        // 重複 (project_id, document_id) 應違反 unique
        $this->expectException(QueryException::class);
        ProjectDocument::create([
            'project_id' => $project->id,
            'document_id' => $doc->id,
            'priority' => 1,
        ]);
    }
}
