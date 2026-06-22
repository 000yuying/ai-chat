<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use App\Rag\EmbeddingService;
use Illuminate\Console\Command;

class RagEmbedCommand extends Command
{
    protected $signature   = 'rag:embed {document_id} {project_id}';
    protected $description = 'Re-generate embeddings for a document synchronously';

    public function handle(): int
    {
        $document = Document::findOrFail($this->argument('document_id'));
        $project  = Project::findOrFail($this->argument('project_id'));

        if ($project->openai_api_key === null) {
            $this->error("Project {$project->id} has no OpenAI API key.");

            return Command::FAILURE;
        }

        (new EmbeddingService($project))->chunkAndEmbed($document);

        $this->info("Embeddings generated for document {$document->id}.");

        return Command::SUCCESS;
    }
}
