<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_database_connection_works(): void
    {
        $this->assertSame(1, (int) DB::scalar('select 1'));
    }

    public function test_pgvector_extension_is_available(): void
    {
        $extname = DB::scalar("select extname from pg_extension where extname = 'vector'");
        $this->assertSame('vector', $extname);
    }
}
