# 租戶 + 對話核心 (Tenant + Chat Core) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 建立 `projects`、`conversations`、`messages` 三表與多租戶隔離（PostgreSQL RLS + Eloquent global scope），RLS 透過非-superuser `app_user` 角色實際生效。

**Architecture:** 雙 DB 連線：`pgsql`（預設，連線角色 `app_user`，非-superuser → RLS 強制）供 runtime 與測試查詢；`pgsql_owner`（角色 `sail`，owner/superuser）供 migration、seeding、角色佈建。RLS policy 以 `current_setting('app.current_project_id')` 比對 `project_id`；`ProjectContext` 服務設定該連線 GUC；`BelongsToProject` trait 提供應用層 global scope 與自動填 `project_id`。

**Tech Stack:** Laravel 13、PHP 8.5（Sail 容器）、PostgreSQL 18、PHPUnit 12、Larastan、Pint。

## Global Constraints

- 所有 PHP/artisan/composer 指令一律透過 `./vendor/bin/sail`（容器 = PHP 8.5）。
- 每個 PHP 檔開頭 `declare(strict_types=1);`（`00_core_mandates`）。
- 主鍵一律 **UUIDv7**（[ADR 0001](../../decisions/0001-use-uuidv7.md)）；用 Laravel 的 v7 trait，並以測試驗證版本碼為 7。
- 多租戶隔離 = **RLS（DB 層，app_user 非-superuser）+ Eloquent global scope（應用層）**（[ADR 0002](../../decisions/0002-multi-tenant-rag-isolation.md)）。`projects` 不套 RLS。
- `role` 用 `App\Enums\MessageRole` backed Enum，禁魔術字串。
- **migrations 以 owner 連線執行**（`--database=pgsql_owner`）；runtime/測試查詢以預設 `pgsql`（app_user）。
- 金鑰走 `.env`，`.env` 不進 git；只提交 `.env.example`。
- Conventional Commits + `Co-Authored-By` trailer。工作分支 `feat/db-tenant-chat`（已建立）。

---

### Task 1: 雙連線 + app_user 角色佈建 + 測試 harness

建立 owner/app_user 雙連線，一張（owner 執行的）migration 佈建非-superuser `app_user` 角色與權限，並讓測試以 owner 跑 migration、以 app_user 查詢。更新既有 HealthCheckTest 沿用新 harness。

**Files:**
- Modify: `config/database.php`（新增 `pgsql_owner` 連線；`pgsql` 連線改讀 app_user 帳密）
- Modify: `.env.example`、`.env`
- Create: `database/migrations/0000_00_00_000001_create_app_user_role.php`
- Create: `tests/Concerns/RefreshDatabaseForOwner.php`
- Modify: `tests/Feature/HealthCheckTest.php`（改用 `RefreshDatabaseForOwner`）
- Test: `tests/Feature/TenantRoleTest.php`

**Interfaces:**
- Consumes: 既有 Sail/PG18 環境、pgvector 擴充 migration（`0000_00_00_000000`）。
- Produces: 預設連線 `pgsql` = 非-superuser `app_user`；`pgsql_owner` = `sail`；測試 trait `Tests\Concerns\RefreshDatabaseForOwner`（migration 走 owner，交易走 app_user）。

- [ ] **Step 1: 寫失敗測試（角色與連線）**

