<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MessageRole;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Message> */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'role' => MessageRole::User,
            'content' => $this->faker->sentence(),
            'max_retrieval_score' => null,
            'usage' => null,
        ];
    }
}
