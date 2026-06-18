<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->comment('AI 專案（租戶根）：憲法提示詞、拒絕語氣與安全配置');
            $table->uuid('id')->primary();
            $table->string('name')->comment('專案名稱');
            $table->string('slug')->unique()->comment('專案識別代碼（唯一）');
            $table->text('constitution')->default('')->comment('憲法提示詞（專案 AI 行為準則）');
            $table->text('rejection_tone')->default('')->comment('拒絕回覆時的語氣模板');
            $table->jsonb('settings')->default('{}')->comment('安全/其他配置（JSON，預留）');
            $table->boolean('is_active')->default(true)->comment('專案是否啟用');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