Create `tests/Feature/TenantRoleTest.php`：
```php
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
```

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=TenantRoleTest`
Expected: FAIL（`Tests\Concerns\RefreshDatabaseForOwner` 不存在 / app_user 未建立）

- [ ] **Step 3: 新增測試 trait（migration 走 owner）**

Create `tests/Concerns/RefreshDatabaseForOwner.php`：
```php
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
}
```
> migration 以 `pgsql_owner`（sail）執行（可建擴充/表/角色）；RefreshDatabase 仍在預設連線（app_user）開交易包裹每個測試。

- [ ] **Step 4: 設定雙連線**

在 `config/database.php` 的 `connections` 陣列中，將既有 `pgsql` 區塊複製一份為 `pgsql_owner`，兩者差異僅帳密來源。`pgsql`（預設）讀 app_user 帳密，`pgsql_owner` 讀 owner 帳密。把 `pgsql` 的 `username`/`password` 改為：
```php
'username' => env('DB_USERNAME', 'app_user'),
'password' => env('DB_PASSWORD', ''),
```
並新增（緊接 `pgsql` 區塊之後）：
```php
'pgsql_owner' => [
    'driver' => 'pgsql',
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE', 'laravel'),
    'username' => env('DB_OWNER_USERNAME', 'sail'),
    'password' => env('DB_OWNER_PASSWORD', 'password'),
    'charset' => env('DB_CHARSET', 'utf8'),
    'prefix' => '',
    'prefix_indexes' => true,
    'search_path' => 'public',
    'sslmode' => 'prefer',
],
```

- [ ] **Step 5: 更新 .env.example 與 .env**

在 `.env.example` 把 DB 帳密改為 app_user，並加入 owner 帳密：
```dotenv
DB_USERNAME=app_user
DB_PASSWORD=app_secret
DB_OWNER_USERNAME=sail
DB_OWNER_PASSWORD=password
```
然後同步到 `.env`（`cp` 會覆蓋本機設定，故用編輯方式）：手動在 `.env` 設定相同四個變數值。

- [ ] **Step 6: 新增 app_user 角色佈建 migration（owner 執行）**

Create `database/migrations/0000_00_00_000001_create_app_user_role.php`：
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $password = config('database.connections.pgsql.password');

        DB::unprepared(<<<SQL
            DO \$\$
            BEGIN
                IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'app_user') THEN
                    CREATE ROLE app_user LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD '{$password}';
                END IF;
            END
            \$\$;
            GRANT USAGE ON SCHEMA public TO app_user;
            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO app_user;
            ALTER DEFAULT PRIVILEGES IN SCHEMA public
                GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app_user;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<SQL
            ALTER DEFAULT PRIVILEGES IN SCHEMA public
                REVOKE SELECT, INSERT, UPDATE, DELETE ON TABLES FROM app_user;
            REVOKE ALL ON ALL TABLES IN SCHEMA public FROM app_user;
            REVOKE USAGE ON SCHEMA public FROM app_user;
        SQL);
    }
};
```
> 角色為 cluster 級、跨 `migrate:fresh` 留存，故 `IF NOT EXISTS` 守。密碼取自 `pgsql` 連線設定（= app_user 連線密碼），確保一致。`ALTER DEFAULT PRIVILEGES` 讓 sail 之後建立的表自動授權 app_user。

- [ ] **Step 7: 更新 HealthCheckTest 沿用新 harness**

在 `tests/Feature/HealthCheckTest.php`，將 `use Illuminate\Foundation\Testing\RefreshDatabase;` + `use RefreshDatabase;` 改為：
```php
use Tests\Concerns\RefreshDatabaseForOwner;
// class 內：
    use RefreshDatabaseForOwner;
```
> 否則 HealthCheckTest 會以 app_user 跑 migration，撞到 `CREATE EXTENSION`（需 superuser）而失敗。

