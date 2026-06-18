<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->comment('對話訊息：使用者/助手/系統訊息，含檢索信心與 Token 計費');
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('conversations')->cascadeOnDelete()->comment('所屬對話');
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete()->comment('所屬專案（反正規化供 RLS）');
            $table->index('conversation_id', 'messages_conversation_id_index');
            $table->index('project_id', 'messages_project_id_index');
            $table->string('role')->comment('角色：user / assistant / system（MessageRole enum）');
            $table->text('content')->comment('訊息內容');
            $table->float('max_retrieval_score')->nullable()->comment('RAG 檢索最高相似度（三段式回覆判斷，ADR 0004）');
            $table->jsonb('usage')->nullable()->comment('Token 計費：{prompt_tokens, completion_tokens, total_tokens}');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
