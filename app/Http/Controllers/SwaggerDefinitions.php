<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    title: 'AI Chat API',
    version: '1.0.0',
    description: 'RAG-based AI chat platform with multi-tenant project isolation.',
)]
#[OA\Server(url: '/api', description: 'API base path')]
#[OA\Schema(
    schema: 'EmbeddingStatus',
    type: 'string',
    enum: ['pending', 'processing', 'completed', 'failed'],
)]
#[OA\Schema(
    schema: 'Document',
    required: ['id', 'title', 'embedding_status'],
    properties: [
        new OA\Property(property: 'id', type: 'string', format: 'uuid',
            example: '0196f3a2-1234-7000-8000-abcdef012345'),
        new OA\Property(property: 'title', type: 'string', example: '產品說明書'),
        new OA\Property(property: 'embedding_status', ref: '#/components/schemas/EmbeddingStatus'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ValidationError',
    properties: [
        new OA\Property(property: 'message', type: 'string',
            example: 'The given data was invalid.'),
        new OA\Property(property: 'errors', type: 'object',
            example: ['title' => ['The title field is required.']]),
    ],
    type: 'object',
)]
class SwaggerDefinitions {}
