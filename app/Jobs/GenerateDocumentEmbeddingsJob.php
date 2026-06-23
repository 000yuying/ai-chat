<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EmbeddingStatus;
use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use App\Rag\EmbeddingService;
use App\Tenancy\ProjectContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateDocumentEmbeddingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly Document $document,
        public readonly Project  $project,
    ) {}

    public function handle(): void
    {
        if ($this->project->openai_api_key === null) {
            $this->fail(new EmbeddingException("Project {$this->project->id} has no OpenAI API key."));
            return;
        }

        $context = app(ProjectContext::class);
        $context->setProject($this->project);

        try {
            $this->document->update(['embedding_status' => EmbeddingStatus::Processing]);
            (new EmbeddingService($this->project))->chunkAndEmbed($this->document);
            $this->document->update(['embedding_status' => EmbeddingStatus::Completed]);
        } finally {
            $context->forget();
        }
    }

    public function failed(\Throwable $e): void
    {
        $context = app(ProjectContext::class);
        $context->setProject($this->project);
        try {
            $this->document->update(['embedding_status' => EmbeddingStatus::Failed]);
        } finally {
            $context->forget();
        }
    }
}

