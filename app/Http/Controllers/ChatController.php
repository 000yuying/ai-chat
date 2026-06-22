<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Chat\ChatService;
use App\Models\Conversation;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function createConversation(Project $project): JsonResponse
    {
        $conversation = Conversation::create(['external_user_id' => null]);

        return response()->json(['conversation_id' => $conversation->id], 201);
    }

    public function sendMessage(Project $project, Conversation $conversation, Request $request): JsonResponse
    {
        if ($conversation->project_id !== $project->id) {
            abort(404);
        }

        $validated = $request->validate([
            'message' => ['required', 'string'],
        ]);

        $reply = (new ChatService($project))->send($conversation, $validated['message']);

        return response()->json(['reply' => $reply]);
    }
}
