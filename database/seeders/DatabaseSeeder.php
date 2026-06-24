<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * 認證走 project UUID，未使用 Laravel 預設 users 表；且 runtime app_user
     * 在 RLS 角色模型下無 users_id_seq 權限（序列採逐表授權，見 failed_jobs migration），
     * 故不 seed 樣板使用者。
     */
    public function run(): void
    {
        $this->call([
            ProjectSeeder::class,
            DocumentSeeder::class,
        ]);
    }
}
