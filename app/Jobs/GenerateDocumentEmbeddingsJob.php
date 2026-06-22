<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use App\Rag\EmbeddingService;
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
        public readonly Project $project,
    ) {}

    public function handle(): void
    {
        if ($this->project->openai_api_key === null) {
            $this->fail(new EmbeddingException("Project {$this->project->id} has no OpenAI API key."));
            return;
        }

        (new EmbeddingService($this->project))->chunkAndEmbed($this->document);
    }
}
