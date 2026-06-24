<?php

declare(strict_types=1);

namespace App\Documents;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StoreDocumentAction
{
    #[\NoDiscard]
    public function execute(Project $project, string $title, string $source, int $priority = 0): Document
    {
        $document = DB::transaction(function () use ($project, $title, $source, $priority): Document {
            $doc = Document::create([
                'title'            => $title,
                'source'           => $source,
                'embedding_status' => EmbeddingStatus::Pending,
            ]);

            DB::table('project_document')->insert([
                'id'          => Str::orderedUuid()->toString(),
                'project_id'  => $project->id,
                'document_id' => $doc->id,
                'priority'    => $priority,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            return $doc;
        });

        GenerateDocumentEmbeddingsJob::dispatch($document->id, $project->id);

        return $document;
    }
}
