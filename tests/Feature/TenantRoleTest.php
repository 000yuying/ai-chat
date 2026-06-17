<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class TenantRoleTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_default_connection_uses_non_superuser_app_user(): void
    {
        $this->assertSame('app_user', DB::connection()->getConfig('username'));
        $this->assertSame('app_user', DB::scalar('select current_user'));
        $isSuper = DB::scalar("select usesuper from pg_user where usename = current_user");
        $this->assertFalse((bool) $isSuper, 'app_user must NOT be superuser, or RLS is bypassed');
    }

    public function test_owner_connection_is_sail(): void
    {
        $this->assertSame('sail', DB::connection('pgsql_owner')->scalar('select current_user'));
    }
}
