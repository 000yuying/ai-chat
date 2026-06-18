<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;

trait RefreshDatabaseForOwner
{
    use RefreshDatabase {
        migrateFreshUsing as protected baseMigrateFreshUsing;
    }

    protected function migrateFreshUsing(): array
    {
        return array_merge($this->baseMigrateFreshUsing(), ['--database' => 'pgsql_owner']);
    }

    protected function connectionsToTransact(): array
    {
        return ['pgsql', 'pgsql_owner'];
    }
}
