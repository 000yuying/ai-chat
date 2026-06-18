<?php

declare(strict_types=1);

return [
    'embedding_dimensions' => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536),
    'priority_boost' => (float) env('RAG_PRIORITY_BOOST', 0.1),
    'candidate_limit' => (int) env('RAG_CANDIDATE_LIMIT', 50),
];
