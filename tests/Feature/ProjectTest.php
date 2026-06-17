<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_project_is_created_with_uuid_v7_and_casts(): void
    {
        $project = Project::factory()->create([
            'name' => 'Travel',
            'slug' => 'travel',
            'settings' => ['tone' => 'friendly'],
        ]);

        // UUIDv7：版本碼（第 15 個字元，索引 14）為 '7'
        $this->assertSame('7', $project->id[14]);
        $this->assertIsArray($project->settings);
        $this->assertSame('friendly', $project->settings['tone']);
        $this->assertTrue($project->is_active);
    }

    public function test_projects_are_not_rls_restricted(): void
    {
        Project::factory()->count(3)->create();
        // 未設定任何專案情境，projects 仍應全部可見（無 RLS）
        $this->assertSame(3, Project::query()->count());
    }
}
