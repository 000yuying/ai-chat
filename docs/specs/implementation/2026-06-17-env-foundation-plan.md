# 環境地基 (Environment Foundation) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把 repo 從遺留的 Node MCP 伺服器收斂為一個能啟動、能連 PG18+pgvector、測試能跑綠的 Laravel 13 / Sail 骨架。

**Architecture:** Laravel 13 佔 repo 根；本機開發全走 Laravel Sail（Docker），PHP 8.5 + PostgreSQL 18(pgvector) + Redis 都在容器內。先用本機 PHP 8.4.1 bootstrap scaffold，待 Sail 容器（8.5）起來後才把 `composer.json` 的 PHP 約束升到 `^8.5`，並改用 `sail composer` 操作。

**Tech Stack:** Laravel 13.8、PHP 8.5（容器）、`pgvector/pgvector:pg18`、Redis、Laravel Sail 1.62、Larastan 3、Pint、PHPUnit 12。

## Global Constraints

- PHP 執行環境一律 **8.5**（Sail 容器內）；`composer.json` 最終 `"php": "^8.5"`。
- 所有 PHP / composer / artisan 指令在 Sail 起來後**一律透過 `./vendor/bin/sail`** 執行（容器才是 8.5）。
- **不**新增 `.github/workflows/`（CI 待後續切片）。
- 嚴禁寫死任何金鑰；敏感設定走 `.env`（`.env` 已被 git 忽略）。
- 保留既有 `docs/`、`.git/`、協作檔（`AGENTS.md`、`CLAUDE.md`、`GEMINI.md`、`CONTRIBUTING.md`、`.cursor/`）與 `README.md`，scaffold 不得覆蓋。
- 工作分支：`feat/env-foundation`（已建立）。

---

### Task 1: 移除遺留 Node MCP 與雙棧文件清理

先移除 Node 檔案（避免與 Laravel 自帶的 `package.json` 衝突），並清掉文件中「現況 vs 願景」雙棧註記。

**Files:**
- Delete: `src/`、`src/mcp-server.d.ts`、`package.json`、`package-lock.json`、`tsconfig.json`、`dist/`
- Modify: `AGENTS.md`、`.cursor/rules/00-entrypoint.mdc`、`docs/decisions/0005-tech-stack.md`、`docs/ai/04_deployment.md`、`docs/ai/03_testing.md`、`docs/ai/MEMORY.md`、`README.md`

**Interfaces:**
- Consumes: 無
- Produces: 一個無 Node 檔案、文件描述純 Laravel 框架的 repo（後續 Task 2 在乾淨根目錄 scaffold）

- [ ] **Step 1: 刪除 Node MCP 檔案**

Run:
```bash
cd ~/ai-chat
git rm -r src package.json package-lock.json tsconfig.json dist 2>/dev/null; rm -rf dist
ls src package.json 2>/dev/null && echo "❌ 仍有殘留" || echo "✅ 已清除"
```
Expected: `✅ 已清除`

- [ ] **Step 2: 清理 AGENTS.md 的雙棧段**

移除 `## ⚠️ 實作現況 vs 目標願景` 整段（含其下三點）。該檔其餘內容保留。

- [ ] **Step 3: 清理 .cursor/rules/00-entrypoint.mdc 的 Node 提示**

移除最後一段「注意：repo 目前實作為 Node.js/TypeScript MCP 伺服器…」整行。

- [ ] **Step 4: 清理 ADR 0005 的「現況落差」後果項**

`docs/decisions/0005-tech-stack.md` 移除 `⚠️ **現況落差**：目前 repo 實作為 Node.js…` 該項。

- [ ] **Step 5: 清理 04_deployment.md 的 MCP 段與 Node 備註**

移除：開頭引言中「目前 repo 實作為 Node.js MCP 伺服器(`src/`)，其部署見文末…」改為單句說明本框架；刪除文末整段 `## 現況：MCP 伺服器(Node.js)`；刪除測試指令區的 `> 目前 repo 的 Node.js MCP 伺服器…` 備註。

- [ ] **Step 6: 清理 03_testing.md 的 Node 備註**

移除執行指令區的 `> 目前 repo 的 Node.js MCP 伺服器(`src/`)若需測試…` 備註。

- [ ] **Step 7: 更新 MEMORY.md 的現況描述**

`docs/ai/MEMORY.md` 將「實作現況 vs 願景」項改為：`- **實作現況**：已收斂為 Laravel 13 框架（移除 pivot 前的 Node MCP 遺留）。`

- [ ] **Step 8: 檢查 README.md**

若 `README.md` 有 Node/MCP 相關描述則一併移除；本專案 README 目前聚焦 Laravel 願景，預期無需大改，確認即可。

