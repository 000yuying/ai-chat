<?php

declare(strict_types=1);

namespace App\Rag;

use App\Models\DocumentChunk;
use Illuminate\Support\Collection;
use Pgvector\Laravel\Vector;

class RetrievalService
{
    /**
     * @return Collection<int, DocumentChunk>
     */
    public function search(Vector|array $queryEmbedding, int $limit = 5): Collection
    {
        $vector = $queryEmbedding instanceof Vector ? $queryEmbedding : new Vector($queryEmbedding);
        $vectorString = (string) $vector;
        $boost = (float) config('rag.priority_boost', 0.1);
        $candidateLimit = (int) config('rag.candidate_limit', 50);

        // 候選：依 cosine 距離取 top-N。RLS 自動把 document_chunks/project_document
        // 過濾到當前專案連結的文件，JOIN 取得該專案對此文件的 priority。
        $candidates = DocumentChunk::query()
            ->join('project_document', 'project_document.document_id', '=', 'document_chunks.document_id')
            ->whereNotNull('document_chunks.embedding')
            ->select('document_chunks.*')
            ->selectRaw('(1 - (document_chunks.embedding <=> ?::vector)) as similarity', [$vectorString])
            ->addSelect('project_document.priority as priority')
            ->orderByRaw('document_chunks.embedding <=> ?::vector', [$vectorString])
            ->limit($candidateLimit)
            ->get();

        return $candidates
            ->each(function (DocumentChunk $chunk) use ($boost): void {
                $chunk->final_score = (float) $chunk->similarity + ((int) $chunk->priority * $boost);
            })
            ->sortByDesc('final_score')
            ->values()
            ->take($limit);
    }

    public function maxScore(Collection $results): ?float
    {
        if ($results->isEmpty()) {
            return null;
        }

        return (float) $results->max('similarity');
    }
}
