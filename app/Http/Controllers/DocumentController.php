<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Documents\StoreDocumentAction;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

final class DocumentController extends Controller
{
    #[OA\Get(
        path: '/projects/{project}/documents/{document}',
        summary: '查詢文件 embedding 狀態',
        tags: ['Documents'],
        parameters: [
            new OA\Parameter(name: 'project', in: 'path', required: true,
                description: 'Project UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'document', in: 'path', required: true,
                description: 'Document UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: '文件資訊',
                content: new OA\JsonContent(ref: '#/components/schemas/Document')),
            new OA\Response(response: 404, description: 'Document 不存在'),
        ],
    )]
    public function show(Project $project, string $document): JsonResponse
    {
        abort_unless(\Illuminate\Support\Str::isUuid($document), 404);
        // GUC is already set by project.context middleware; model binding would run before it
        $doc = Document::whereHas('projects', fn ($q) => $q->where('projects.id', $project->id))
            ->where('id', $document)
            ->firstOrFail();

        return response()->json([
            'id'               => $doc->id,
            'title'            => $doc->title,
            'embedding_status' => $doc->embedding_status->value,
        ]);
    }

    #[OA\Post(
        path: '/projects/{project}/documents',
        summary: '上傳文件並觸發 Embedding 生成',
        tags: ['Documents'],
        parameters: [
            new OA\Parameter(name: 'project', in: 'path', required: true,
                description: 'Project UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'source'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', maxLength: 255,
                        example: '產品常見問題'),
                    new OA\Property(property: 'source', type: 'string',
                        example: "Q: 如何退款？\nA: 請於 30 天內聯絡客服。"),
                    new OA\Property(property: 'priority', type: 'integer', minimum: 0, example: 5,
                        description: 'RAG 檢索權重（越高越優先），預設 0'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: '文件建立成功，Embedding 排程中',
                content: new OA\JsonContent(ref: '#/components/schemas/Document')),
            new OA\Response(response: 404, description: 'Project 不存在'),
            new OA\Response(response: 422, description: '驗證失敗',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ],
    )]
    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'title'    => ['required', 'string', 'max:255'],
            'source'   => ['required', 'string'],
            'priority' => ['sometimes', 'integer', 'min:0'],
        ]);

        $document = (new StoreDocumentAction())->execute(
            $project,
            $validated['title'],
            $validated['source'],
            (int) ($validated['priority'] ?? 0),
        );

        return response()->json([
            'id'               => $document->id,
            'title'            => $document->title,
            'embedding_status' => $document->embedding_status->value,
        ], 201);
    }
}
