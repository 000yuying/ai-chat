<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->comment('知識文件（共享資源，無 project_id；經 project_document 授權給專案）');
            $table->uuid('id')->primary();
            $table->string('title')->comment('文件標題');
            $table->string('source')->nullable()->comment('來源（路徑/URL）');
            $table->jsonb('metadata')->default('{}')->comment('文件中繼資料（JSON，預留）');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
