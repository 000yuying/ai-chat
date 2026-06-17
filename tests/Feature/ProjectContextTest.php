<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ProjectContextTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_set_project_sets_db_guc_and_current_id(): void
    {
        $id = (string) Str::uuid();
        $context = app(ProjectContext::class);

        $context->setProject($id);

        $this->assertSame($id, $context->currentId());
        $this->assertSame($id, DB::scalar("select current_setting('app.current_project_id', true)"));
    }

    public function test_forget_clears_context(): void
    {
        $context = app(ProjectContext::class);
        $context->setProject((string) Str::uuid());
        $context->forget();

        $this->assertNull($context->currentId());
        $this->assertSame('', DB::scalar("select current_setting('app.current_project_id', true)"));
    }
}