- [ ] **Step 8: 重建容器以套用新連線帳密，跑測試**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail artisan migrate:fresh --database=pgsql_owner --force
./vendor/bin/sail artisan test --filter='TenantRoleTest|HealthCheckTest'
```
Expected: PASS —— TenantRoleTest 2 案（app_user 非 superuser、owner 為 sail）、HealthCheckTest 3 案全綠。

- [ ] **Step 9: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(db): 雙連線與非-superuser app_user 角色（RLS 前置）

- pgsql 預設連線改 app_user（非-superuser，RLS 生效）；新增 pgsql_owner（sail）供 migration
- migration 佈建 app_user 角色與 default privileges
- 測試 trait RefreshDatabaseForOwner：migration 走 owner、查詢走 app_user

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 2: projects 表 + Project model + factory

**Files:**
- Create: `database/migrations/0001_01_01_000003_create_projects_table.php`
- Create: `app/Models/Project.php`
- Create: `database/factories/ProjectFactory.php`
- Test: `tests/Feature/ProjectTest.php`

**Interfaces:**
- Consumes: Task 1 的連線與角色。
- Produces: `App\Models\Project`（`id` uuid v7、`name`、`slug`、`constitution`、`rejection_tone`、`settings` array、`is_active` bool、`conversations()` hasMany）；`Project::factory()`。

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/ProjectTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_project_is_created_with_uuid_v7_and_casts(): void
    {
        $project = Project::factory()->create([
            'name' => 'Travel',
            'slug' => 'travel',
            'settings' => ['tone' => 'friendly'],
        ]);

        // UUIDv7：版本碼（第 15 個字元，索引 14）為 '7'
        $this->assertSame('7', $project->id[14]);
        $this->assertIsArray($project->settings);
        $this->assertSame('friendly', $project->settings['tone']);
        $this->assertTrue($project->is_active);
    }

    public function test_projects_are_not_rls_restricted(): void
    {
        Project::factory()->count(3)->create();
        // 未設定任何專案情境，projects 仍應全部可見（無 RLS）
        $this->assertSame(3, Project::query()->count());
    }
}
```

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=ProjectTest`
Expected: FAIL（`App\Models\Project` 不存在）

- [ ] **Step 3: 建 migration**

Create `database/migrations/0001_01_01_000003_create_projects_table.php`：
```php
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
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('constitution')->default('');
            $table->text('rejection_tone')->default('');
            $table->jsonb('settings')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
```

- [ ] **Step 4: 建 Project model**

Create `app/Models/Project.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;
    use HasVersion7Uuids;

    protected $fillable = [
        'name', 'slug', 'constitution', 'rejection_tone', 'settings', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}
```
> 若 Laravel 13 的 v7 trait 名稱非 `HasVersion7Uuids`，查 `vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/` 下實際的 UUIDv7 trait 並替換；測試 Step 1 的 `id[14] === '7'` 會把關。`conversations()` 參照的 `Conversation` 於 Task 4 建立——本 task 不執行該關聯，型別宣告不影響編譯。

- [ ] **Step 5: 建 factory**

Create `database/factories/ProjectFactory.php`：
```php
<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'slug' => $this->faker->unique()->slug(2),
            'constitution' => $this->faker->paragraph(),
            'rejection_tone' => '很抱歉，這超出我的服務範圍。',
            'settings' => [],
            'is_active' => true,
        ];
    }
}
```

- [ ] **Step 6: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=ProjectTest`
Expected: PASS（2 案）

- [ ] **Step 7: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(db): projects 表與 Project model

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 3: MessageRole enum + ProjectContext 服務

**Files:**
- Create: `app/Enums/MessageRole.php`
- Create: `app/Tenancy/ProjectContext.php`
- Modify: `app/Providers/AppServiceProvider.php`（singleton 綁定）
- Test: `tests/Feature/ProjectContextTest.php`

**Interfaces:**
- Consumes: 預設 `pgsql`（app_user）連線。
- Produces:
  - `App\Enums\MessageRole`：backed enum，`User='user'`、`Assistant='assistant'`、`System='system'`。
  - `App\Tenancy\ProjectContext`（singleton）：`setProject(Project|string $project): void`、`currentId(): ?string`、`forget(): void`；`setProject`/`forget` 對預設連線執行 `SET app.current_project_id`。

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/ProjectContextTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Tenancy\ProjectContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class ProjectContextTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_set_project_sets_db_guc_and_current_id(): void
    {
        $id = (string) Str::uuid();
        $context = app(ProjectContext::class);

        $context->setProject($id);

        $this->assertSame($id, $context->currentId());
        $this->assertSame($id, DB::scalar("select current_setting('app.current_project_id', true)"));
    }

    public function test_forget_clears_context(): void
    {
        $context = app(ProjectContext::class);
        $context->setProject((string) Str::uuid());
        $context->forget();

        $this->assertNull($context->currentId());
        $this->assertSame('', DB::scalar("select current_setting('app.current_project_id', true)"));
    }
}
```

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=ProjectContextTest`
Expected: FAIL（`App\Tenancy\ProjectContext` 不存在）

- [ ] **Step 3: 建 MessageRole enum**

Create `app/Enums/MessageRole.php`：
```php
<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case System = 'system';
}
```

- [ ] **Step 4: 建 ProjectContext 服務**

