<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Chat\ChatService;
use App\Models\Conversation;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class ChatController extends Controller
{
    #[OA\Post(
        path: '/projects/{project}/conversations',
        summary: '建立新對話',
        tags: ['Chat'],
        parameters: [
            new OA\Parameter(name: 'project', in: 'path', required: true,
                description: 'Project UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 201, description: '對話建立成功',
                content: new OA\JsonContent(
                    required: ['conversation_id'],
                    properties: [
                        new OA\Property(property: 'conversation_id', type: 'string', format: 'uuid',
                            example: '0196f3a2-5678-7000-8000-abcdef012345'),
                    ],
                )),
            new OA\Response(response: 404, description: 'Project 不存在'),
        ],
    )]
    public function createConversation(Project $project): JsonResponse
    {
        $conversation = Conversation::create(['external_user_id' => null]);

        return response()->json(['conversation_id' => $conversation->id], 201);
    }

    #[OA\Post(
        path: '/projects/{project}/conversations/{conversation}/messages',
        summary: '傳送訊息並取得 AI 回覆',
        tags: ['Chat'],
        parameters: [
            new OA\Parameter(name: 'project', in: 'path', required: true,
                description: 'Project UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'conversation', in: 'path', required: true,
                description: 'Conversation UUID', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['message'],
                properties: [
                    new OA\Property(property: 'message', type: 'string',
                        example: '請問產品的退款政策是什麼？'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'AI 回覆',
                content: new OA\JsonContent(
                    required: ['reply'],
                    properties: [
                        new OA\Property(property: 'reply', type: 'string',
                            example: '根據我們的政策，您可於購買後 30 天內申請退款。'),
                    ],
                )),
            new OA\Response(response: 404, description: 'Project 或 Conversation 不存在'),
            new OA\Response(response: 422, description: '驗證失敗',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ],
    )]
    public function sendMessage(Project $project, string $conversation, Request $request): JsonResponse
    {
        abort_unless(\Illuminate\Support\Str::isUuid($conversation), 404);
        // GUC is already set by project.context middleware; model binding would run before it
        $conv = Conversation::where('id', $conversation)
            ->where('project_id', $project->id)
            ->firstOrFail();

        $validated = $request->validate([
            'message' => ['required', 'string'],
        ]);

        $reply = (new ChatService($project))->send($conv, $validated['message']);

        return response()->json(['reply' => $reply]);
    }
}
