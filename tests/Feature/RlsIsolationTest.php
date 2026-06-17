<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class RlsIsolationTest extends TestCase
{
    use RefreshDatabaseForOwner;

    private function makeProject(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::insert(
            'insert into projects (id, name, slug, constitution, rejection_tone, settings, is_active, created_at, updated_at)
             values (?, ?, ?, ?, ?, ?, ?, now(), now())',
            [$id, $slug, $slug, '', '', '{}', true],
        );

        return $id;
    }

    private function insertConversation(string $projectId): void
    {
        DB::insert(
            'insert into conversations (id, project_id, created_at, updated_at) values (?, ?, now(), now())',
            [(string) Str::uuid(), $projectId],
        );
    }

    public function test_rls_isolates_conversations_at_db_layer(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');

        DB::statement("set app.current_project_id = '{$a}'");
        $this->insertConversation($a);
        DB::statement("set app.current_project_id = '{$b}'");
        $this->insertConversation($b);

        // 目前情境 = B：只看得到 B 的對話
        $rows = DB::select('select project_id from conversations');
        $this->assertCount(1, $rows);
        $this->assertSame($b, $rows[0]->project_id);

        // 切回 A：只看得到 A 的
        DB::statement("set app.current_project_id = '{$a}'");
        $rows = DB::select('select project_id from conversations');
        $this->assertCount(1, $rows);
        $this->assertSame($a, $rows[0]->project_id);
    }

    public function test_no_context_means_no_rows_visible(): void
    {
        $a = $this->makeProject('a');
        DB::statement("set app.current_project_id = '{$a}'");
        $this->insertConversation($a);

        // 清除情境：安全預設 = 看不到任何列
        DB::statement("set app.current_project_id = ''");
        $this->assertCount(0, DB::select('select 1 from conversations'));
    }
}