Create `app/Tenancy/ProjectContext.php`：
```php
<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Project;
use Illuminate\Database\ConnectionInterface;

class ProjectContext
{
    private ?string $projectId = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function setProject(Project|string $project): void
    {
        $id = $project instanceof Project ? $project->id : $project;
        $this->projectId = $id;
        $this->connection->statement("set app.current_project_id = '{$id}'");
    }

    public function currentId(): ?string
    {
        return $this->projectId;
    }

    public function forget(): void
    {
        $this->projectId = null;
        $this->connection->statement("set app.current_project_id = ''");
    }
}
```

- [ ] **Step 5: 綁定 singleton**

在 `app/Providers/AppServiceProvider.php` 的 `register()` 內加入：
```php
$this->app->singleton(\App\Tenancy\ProjectContext::class, function ($app) {
    return new \App\Tenancy\ProjectContext($app['db']->connection());
});
```
> singleton 確保 trait（Task 5）取得的 `ProjectContext` 與測試/服務設定的是同一實例，`currentId()` 才一致。`$app['db']->connection()` 取預設（app_user）連線。

- [ ] **Step 6: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=ProjectContextTest`
Expected: PASS（2 案）

- [ ] **Step 7: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(tenancy): MessageRole enum 與 ProjectContext 服務

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 4: conversations + messages 表 + RLS policy + DB 層隔離測試

**Files:**
- Create: `database/migrations/0001_01_01_000004_create_conversations_table.php`
- Create: `database/migrations/0001_01_01_000005_create_messages_table.php`
- Create: `database/migrations/0001_01_01_000006_enable_rls_on_tenant_tables.php`
- Test: `tests/Feature/RlsIsolationTest.php`

**Interfaces:**
- Consumes: Task 2 `projects` 表。
- Produces: `conversations`、`messages` 表（含 `project_id`），兩表啟用 RLS policy `tenant_isolation`（依 `current_setting('app.current_project_id')` 比對）。

- [ ] **Step 1: 寫失敗測試（原生 SQL 證明 DB 層 RLS）**

Create `tests/Feature/RlsIsolationTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class RlsIsolationTest extends TestCase
{
    use RefreshDatabaseForOwner;

    private function makeProject(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::insert(
            'insert into projects (id, name, slug, constitution, rejection_tone, settings, is_active, created_at, updated_at)
             values (?, ?, ?, ?, ?, ?, ?, now(), now())',
            [$id, $slug, $slug, '', '', '{}', true],
        );

        return $id;
    }

    private function insertConversation(string $projectId): void
    {
        DB::insert(
            'insert into conversations (id, project_id, created_at, updated_at) values (?, ?, now(), now())',
            [(string) Str::uuid(), $projectId],
        );
    }

    public function test_rls_isolates_conversations_at_db_layer(): void
    {
        $a = $this->makeProject('a');
        $b = $this->makeProject('b');

        DB::statement("set app.current_project_id = '{$a}'");
        $this->insertConversation($a);
        DB::statement("set app.current_project_id = '{$b}'");
        $this->insertConversation($b);

        // 目前情境 = B：只看得到 B 的對話
        $rows = DB::select('select project_id from conversations');
        $this->assertCount(1, $rows);
        $this->assertSame($b, $rows[0]->project_id);

        // 切回 A：只看得到 A 的
        DB::statement("set app.current_project_id = '{$a}'");
        $rows = DB::select('select project_id from conversations');
        $this->assertCount(1, $rows);
        $this->assertSame($a, $rows[0]->project_id);
    }

    public function test_no_context_means_no_rows_visible(): void
    {
        $a = $this->makeProject('a');
        DB::statement("set app.current_project_id = '{$a}'");
        $this->insertConversation($a);

        // 清除情境：安全預設 = 看不到任何列
        DB::statement("set app.current_project_id = ''");
        $this->assertCount(0, DB::select('select 1 from conversations'));
    }
}
```
> 此測試以預設連線（app_user，非-superuser）執行，故 RLS 生效；插入由 owner-執行的 migration 建表後進行，app_user 有 default privileges 授權。

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=RlsIsolationTest`
Expected: FAIL（`conversations` 表不存在）

