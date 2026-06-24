<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class RagRlsIsolationTest extends TestCase
{
    use RefreshDatabaseForOwner;

    /** projects 無 RLS → app_user 可直接建 */
    private function makeProject(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::insert(
            'insert into projects (id,name,slug,constitution,rejection_tone,settings,is_active,created_at,updated_at)
             values (?,?,?,?,?,?,?,now(),now())',
            [$id, $slug, $slug, '', '', '{}', true],
        );

        return $id;
    }

    /**
     * 全程 app_user(預設連線)單一交易：設情境 → 建 document/chunk/pivot。
     * documents/chunks 的 WITH CHECK(true) 允許插入；pivot WITH CHECK 比對情境。
     * 回傳 [docId, chunkId]。
     */
    private function seedLinkedDoc(string $projectId, string $slug): array
    {
        DB::statement("set app.current_project_id = '{$projectId}'");
        $docId = (string) Str::uuid();
        $chunkId = (string) Str::uuid();

        DB::insert(
            'insert into documents (id,title,metadata,source,created_at,updated_at) values (?,?,?,?,now(),now())',
            [$docId, 'doc-'.$slug, '{}', 'test'],
        );
        DB::insert(
            'insert into document_chunks (id,document_id,chunk_index,content,created_at,updated_at)
             values (?,?,?,?,now(),now())',
            [$chunkId, $docId, 0, 'content-'.$slug],
        );
        DB::insert(
            'insert into project_document (id,project_id,document_id,priority,created_at,updated_at)
             values (?,?,?,?,now(),now())',
            [(string) Str::uuid(), $projectId, $docId, 0],
        );

        return [$docId, $chunkId];
    }

    public function test_chunks_isolated_by_project_via_pivot(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');
        [, $chunkA] = $this->seedLinkedDoc($a, 'a');
        [, $chunkB] = $this->seedLinkedDoc($b, 'b');

        DB::statement("set app.current_project_id = '{$a}'");
        $rows = DB::select('select id from document_chunks');
        $this->assertCount(1, $rows);
        $this->assertSame($chunkA, $rows[0]->id);

        DB::statement("set app.current_project_id = '{$b}'");
        $rows = DB::select('select id from document_chunks');
        $this->assertCount(1, $rows);
        $this->assertSame($chunkB, $rows[0]->id);
    }

    public function test_documents_isolated_by_project_via_pivot(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');
        [$docA] = $this->seedLinkedDoc($a, 'a');
        $this->seedLinkedDoc($b, 'b');

        DB::statement("set app.current_project_id = '{$a}'");
        $rows = DB::select('select id from documents');
        $this->assertCount(1, $rows);
        $this->assertSame($docA, $rows[0]->id);
    }

    public function test_no_context_means_no_rows(): void
    {
        $a = $this->makeProject('a');
        $this->seedLinkedDoc($a, 'a');

        DB::statement("set app.current_project_id = ''");
        $this->assertCount(0, DB::select('select 1 from document_chunks'));
        $this->assertCount(0, DB::select('select 1 from documents'));
    }

    public function test_project_document_scoped_by_project_id(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $docA = Document::factory()->create();
        $docB = Document::factory()->create();

        app(ProjectContext::class)->setProject($a);
        ProjectDocument::create(['project_id' => $a->id, 'document_id' => $docA->id, 'priority' => 0]);
        app(ProjectContext::class)->setProject($b);
        ProjectDocument::create(['project_id' => $b->id, 'document_id' => $docB->id, 'priority' => 0]);

        // 情境 = B：只見 B 的 pivot
        $this->assertSame(1, ProjectDocument::query()->count());
        app(ProjectContext::class)->setProject($a);
        $this->assertSame(1, ProjectDocument::query()->count());
    }

    public function test_deleting_document_cascades_chunks_and_pivot(): void
    {
        // 純 FK cascade：全程 owner 單一連線（繞過 RLS，與隔離無關）
        $owner = DB::connection('pgsql_owner');
        $projectId = (string) Str::uuid();
        $docId = (string) Str::uuid();
        $chunkId = (string) Str::uuid();

        $owner->insert(
            'insert into projects (id,name,slug,constitution,rejection_tone,settings,is_active,created_at,updated_at)
             values (?,?,?,?,?,?,?,now(),now())',
            [$projectId, 'x', 'x', '', '', '{}', true],
        );
        $owner->insert('insert into documents (id,title,metadata,source,created_at,updated_at) values (?,?,?,?,now(),now())', [$docId, 'd', '{}', 'test']);
        $owner->insert('insert into document_chunks (id,document_id,chunk_index,content,created_at,updated_at) values (?,?,?,?,now(),now())', [$chunkId, $docId, 0, 'c']);
        $owner->insert('insert into project_document (id,project_id,document_id,priority,created_at,updated_at) values (?,?,?,?,now(),now())', [(string) Str::uuid(), $projectId, $docId, 0]);

        $owner->delete('delete from documents where id = ?', [$docId]);

        $this->assertCount(0, $owner->select('select 1 from document_chunks where id = ?', [$chunkId]));
        $this->assertCount(0, $owner->select('select 1 from project_document where document_id = ?', [$docId]));
    }
}
