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

class GenerateDocumentEmbeddingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $documentId,
        public readonly string $projectId,
    ) {}

    public function handle(): void
    {
        // Resolve Project without RLS (no GUC set yet) via pgsql_owner connection
        $project = Project::on('pgsql_owner')->findOrFail($this->projectId);

        if ($project->openai_api_key === null) {
            $this->fail(new EmbeddingException("Project {$project->id} has no OpenAI API key."));
            return;
        }

        $context = app(ProjectContext::class);
        $context->setProject($project);

        try {
            // GUC is now set; RLS will allow app_user to access the document
            $document = Document::findOrFail($this->documentId);
            $document->update(['embedding_status' => EmbeddingStatus::Processing]);
            (new EmbeddingService($project))->chunkAndEmbed($document);
            $document->update(['embedding_status' => EmbeddingStatus::Completed]);
        } catch (\Throwable $e) {
            Document::find($this->documentId)?->update(['embedding_status' => EmbeddingStatus::Failed]);
            throw $e;
        } finally {
            $context->forget();
        }
    }

    public function failed(\Throwable $e): void
    {
        $project = Project::on('pgsql_owner')->find($this->projectId);
        if (! $project) {
            return;
        }

        $context = app(ProjectContext::class);
        $context->setProject($project);
        try {
            Document::find($this->documentId)?->update(['embedding_status' => EmbeddingStatus::Failed]);
        } finally {
            $context->forget();
        }
    }
}