- [ ] **Step 3: 建 conversations migration**

Create `database/migrations/0001_01_01_000004_create_conversations_table.php`：
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('external_user_id')->nullable()->index();
            $table->text('context_summary')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
```

- [ ] **Step 4: 建 messages migration**

Create `database/migrations/0001_01_01_000005_create_messages_table.php`：
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('role');
            $table->text('content');
            $table->float('max_retrieval_score')->nullable();
            $table->jsonb('usage')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
```

- [ ] **Step 5: 建 RLS policy migration**

Create `database/migrations/0001_01_01_000006_enable_rls_on_tenant_tables.php`：
```php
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
```
> 不用 `FORCE`：owner（sail，僅用於 migration/seed）需繞過 RLS 才能建/灌資料；runtime 的 app_user 為非-owner，RLS 自動套用。**`NULLIF(..., '')` 是關鍵**：未設定時 `current_setting(...,true)` 回 NULL、`forget()` 設為空字串 `''`——兩者經 `NULLIF` 都成 NULL，避免 `''::uuid` 型別錯誤,且 `project_id = NULL` 不匹配 → 安全預設看不到列。`WITH CHECK` 防止寫入他租戶列。

- [ ] **Step 6: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=RlsIsolationTest`
Expected: PASS（2 案）—— DB 層隔離成立。

- [ ] **Step 7: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(db): conversations/messages 表與 RLS 租戶隔離 policy

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 5: BelongsToProject trait + Conversation/Message models + Eloquent 隔離測試 + 文件修正

**Files:**
- Create: `app/Models/Concerns/BelongsToProject.php`
- Create: `app/Models/Conversation.php`
- Create: `app/Models/Message.php`
- Create: `database/factories/ConversationFactory.php`
- Create: `database/factories/MessageFactory.php`
- Modify: `docs/specs/01_Database_Schema.md`（「邏輯隔離」→ RLS + scope）
- Test: `tests/Feature/EloquentTenancyTest.php`

**Interfaces:**
- Consumes: Task 2（Project）、Task 3（MessageRole、ProjectContext）、Task 4（表 + RLS）。
- Produces: `Conversation`、`Message` models（用 `BelongsToProject`），`Conversation::factory()`、`Message::factory()`。

- [ ] **Step 1: 寫失敗測試**

Create `tests/Feature/EloquentTenancyTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Project;
use App\Tenancy\ProjectContext;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class EloquentTenancyTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_global_scope_filters_by_current_project(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $context = app(ProjectContext::class);

        $context->setProject($a);
        Conversation::factory()->create();
        $context->setProject($b);
        Conversation::factory()->create();

        // 情境 = B
        $this->assertSame(1, Conversation::query()->count());
        // 切回 A
        $context->setProject($a);
        $this->assertSame(1, Conversation::query()->count());
    }

    public function test_project_id_is_auto_filled_from_context(): void
    {
        $a = Project::factory()->create();
        $context = app(ProjectContext::class);
        $context->setProject($a);

        $conversation = Conversation::factory()->create();

        $this->assertSame($a->id, $conversation->project_id);
    }

    public function test_message_role_and_usage_casts(): void
    {
        $a = Project::factory()->create();
        app(ProjectContext::class)->setProject($a);
        $conversation = Conversation::factory()->create();

        $message = Message::factory()->for($conversation)->create([
            'role' => MessageRole::Assistant,
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ]);

        $fresh = $message->fresh();
        $this->assertInstanceOf(MessageRole::class, $fresh->role);
        $this->assertSame(MessageRole::Assistant, $fresh->role);
        $this->assertIsArray($fresh->usage);
        $this->assertSame(15, $fresh->usage['total_tokens']);
    }
}
```

- [ ] **Step 2: 跑測試確認失敗**

Run: `./vendor/bin/sail artisan test --filter=EloquentTenancyTest`
Expected: FAIL（`App\Models\Conversation` 不存在）

- [ ] **Step 3: 建 BelongsToProject trait**

Create `app/Models/Concerns/BelongsToProject.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Project;
use App\Tenancy\ProjectContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToProject
{
    public static function bootBelongsToProject(): void
    {
        static::addGlobalScope('project', function (Builder $builder): void {
            $projectId = app(ProjectContext::class)->currentId();
            if ($projectId !== null) {
                $builder->where($builder->getModel()->getTable().'.project_id', $projectId);
            }
        });

        static::creating(function (Model $model): void {
            if (empty($model->getAttribute('project_id'))) {
                $projectId = app(ProjectContext::class)->currentId();
                if ($projectId !== null) {
                    $model->setAttribute('project_id', $projectId);
                }
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
```

- [ ] **Step 4: 建 Conversation model**

Create `app/Models/Conversation.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use BelongsToProject;
    use HasFactory;
    use HasVersion7Uuids;

    protected $fillable = ['project_id', 'external_user_id', 'context_summary'];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
```

- [ ] **Step 5: 建 Message model**

Create `app/Models/Message.php`：
```php
<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageRole;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToProject;
    use HasFactory;
    use HasVersion7Uuids;

    protected $fillable = [
        'conversation_id', 'project_id', 'role', 'content', 'max_retrieval_score', 'usage',
    ];

    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'usage' => 'array',
            'max_retrieval_score' => 'float',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
```

- [ ] **Step 6: 建 factories**

Create `database/factories/ConversationFactory.php`：
```php
<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Conversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function definition(): array
    {
        return [
            'external_user_id' => $this->faker->uuid(),
            'context_summary' => null,
        ];
    }
}
```
> 不在 definition 設 `project_id`：交由 `BelongsToProject` 從當前情境自動填（測試會先 `setProject`）。

Create `database/factories/MessageFactory.php`：
```php
<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MessageRole;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Message> */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'role' => MessageRole::User,
            'content' => $this->faker->sentence(),
            'max_retrieval_score' => null,
            'usage' => null,
        ];
    }
}
```
> `conversation_id` 由測試以 `->for($conversation)` 提供；`project_id` 由 trait 從情境自動填。

- [ ] **Step 7: 跑測試確認通過**

Run: `./vendor/bin/sail artisan test --filter=EloquentTenancyTest`
Expected: PASS（3 案）

- [ ] **Step 8: 修正 01_Database_Schema.md 與 ADR 對齊**

在 `docs/specs/01_Database_Schema.md`，將：
```
*   **多租戶隔離:** 透過 `project_id` 與關聯表實現邏輯隔離。
```
改為：
```
*   **多租戶隔離:** PostgreSQL Row-Level Security（RLS，DB 層強制，app 以非-superuser 角色連線）+ Eloquent global scope（應用層），詳見 ADR 0002。
```

- [ ] **Step 9: 全套測試 + 工具鏈確認**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail artisan test
./vendor/bin/sail pint --test
./vendor/bin/sail php ./vendor/bin/phpstan analyse --no-progress
```
Expected: 全套綠（含 HealthCheck、TenantRole、Project、ProjectContext、RlsIsolation、EloquentTenancy）；pint clean；phpstan no errors。
> 若 pint 報格式問題，先 `./vendor/bin/sail pint` 修正再重跑。

- [ ] **Step 10: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat(db): BelongsToProject scope 與 Conversation/Message models

- Eloquent global scope 依情境過濾、建立自動填 project_id
- Message role(enum)/usage(jsonb) casts
- 修正 01_Database_Schema 多租戶隔離描述與 ADR 0002 對齊

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

## 驗收對照（對應 spec Acceptance）

1. `migrate:fresh --database=pgsql_owner` 成功、三表 + RLS policy 建立 → Task 1 Step 8、Task 4。
2. RLS DB 層隔離測試（原生 SQL）通過 → Task 4 Step 6。
3. Eloquent global scope + 自動填 project_id 測試通過 → Task 5 Step 7。
4. 全套 `test` 綠 + pint + phpstan clean → Task 5 Step 9。

## 收尾（全部 Task 完成後）

- [ ] 在 `docs/ai/progress/` 新增 `2026-06-17-db-tenant-chat-impl.md`（改動、驗收、下一步＝RAG 知識庫切片）。
- [ ] 更新 `docs/ai/MEMORY.md`「當前狀態」「下一步」。
- [ ] 依 finishing-a-development-branch 收尾（合併 / PR）。
