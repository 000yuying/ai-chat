<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // project_document：直接 project-scoped（USING + WITH CHECK）
        DB::statement('ALTER TABLE project_document ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY tenant_isolation ON project_document
             USING (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)
             WITH CHECK (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)"
        );

        // documents / document_chunks：經 pivot EXISTS 讀隔離 + WITH CHECK(true)
        DB::statement('ALTER TABLE documents ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY tenant_isolation ON documents
             USING (EXISTS (
                 SELECT 1 FROM project_document pd
                 WHERE pd.document_id = documents.id
                   AND pd.project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid
             ))
             WITH CHECK (true)"
        );

        DB::statement('ALTER TABLE document_chunks ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY tenant_isolation ON document_chunks
             USING (EXISTS (
                 SELECT 1 FROM project_document pd
                 WHERE pd.document_id = document_chunks.document_id
                   AND pd.project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid
             ))
             WITH CHECK (true)"
        );
    }

    public function down(): void
    {
        foreach (['project_document', 'documents', 'document_chunks'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
