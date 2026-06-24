<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('pgsql_owner')->statement(
            'GRANT USAGE, SELECT ON SEQUENCE failed_jobs_id_seq TO app_user;'
        );
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement(
            'REVOKE USAGE, SELECT ON SEQUENCE failed_jobs_id_seq FROM app_user;'
        );
    }
};
