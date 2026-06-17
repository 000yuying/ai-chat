# 04 部署

> 本文描述**目標願景棧**(Laravel 13 + PHP 8.5 + PostgreSQL 18)的部署設計。目前 repo 實作為 Node.js MCP 伺服器(`src/`),其部署見文末「現況:MCP 伺服器」。

## Production 架構

```
Internet
    → Cloudflare（HTTPS 終止，SSL 模式：Full）
        → nginx（443 self-signed cert / 80 redirect）在 VM host 上
            → Docker container: Laravel Octane（127.0.0.1:80）
                → postgres 18 + pgvector（Docker，HNSW 向量索引）
                → redis（Docker，Cache / Session / Queue）
                → queue worker（Docker，非同步 Embedding 生成）
```

**重點:**
- nginx 在 host 上處理 443/80,Docker container 只監聽 `127.0.0.1:80`(不對外)。
- Cloudflare SSL 模式為 **Full**(接受 self-signed cert,origin 不需合法憑證)。
- **PostgreSQL 18 須安裝 `pgvector` 擴充**並建立 HNSW 索引(見 [ADR 0005](../decisions/0005-tech-stack.md))。
- **Embedding 生成走 Queue 非同步**(對應 `00_core_mandates.md` 架構命令),需常駐 queue worker。

## 本地開發

### 方式一:直接執行(SQLite,快速啟動)

```bash
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

> 注意:SQLite 無向量檢索能力,僅適合非 RAG 邏輯的快速開發;測 RAG 請用方式二。

### 方式二:Sail + PostgreSQL 18 + pgvector(貼近 production)

```bash
./vendor/bin/sail up -d                       # PostgreSQL 18 + Redis
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail artisan key:generate
./vendor/bin/sail down
```

`.env` 設定:

```
DB_CONNECTION=pgsql
DB_HOST=pgsql
DB_PORT=5432
DB_DATABASE=ai_chat
DB_USERNAME=sail
DB_PASSWORD=password
REDIS_HOST=redis
QUEUE_CONNECTION=redis
```

## 環境變數

| 變數 | 說明 | 預設值 |
|------|------|--------|
| `APP_ENV` | `local` / `production` | `local` |
| `APP_KEY` | Laravel 加密金鑰(`php artisan key:generate`) | — |
| `APP_URL` | 應用網址,production 填 `https://your-domain.com` | `http://localhost` |
| `DB_CONNECTION` | `sqlite`(local 非 RAG)/ `pgsql`(RAG / production) | `sqlite` |
| `DB_HOST` | production 填 `postgres`(Docker service 名稱) | `127.0.0.1` |
| `DB_PORT` | PostgreSQL 埠 | `5432` |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | 資料庫連線 | — |
| `REDIS_HOST` | production 填 `redis`(Docker service 名稱) | `127.0.0.1` |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | production 建議全設 `redis` | `database` |
| `LLM_PROVIDER` | LLM 供應商(`anthropic` / `openai` …) | — |
| `LLM_API_KEY` | LLM API 金鑰(**嚴禁寫死於代碼**) | — |
| `LLM_MODEL` | 對話模型名稱 | — |
| `EMBEDDING_API_KEY` | Embedding 模型金鑰 | — |
| `EMBEDDING_MODEL` | Embedding 模型名稱 | — |
| `RAG_SCORE_HIGH` / `RAG_SCORE_LOW` | 三段式回覆的相似度門檻 | 見 [ADR 0004](../decisions/0004-tiered-reply-by-similarity.md) |
| `SENTRY_LARAVEL_DSN` | Sentry DSN(production 建議填) | — |
| `DOCKERHUB_USERNAME` | Docker Hub 帳號(`docker compose pull` 需要) | — |

> 第三方 API Key 系統需預留多組金鑰的設計空間(見 `MEMORY.md` 注意事項)。

## CI/CD 流程

```
git push origin main
    → GitHub Actions: lint(Pint)→ static(Larastan)→ test(--coverage --min=80)
        → build Docker image → push to Docker Hub
    → GitHub Actions: self-hosted runner on VM
        → docker compose pull
        → docker compose up -d
        → php artisan migrate --force
    → 通知（Google Chat / Slack）
```

Docker image:`{DOCKERHUB_USERNAME}/ai-chat:main-latest`

### Release 策略(規劃,尚未啟用)

> **現況決定**:設計階段多為文件 commit,現在發版意義不大,故**暫不啟用** `semantic-release`,避免版號噪音。待 Laravel 實作開始、有實際功能可發布時再加。

啟用時的做法(本專案為 Node 專案,工具可原生運作):

1. `package.json` 加入 devDeps:`semantic-release`、`@semantic-release/commit-analyzer`、`@semantic-release/release-notes-generator`、`@semantic-release/changelog`、`@semantic-release/git`。
2. `package.json` 加 `"release"` 設定,plugins 依序:commit-analyzer → release-notes-generator → changelog(`CHANGELOG.md`)→ git(assets 至少含 `CHANGELOG.md`、`package.json`)→ github。
3. 新增 `.github/workflows/release.yml`:`on: push: branches: [main]`,跑 `npx semantic-release`(需 `contents/issues/pull-requests: write` 權限與 `GITHUB_TOKEN`)。
4. 若屆時已有 `composer.json`,改用 `semantic-release-multi-lang` 同步 bump `composer.json` + `VERSION`。

> 前提:commit 須遵循 Conventional Commits(`feat`→minor、`fix`→patch、breaking→major),本專案已採用。

## 部署相關檔案(規劃)

| 檔案 | 說明 |
|------|------|
| `docker/production/Dockerfile` | Production image 定義(含 pgvector client) |
| `docker/production/start.sh` | Container 啟動腳本(Octane + migrate) |
| `docker/production/docker-compose.yml` | Production compose(app / queue worker / postgres / redis) |
| `docs/runbooks/` | 全新 VM 設定 SOP、回滾流程(待補) |

## 注意事項

- Production DB 跑在 Docker 容器內(`DB_HOST=postgres`),須持久化 `postgres_data` named volume,**推版不可遺失向量資料**。
- **金鑰一律走 `.env`**,嚴禁寫死(`00_core_mandates.md` 禁止行為)。
- Embedding / 大量寫入走 Queue,production 須確保 queue worker 常駐並監控積壓。
- 每次模型調用記錄 `usage`,用於 Token 計費與異常偵測。
- Sentry 僅在 `production` 啟用。

## 現況:MCP 伺服器(Node.js)

目前 repo 的 `src/index.ts` 為 MCP Google Docs 伺服器,以 Node.js 執行:

```bash
npm install
npm run build      # 產出 dist/index.js
node dist/index.js # 由支援 MCP 的客戶端透過 stdio 啟動
```

此伺服器與上述 Laravel 框架為**不同部署單元**,勿混用其設定。