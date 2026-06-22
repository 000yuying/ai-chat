<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class ChatController extends Controller
{
    public function createConversation(Project $project): JsonResponse
    {
        $conversation = Conversation::create(['external_user_id' => null]);

        return response()->json(['conversation_id' => $conversation->id], 201);
    }
}
