<?php

declare(strict_types=1);

return [
    'embedding_dimensions'   => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536),
    'priority_boost'         => (float) env('RAG_PRIORITY_BOOST', 0.1),
    'candidate_limit'        => (int) env('RAG_CANDIDATE_LIMIT', 50),
    'high_score_threshold'   => (float) env('RAG_HIGH_SCORE_THRESHOLD', 0.7),
    'uncertain_score_threshold' => (float) env('RAG_UNCERTAIN_SCORE_THRESHOLD', 0.4),
];
