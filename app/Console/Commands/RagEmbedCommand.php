<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Console\Command;

class RagEmbedCommand extends Command
{
    protected $signature   = 'rag:embed {document_id} {project_id}';
    protected $description = 'Dispatch embedding job for a document';

    public function handle(): int
    {
        $document = Document::findOrFail($this->argument('document_id'));
        $project  = Project::findOrFail($this->argument('project_id'));

        if ($project->openai_api_key === null) {
            $this->error("Project {$project->id} has no OpenAI API key.");

            return Command::FAILURE;
        }

        GenerateDocumentEmbeddingsJob::dispatch($document->id, $project->id);

        $this->info("Embedding job dispatched for document {$document->id}.");

        return Command::SUCCESS;
    }
}
