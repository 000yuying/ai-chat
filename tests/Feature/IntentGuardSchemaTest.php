<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class IntentGuardSchemaTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_project_has_domain_scope_column_and_is_fillable(): void
    {
        $project = Project::factory()->create(['domain_scope' => '只回答訂單查詢']);

        $this->assertSame('只回答訂單查詢', $project->fresh()->domain_scope);
    }

    public function test_factory_sets_a_default_domain_scope(): void
    {
        $project = Project::factory()->create();

        $this->assertNotSame('', $project->domain_scope);
    }
}
