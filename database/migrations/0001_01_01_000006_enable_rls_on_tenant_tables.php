<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['conversations', 'messages'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY tenant_isolation ON {$table}
                 USING (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)
                 WITH CHECK (project_id = NULLIF(current_setting('app.current_project_id', true), '')::uuid)"
            );
        }
    }

    public function down(): void
    {
        foreach (['conversations', 'messages'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
