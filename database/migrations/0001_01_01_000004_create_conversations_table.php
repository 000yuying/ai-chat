<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->comment('對話：歸屬於專案的對話 session');
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete()->comment('所屬專案（RLS 租戶隔離鍵）');
            $table->index('project_id', 'conversations_project_id_index');
            $table->string('external_user_id')->nullable()->index()->comment('業務端使用者識別（不關聯 users 表）');
            $table->text('context_summary')->nullable()->comment('對話摘要（長對話壓縮上下文）');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
