<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentChunk> */
class DocumentChunkFactory extends Factory
{
    protected $model = DocumentChunk::class;

    public function definition(): array
    {
        return [
            'chunk_index' => 0,
            'content' => $this->faker->paragraph(),
            'metadata' => null,
        ];
    }
}