- [ ] **Step 9: 確認無殘留雙棧字樣**

Run:
```bash
cd ~/ai-chat && grep -rn -i -E "MCP|Node\.js|現況 vs|google-docs" --include="*.md" --include="*.mdc" docs/ AGENTS.md README.md .cursor/ | grep -v progress/ || echo "✅ 無殘留"
```
Expected: `✅ 無殘留`（progress/ 歷史日誌保留不動）

- [ ] **Step 10: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "chore: 移除遺留 Node MCP 伺服器並清理雙棧文件註記

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 2: Scaffold Laravel 13 到 repo 根

用本機 PHP 8.4.1 在暫存目錄建立 Laravel 13，再把框架檔案移入 repo 根，保留既有 `docs/`、`.git/`、協作檔。

**Files:**
- Create（由 Laravel 產生）：`app/`、`bootstrap/`、`config/`、`database/`、`public/`、`resources/`、`routes/`、`storage/`、`tests/`、`vendor/`、`artisan`、`composer.json`、`composer.lock`、`phpunit.xml`、`vite.config.js`、`package.json`、`.editorconfig`
- Modify: `.gitignore`（改用 Laravel 版並補回 `.idea/`）

**Interfaces:**
- Consumes: Task 1 的乾淨 repo
- Produces: 可執行的 Laravel 骨架（`php artisan --version` 可跑）；`tests/` 目錄供 Task 5 放測試

- [ ] **Step 1: 在暫存目錄建立 Laravel 13**

Run:
```bash
cd ~ && rm -rf ai-chat-tmp
composer create-project laravel/laravel ai-chat-tmp "13.*" --no-interaction
~/ai-chat-tmp/artisan --version
```
Expected: 顯示 `Laravel Framework 13.x.x`

- [ ] **Step 2: 移除暫存的 git 與不需要的鎖檔**

Run:
```bash
cd ~/ai-chat-tmp && rm -rf .git node_modules
ls -A
```
Expected: 列出 app/ bootstrap/ … artisan composer.json 等（無 .git）

- [ ] **Step 3: 將 Laravel 框架檔移入 repo 根**

Run:
```bash
cd ~/ai-chat-tmp
mv app bootstrap config database public resources routes storage tests vendor \
   artisan composer.json composer.lock phpunit.xml vite.config.js package.json \
   .editorconfig ~/ai-chat/
cd ~/ai-chat && test -f artisan && echo "✅ 已移入" || echo "❌ 失敗"
```
Expected: `✅ 已移入`

