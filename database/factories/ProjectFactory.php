<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'slug' => $this->faker->unique()->slug(2),
            'constitution' => $this->faker->paragraph(),
            'domain_scope' => '產品售後、保固與維修相關問題',
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
            'settings' => [],
            'is_active' => true,
        ];
    }
}
