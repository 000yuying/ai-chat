# 實作切片設計：環境地基 (Environment Foundation)

- **日期**：2026-06-17
- **狀態**：Approved（待實作）
- **類型**：實作切片設計（第一個切片）
- **相關**：[ADR 0005 技術棧](../../decisions/0005-tech-stack.md)、[04 部署](../../ai/04_deployment.md)、[03 測試](../../ai/03_testing.md)

## 背景 (Context)

專案完成架構設計與協作結構後進入實作。`MEMORY.md` 的下一步含 4 大子系統(DB → 安全層 → RAG → API),不應一次完成。本切片只建**環境地基**:一個能啟動、能連 DB、pgvector 可用、測試能跑綠的 Laravel/Sail 骨架,作為後續所有切片的前提。

repo 現況原為 Node.js MCP Google Docs 伺服器(pivot 前遺留),經確認與框架願景無關,於本切片一併移除,使 repo 收斂為純 Laravel 框架。

## 前置決策 (Decisions)

| # | 決策 | 理由 |
|---|------|------|
| 1 | PHP **8.5**,維持規範 | 保留 `\|>` pipe、`#[NoDiscard]` 等原設計(ADR 0005) |
| 2 | 本機開發走 **Laravel Sail (Docker)** | PHP 8.5 + PG18 + Redis 全在容器內,本機免裝 8.5,貼近 production |
| 3 | **Laravel 佔 repo 根** | 符合「本專案是 AI 框架」的定位 |
| 4 | **移除 Node MCP 伺服器** | pivot 前遺留,與框架願景無關;消除雙棧混淆 |
| 5 | pgvector 用 **`pgvector/pgvector:pg18`** 官方映像 | 免在 postgres:18 手動裝擴充 |
| 6 | spec 放 **`docs/specs/implementation/`** | 與架構規格區隔,符合 handoff 指引 |

## 範圍 (Scope)

### 目標目錄結構

```
/                         ← Laravel 13 佔根
├─ app/ bootstrap/ config/ database/ routes/ resources/ ...
├─ composer.json  artisan
├─ compose.yaml           ← Sail：php8.5 / pgvector-pg18 / redis
├─ phpunit.xml  pint.json  phpstan.neon
├─ .env.example           ← 含 LLM/RAG 預留變數（對齊 04_deployment）
├─ docs/                  ← 維持現狀（ai/ specs/ decisions/ runbooks/ progress/）
├─ AGENTS.md CLAUDE.md GEMINI.md CONTRIBUTING.md .cursor/
└─ （無 services/；MCP 已移除）
```

### 組件 A：Sail 環境（`compose.yaml`）

- `laravel.test`：Sail **PHP 8.5** image（`docker/8.5`）。
- `pgsql`：**`pgvector/pgvector:pg18`** 映像（PG18 + pgvector），含 `pg_isready` healthcheck。
- `redis`：`redis:alpine`，含 healthcheck。
- 一支 migration 執行 `CREATE EXTENSION IF NOT EXISTS vector;`,驗證 pgvector 可用。
- `.env.example` 設定 `DB_CONNECTION=pgsql`、`DB_HOST=pgsql`、`REDIS_HOST=redis`、`QUEUE_CONNECTION=redis`,並預留 `LLM_*` / `EMBEDDING_*` / `RAG_SCORE_*`(對齊 04_deployment）。

### 組件 B：移除 MCP 與雙棧清理

- 刪除：`src/`、`package.json`、`package-lock.json`、`tsconfig.json`、`dist/`、`src/mcp-server.d.ts`。
- 清理文件中「現況 vs 願景」雙棧註記，使其描述純 Laravel 框架：
  - `AGENTS.md`（移除「實作現況 vs 目標願景」段）
  - `.cursor/rules/00-entrypoint.mdc`（移除 Node/MCP 提示）
  - `docs/decisions/0005-tech-stack.md`（移除「現況落差」後果項）
  - `docs/ai/04_deployment.md`（移除「現況：MCP 伺服器」段與相關 Node 備註）
  - `docs/ai/03_testing.md`（移除 Node MCP 測試備註）
  - `docs/ai/MEMORY.md`（更新「實作現況 vs 願景」為「已收斂為 Laravel 框架」）
  - `README.md`（如有 Node 相關描述一併更新）

### 組件 C：工具鏈與品質基線

- **Pint**（PSR-12，`pint.json`）、**Larastan**（`phpstan.neon`）、**PHPUnit**（`tests/Unit` + `tests/Feature`，覆蓋率設定）。
- 一個最小 smoke test：health endpoint（`/up`）+ DB 連線可用。
- ⚠️ **不**新增 `.github/workflows/`(沿用既有決定,CI 待後續 wire up);本切片只把工具裝好、本機可跑綠。

## 驗收條件 (Acceptance)

1. `./vendor/bin/sail up -d` 啟動成功，`sail php -v` 顯示 **8.5.x**。
2. `sail artisan migrate` 成功，且 `vector` 擴充已建立（可查 `\dx` 或測試 `CREATE EXTENSION`）。
3. `sail artisan test` 綠燈；`sail pint --test`、`sail php ./vendor/bin/phpstan analyse` 通過。
4. repo 根已無 Node MCP 檔案；文件無殘留雙棧註記。

## 不在範圍 (Out of Scope)

- ❌ 業務資料表（`projects` / `documents` / `messages`）→ 下一切片。
- ❌ 安全層、RAG、Chat API、Token 計費 → 各自後續切片。
- ❌ GitHub Actions CI / semantic-release → 待實作成熟後（how-to 見 04_deployment）。

## 風險與注意 (Risks)

- **Scaffold 進既有 repo**：repo 非空(有 `docs/`、`.git`、根檔)。需以「Laravel 建到暫存目錄再合併、保留既有 `docs/`、`.git` 與協作檔」方式進行,勿覆蓋現有文件。
- **PHP 8.5 生態相容性**：Laravel 13 與套件對 8.5 的支援需在 `composer install` 時確認;若有套件未支援,回報而非強裝。
- **pgvector 映像版本**：確認 `pgvector/pgvector:pg18` tag 存在;若無,改用 postgres:18 + 手動裝擴充(migration 內 `CREATE EXTENSION`)。