- [ ] **Step 4: 改用 Laravel 的 .gitignore 並補回 .idea/**

把 `~/ai-chat-tmp/.gitignore` 內容覆蓋到 `~/ai-chat/.gitignore`，並確保結尾含 `/.idea`：
```bash
cp ~/ai-chat-tmp/.gitignore ~/ai-chat/.gitignore
grep -qxF '/.idea' ~/ai-chat/.gitignore || echo '/.idea' >> ~/ai-chat/.gitignore
echo "--- .gitignore ---" && cat ~/ai-chat/.gitignore
```
Expected: 含 `/vendor`、`/node_modules`、`.env`、`/.idea`

- [ ] **Step 5: 驗證 artisan 在 repo 根可執行**

Run:
```bash
cd ~/ai-chat && php artisan --version
```
Expected: `Laravel Framework 13.x.x`（本機 PHP 8.4.1 可跑，因 scaffold 預設約束 ≤8.4 相容）

- [ ] **Step 6: 清掉暫存目錄**

Run:
```bash
rm -rf ~/ai-chat-tmp && echo "✅ 清除暫存"
```
Expected: `✅ 清除暫存`

- [ ] **Step 7: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat: scaffold Laravel 13 於 repo 根

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 3: 設定 Sail（PHP 8.5 + pgvector PG18 + Redis）

安裝 Sail，產生 `compose.yaml`，改用 PHP 8.5 runtime 與 pgvector 映像，並設定 `.env.example`。

**Files:**
- Create: `compose.yaml`（由 `sail:install` 產生後編輯）
- Modify: `.env.example`、`.env`、`composer.json`（dev 依賴新增 sail）

**Interfaces:**
- Consumes: Task 2 的 Laravel 骨架
- Produces: 可 `sail up` 的 8.5 + PG18 環境；後續 Task 都透過 `sail` 操作

- [ ] **Step 1: 安裝 Sail（本機 composer，仍 8.4.1）**

Run:
```bash
cd ~/ai-chat
composer require laravel/sail --dev --no-interaction
php artisan sail:install --with=pgsql,redis
test -f compose.yaml && echo "✅ compose.yaml 已產生" || echo "❌ 失敗"
```
Expected: `✅ compose.yaml 已產生`

- [ ] **Step 2: 確認 Sail 提供 PHP 8.5 runtime**

Run:
```bash
ls ~/ai-chat/vendor/laravel/sail/runtimes/
```
Expected: 列出含 `8.5` 的目錄。
> 若無 `8.5`：表示此 Sail 版本未含 8.5 runtime。停下回報，改評估升級 Sail 或自訂 `docker/8.5`（勿擅自降版）。

- [ ] **Step 3: 把 compose.yaml 的 PHP runtime 改為 8.5**

編輯 `compose.yaml` 的 `laravel.test` 服務：
- `build.context` → `./vendor/laravel/sail/runtimes/8.5`
- `image` → `sail-8.5/app`

before:
```yaml
        build:
            context: ./vendor/laravel/sail/runtimes/8.4
            dockerfile: Dockerfile
            args:
                WWWGROUP: '${WWWGROUP}'
        image: sail-8.4/app
```
after:
```yaml
        build:
            context: ./vendor/laravel/sail/runtimes/8.5
            dockerfile: Dockerfile
            args:
                WWWGROUP: '${WWWGROUP}'
        image: sail-8.5/app
```

- [ ] **Step 4: 把 pgsql 服務改為 pgvector 映像**

編輯 `compose.yaml` 的 `pgsql` 服務 image：

before:
```yaml
    pgsql:
        image: 'postgres:17'
```
after:
```yaml
    pgsql:
        image: 'pgvector/pgvector:pg18'
```

- [ ] **Step 5: 設定 .env.example（DB/Redis/Queue + LLM/RAG 預留）**

把 `.env.example` 的 DB 區段改為 pgsql，並追加 LLM/RAG 預留變數（對齊 `docs/ai/04_deployment.md`）：

```dotenv
DB_CONNECTION=pgsql
DB_HOST=pgsql
DB_PORT=5432
DB_DATABASE=ai_chat
DB_USERNAME=sail
DB_PASSWORD=password

REDIS_HOST=redis
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis

# --- AI / RAG（預留，實作各切片時填入）---
LLM_PROVIDER=
LLM_API_KEY=
LLM_MODEL=
EMBEDDING_API_KEY=
EMBEDDING_MODEL=
RAG_SCORE_HIGH=0.80
RAG_SCORE_LOW=0.30
```

- [ ] **Step 6: 同步 .env**

Run:
```bash
cd ~/ai-chat
cp .env.example .env
php artisan key:generate
grep '^DB_CONNECTION' .env
```
Expected: `DB_CONNECTION=pgsql`

- [ ] **Step 7: 啟動 Sail 並驗證 PHP 8.5**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail up -d
sleep 5
./vendor/bin/sail php -v | head -1
```
Expected: `PHP 8.5.x ...`
> 首次會 build image，可能需數分鐘。

- [ ] **Step 8: 驗證 DB 連線**

Run:
```bash
cd ~/ai-chat && ./vendor/bin/sail artisan db:show 2>&1 | grep -iE "postgres|pgsql" && echo "✅ DB 連線 OK"
```
Expected: 顯示 PostgreSQL 版本資訊與 `✅ DB 連線 OK`

- [ ] **Step 9: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat: 設定 Sail 環境（PHP 8.5 + pgvector/pg18 + Redis）

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 4: 啟用 pgvector 擴充並升級 PHP 約束至 ^8.5

新增 migration 建立 `vector` 擴充；確認容器 8.5 後，把 `composer.json` 的 PHP 約束升到 `^8.5`。

**Files:**
- Create: `database/migrations/0001_01_01_000000_enable_pgvector_extension.php`
- Modify: `composer.json`（`require.php` → `^8.5`）

**Interfaces:**
- Consumes: Task 3 的 Sail/PG18 環境
- Produces: 已啟用的 `vector` 擴充（後續資料表切片可用向量欄位）；鎖死 8.5 約束

- [ ] **Step 1: 建立 pgvector 擴充 migration**

Create `database/migrations/0001_01_01_000000_enable_pgvector_extension.php`：
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
    }

    public function down(): void
    {
        DB::statement('DROP EXTENSION IF EXISTS vector');
    }
};
```
> 檔名前綴 `0001_01_01_000000` 確保此 migration 最先執行（早於未來的資料表）。

- [ ] **Step 2: 執行 migration**

Run:
```bash
cd ~/ai-chat && ./vendor/bin/sail artisan migrate --force
```
Expected: 顯示 `enable_pgvector_extension` 已執行（DONE）

- [ ] **Step 3: 驗證 vector 擴充已建立**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail psql -c "SELECT extname FROM pg_extension WHERE extname='vector';"
```
Expected: 輸出含一列 `vector`

- [ ] **Step 4: 升級 composer.json 的 PHP 約束至 ^8.5**

編輯 `composer.json`：
before:
```json
        "php": "^8.3",
```
after:
```json
        "php": "^8.5",
```
> 實際原值可能為 `^8.3`/`^8.4`，依檔案現值替換為 `^8.5`。

- [ ] **Step 5: 在容器內更新依賴並驗證**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail composer update --no-interaction 2>&1 | tail -5
```
Expected: 成功完成，無「requires php」衝突。
> 若某套件不支援 8.5 → 停下回報該套件名稱，勿強制 `--ignore-platform-reqs`。

- [ ] **Step 6: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "feat: 啟用 pgvector 擴充並鎖定 PHP ^8.5

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

### Task 5: 工具鏈與品質基線（Larastan + Pint + smoke test）

裝好靜態分析與格式工具，寫一個最小 smoke test 驗證 health endpoint、DB 連線、pgvector，確保全綠。

**Files:**
- Create: `phpstan.neon`、`pint.json`、`tests/Feature/HealthCheckTest.php`
- Modify: `phpunit.xml`（測試連線指向 pgsql testing）

**Interfaces:**
- Consumes: Task 4 的 vector 擴充與 8.5 環境
- Produces: 綠燈的 `sail artisan test`、`sail pint --test`、`sail php ./vendor/bin/phpstan analyse`

- [ ] **Step 1: 安裝 Larastan（容器內）**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail composer require larastan/larastan --dev --no-interaction 2>&1 | tail -3
```
Expected: 安裝成功

- [ ] **Step 2: 建立 phpstan.neon**

Create `phpstan.neon`：
```neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
        - database/
    level: 5
```

- [ ] **Step 3: 建立 pint.json**

Create `pint.json`：
```json
{
    "preset": "laravel"
}
```

- [ ] **Step 4: 設定 phpunit.xml 使用 pgsql testing 連線**

在 `phpunit.xml` 的 `<php>` 區段，將測試 DB 指向 pgsql（移除預設的 sqlite in-memory 設定，改用 pgsql testing 資料庫）：
```xml
        <env name="DB_CONNECTION" value="pgsql"/>
        <env name="DB_DATABASE" value="testing"/>
```
> Sail 的 pgsql 映像已透過 `create-testing-database.sql` 預建 `testing` 資料庫；若未自動建立，於 Step 6 失敗時手動 `sail psql -c "CREATE DATABASE testing"`。

- [ ] **Step 5: 寫 smoke test（先讓它失敗）**

Create `tests/Feature/HealthCheckTest.php`：
```php
<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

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
```
> `RefreshDatabase` 會在 testing 資料庫跑 migration，連帶建立 `vector` 擴充，故第三個測試能通過。

- [ ] **Step 6: 跑測試（驗證全綠）**

Run:
```bash
cd ~/ai-chat && ./vendor/bin/sail artisan test --filter=HealthCheckTest
```
Expected: `Tests: 3 passed`
> `/up` 為 Laravel 內建 health route，預設存在。

- [ ] **Step 7: 跑 Pint 與 PHPStan**

Run:
```bash
cd ~/ai-chat
./vendor/bin/sail pint --test
./vendor/bin/sail php ./vendor/bin/phpstan analyse --no-progress
```
Expected: Pint 無待修正、PHPStan `[OK] No errors`
> 若 Pint 報格式問題，先 `sail pint` 自動修正再重跑。

- [ ] **Step 8: 全套測試最終確認**

Run:
```bash
cd ~/ai-chat && ./vendor/bin/sail artisan test
```
Expected: 全部 PASS

- [ ] **Step 9: Commit**

```bash
cd ~/ai-chat
git add -A
git commit -m "test: 加入工具鏈基線（Larastan/Pint）與 smoke test

Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>"
```

---

## 驗收對照（對應 spec Acceptance）

1. `sail up` 起得來且 PHP 8.5 → Task 3 Step 7
2. `migrate` 成功且 `vector` 擴充建立 → Task 4 Step 2-3
3. `test` / `pint` / `phpstan` 綠燈 → Task 5 Step 6-8
4. repo 無 Node 殘留與雙棧註記 → Task 1 Step 9

## 收尾（全部 Task 完成後）

- [ ] 在 `docs/ai/progress/` 新增日誌：`2026-06-17-env-foundation-impl.md`（改動檔案、驗收結果、下一步＝核心資料庫 schema 切片）。
- [ ] 視需要更新 `docs/ai/MEMORY.md`「當前狀態」為「環境地基完成，進入資料庫實作」。
- [ ] 開 PR（`feat/env-foundation` → `main`），依 `.github/PULL_REQUEST_TEMPLATE.md` 填寫。
