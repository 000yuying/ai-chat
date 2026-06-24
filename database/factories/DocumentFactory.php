<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EmbeddingStatus;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Document> */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'title'             => $this->faker->sentence(3),
            'source'            => $this->faker->url(),
            'metadata'          => [],
            'embedding_status'  => EmbeddingStatus::Pending,
        ];
    }
}
