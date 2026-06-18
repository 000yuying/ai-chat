<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_document', function (Blueprint $table) {
            $table->comment('專案↔文件授權（多對多）：priority 為檢索權重');
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete()->comment('專案（RLS 隔離鍵）');
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete()->comment('授權的文件');
            $table->integer('priority')->default(0)->comment('檢索權重（越高越優先，專案專屬>通用，ADR 0002）');
            $table->timestamps();

            $table->unique(['project_id', 'document_id']);
            $table->index('project_id', 'project_document_project_id_index');
            $table->index('document_id', 'project_document_document_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_document');
    }
};
