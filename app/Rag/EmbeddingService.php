<?php

declare(strict_types=1);

namespace App\Rag;

use App\Exceptions\EmbeddingException;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Pgvector\Laravel\Vector;

class EmbeddingService
{
    public function __construct(private readonly Project $project) {}

    public function chunkAndEmbed(Document $document): void
    {
        $chunks = $this->splitIntoChunks((string) ($document->source ?? ''));
        if (empty($chunks)) {
            return;
        }

        DB::transaction(function () use ($document, $chunks): void {
            $document->chunks()->delete();

            foreach ($chunks as $index => $content) {
                $chunk = $document->chunks()->create([
                    'chunk_index' => $index,
                    'content'     => $content,
                    'metadata'    => [],
                ]);

                $embedding = $this->callOpenAI($content);
                $chunk->update(['embedding' => $embedding]);
            }
        });
    }

    #[\NoDiscard]
    public function embedQuery(string $query): Vector
    {
        return $this->callOpenAI($query);
    }

    /** @return string[] */
    private function splitIntoChunks(string $text): array
    {
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($words)) {
            return [];
        }

        return array_map(
            fn (array $group): string => implode(' ', $group),
            array_chunk($words, 512),
        );
    }

    private function callOpenAI(string $input): Vector
    {
        $response = Http::withToken((string) $this->project->openai_api_key)
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => (string) config('ai.embedding_model', 'text-embedding-3-small'),
                'input' => $input,
            ]);

        if ($response->failed()) {
            throw new EmbeddingException("OpenAI API error: {$response->status()}");
        }

        $data = $response->json();

        if (! isset($data['data'][0]['embedding'])) {
            throw new EmbeddingException('Unexpected OpenAI response structure.');
        }

        Log::info('embedding.usage', [
            'usage'      => $data['usage'],
            'project_id' => $this->project->id,
        ]);

        return new Vector($data['data'][0]['embedding']);
    }
}
