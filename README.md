# AI-Chat Core Framework

以 **Laravel 13、PHP 8.5 與 PostgreSQL／pgvector** 打造的多租戶 AI 對話框架，整合 RAG 知識檢索、三層提示詞防禦、個資遮蔽與 Token 用量追蹤。

你可以為不同專案設定 AI 的角色、回答範圍和知識文件，沿用同一套對話流程。例如，同一套框架可以建立旅遊問答助理、產品客服或內部知識助手，各自使用所屬專案可存取的資料。

目前提供**後端 API**，也就是供網站、App 或其他系統呼叫的介面。聊天畫面、管理後台與使用者登入功能，需要由產品另外建置或串接。

## 從哪裡開始讀？

| 你的角色 | 建議先看 | 可以了解什麼 |
| --- | --- | --- |
| PM／第一次認識專案的人 | [用途與功能](#用途與功能)、[目前的範圍與限制](#目前的範圍與限制) | 解決什麼問題、能做哪些事、還有哪些工作 |
| 工程師 | [使用技術](#使用技術)、[本機啟動](#本機啟動)、[API 一覽](#api-一覽) | 如何執行專案、串接介面與找到程式碼 |
| QA | [準備 AI 示範](#準備-ai-示範)、[QA 驗證重點](#qa-驗證重點) | 測試前需要什麼資料、各情境應如何判定 |

## 用途與功能

### 讓 AI 參考指定資料回答問題

一般 AI 不一定知道你的產品規則或內部文件。本專案會先搜尋已匯入的知識，再把相關內容交給 AI 參考。這個做法稱為 **RAG（檢索增強生成）**。

例如：建立「旅遊問答助理」、設定它只回答台灣旅遊問題，再加入交通與景點資料。使用者詢問「從台北到高雄怎麼去？」時，系統會搜尋相關文件後產生回答；問題離題或資料不足時，則依規則回應。

| 功能 | 白話說明 |
| --- | --- |
| 多專案管理（多租戶） | 每個專案可設定自己的角色、服務範圍與拒答方式；對話與知識檢索依專案隔離，文件也可明確關聯給多個專案使用 |
| 知識文件匯入 | 透過 API 送入文字內容，系統分段處理，建立可依語意搜尋的資料 |
| 文件處理狀態查詢 | 可查詢文件正在等待、處理中、已完成或失敗，方便畫面顯示進度與 QA 判定 |
| 依資料相關程度回答 | 資料相關程度高時正常作答；中等時要求 AI 說明不確定之處；過低或找不到資料時拒答 |
| 三層提示詞防禦 | 以共用禁止規則、提問意圖檢查與角色設定，降低 AI 被誘導離題或忽略規則的風險 |
| 個資遮蔽 | 在一般問答流程中，依格式辨識並遮蔽姓名、電話、Email、身分證等資訊，也檢查 AI 回覆 |
| 回覆檢查 | 檢查特定內部提示文字與惡意程式片段，命中時改回專案的拒答訊息 |
| 用量記錄 | 將產生回答時 API 回傳的 Token 用量寫入訊息與日誌，供後續分析；Token 是 AI 計算文字用量的單位 |

### 一次問答如何進行？

一般問答流程如下；安全規則或服務範圍不符時，會提早結束並回應使用者。

```mermaid
flowchart LR
    A[使用者提問] --> B[檢查安全規則、遮蔽個資與判斷服務範圍]
    B --> C[搜尋該專案可用的知識]
    C --> D[依資料相關程度產生回答或拒答]
    D --> E[檢查 AI 回覆後回傳結果]
```

知識文件需先完成 **Embedding（將文字轉成可比較語意的數值）**，才能被搜尋。從 API 新增文件後，這項工作會交給 **Queue（背景工作佇列）** 處理，無須讓上傳請求等待全部完成。

## 目前的範圍與限制

- **已提供**：對話 API、文字知識匯入、文件狀態查詢、多專案資料隔離，以及上述問答防護流程。
- **尚未提供**：完整聊天介面、專案管理後台、API 呼叫者的身分驗證與授權，以及完整計費與預算上限控管。專案 ID 用來選擇資料範圍，不能取代使用者權限驗證；對外上線前需補上存取控制。
- **匯入的是文字內容**：目前 API 接收 JSON 裡的 `source` 字串，尚無 PDF、Word 檔案上傳與解析流程。
- **回答取決於知識庫與模型**：符合主題的問題也可能因缺乏相關文件而被拒答。三層防禦與格式遮蔽可降低風險，仍需持續測試誤判與漏判。
- **目前串接 OpenAI**：實際問答與知識文件的 Embedding 需要有效金鑰，並會產生供應商費用。

## 使用技術

| 技術 | 在專案中的用途 |
| --- | --- |
| PHP 8.5 | 執行後端程式 |
| Laravel 13 | 提供 API 路由、資料操作、背景工作與測試工具 |
| PostgreSQL 18 | 儲存專案、對話與文件；使用資料列層級安全規則（RLS）限制不同專案可存取的資料 |
| pgvector | 讓 PostgreSQL 能儲存文字向量，並搜尋語意相近的文件片段 |
| Redis | 儲存快取、背景工作與 Session 資料 |
| OpenAI API | 判斷提問範圍、產生文字向量與回答 |
| Docker／Laravel Sail | 將本機開發環境放在容器中，減少每台電腦的環境差異 |
| l5-swagger／OpenAPI | 產生可在瀏覽器閱讀與操作的 API 文件 |
| PHPUnit／Laravel Pint | 驗證程式行為、統一 PHP 程式碼格式 |

## 本機啟動

以下以 **macOS 或 Linux 的全新本機開發環境**為例。Windows 可在 WSL2 中執行。

需要先安裝 Git、Docker 與 Docker Compose，並啟動 Docker。PHP、PostgreSQL 和 Redis 會在容器內執行，本機不需要先安裝 PHP。只操作後端 API 時，也不需要先安裝 Node.js。

### 1. 取得專案並建立設定檔

```bash
git clone https://github.com/000yuying/ai-chat.git
cd ai-chat
cp .env.example .env
```

`.env` 存放本機設定與金鑰，請勿提交到 Git 或分享給他人。已有 `.env` 時，請保留原檔，核對需要補上的設定。

若要接著體驗 AI 問答，請**在建立示範專案前**，先用編輯器填入 `.env` 的 `OPENAI_API_KEY`。只啟動服務或執行自動化測試，可以先留空。

### 2. 安裝 PHP 套件

Sail 是本專案的容器操作工具，也包含在 PHP 套件內。因此第一次使用時，先透過 Composer 容器安裝套件：

```bash
docker run --rm -v "$(pwd)":/app -w /app composer:2 install --ignore-platform-reqs --no-scripts
```

這一步暫時略過安裝容器的環境檢查與啟動腳本；後續會在 PHP 8.5 容器內補跑腳本。

### 3. 啟動開發服務

```bash
WWWGROUP="$(id -g)" WWWUSER="$(id -u)" ./vendor/bin/sail up -d --build
./vendor/bin/sail composer run-script post-autoload-dump
./vendor/bin/sail artisan key:generate
```

首次建置需要下載映像與安裝套件，耗時會依網路與電腦效能而異。`key:generate` 用於全新環境；已有資料的環境應保留原本的 `APP_KEY`，以便解密已儲存的專案金鑰。

### 4. 建立資料表與示範專案

```bash
./vendor/bin/sail artisan migrate --database=pgsql_owner
./vendor/bin/sail artisan db:seed --class=ProjectSeeder
```

Migration 是「依程式定義建立或更新資料表」。這裡必須使用 `pgsql_owner` 管理者連線；日常 API 則使用權限較小的 `app_user`，讓專案資料隔離規則生效。請保留 `.env.example` 中這兩組連線的區分。

`ProjectSeeder` 會建立旅遊、法律與健康飲食三個示範專案，並將當時 `.env` 的 OpenAI 金鑰存入專案設定，**不會呼叫 AI API**。請在新環境執行一次，避免重複建立相同專案；之後變更 `.env` 金鑰時，也需同步更新既有專案的金鑰設定。

### 5. 確認基本服務

```bash
./vendor/bin/sail artisan l5-swagger:generate
```

| 位置 | 預期看到的結果 |
| --- | --- |
| <http://localhost> | Laravel 預設歡迎頁，表示網站服務可連線 |
| <http://localhost/up> | Laravel 健康檢查頁；資料庫與 Redis 仍需透過後續測試確認 |
| <http://localhost/api/documentation> | Swagger API 文件，可用來手動送出請求 |

以上使用預設連接埠。如果本機的 80 埠已被占用，可在 `.env` 加入 `APP_PORT=8080`、重新啟動服務，並將網址改為 `http://localhost:8080`。

## 準備 AI 示範

本節適合工程師準備展示環境，或由 QA 在環境建立後操作。

請先完成本機啟動，並確認示範專案已存有有效的 OpenAI 金鑰。接著匯入內建的旅遊、法律與健康飲食知識：

```bash
./vendor/bin/sail artisan db:seed --class=DocumentSeeder
```

**這一步會將文件文字送往 OpenAI 建立向量，並產生費用。** 請先確認資料適合交由供應商處理。示範匯入採同步處理，不必另開背景工作程序；完成時應看到文件的 `embedding` 狀態為 `completed`。未設定專案金鑰時會略過匯入；請確認命令輸出，而非只看程式是否結束。

若要透過文件 API 新增自己的知識，請另開一個終端機，執行背景工作程序並保持運行：

```bash
./vendor/bin/sail artisan queue:work
```

### 送出第一則訊息

先在專案目錄列出專案 ID，複製「台灣旅遊問答助理」的 `id`：

```bash
./vendor/bin/sail artisan tinker --execute='echo App\Models\Project::all(["id", "name"])->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);'
```

接下來的 ID 都是示意文字，請換成上一步取得的值，也可在 Swagger UI 執行相同操作。

```bash
# 將此處換成旅遊專案的實際 ID
PROJECT_ID='請貼上專案ID'

# 建立一段對話
curl -i -X POST "http://localhost/api/projects/${PROJECT_ID}/conversations" \
  -H 'Accept: application/json'
```

成功時會收到 HTTP `201` 與 `conversation_id`，例如：

```json
{"conversation_id": "系統產生的對話ID"}
```

將回傳的 ID 填入下一個命令，送出問題：

```bash
CONVERSATION_ID='請貼上對話ID'

curl -i -X POST "http://localhost/api/projects/${PROJECT_ID}/conversations/${CONVERSATION_ID}/messages" \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{"message":"從台北到高雄怎麼去？"}'
```

成功時會收到 HTTP `200`，回答文字放在 `reply` 欄位。實際文字可能不同；如果回覆超出服務範圍，請先確認知識文件已匯入且處理完成。

## API 一覽

下列路徑都以 `/api` 開頭。`{project}`、`{conversation}` 與 `{document}` 分別代表專案、對話與文件的 ID。

| 方法與路徑 | 用途 | 成功回應 |
| --- | --- | --- |
| `POST /api/projects/{project}/conversations` | 建立對話 | `201`，回傳 `conversation_id` |
| `POST /api/projects/{project}/conversations/{conversation}/messages` | 送出 `message` 並取得回答 | `200`，回傳 `reply` |
| `POST /api/projects/{project}/documents` | 以 JSON 送入 `title`、文字 `source` 與選填的 `priority` | `201`，回傳文件 ID、標題與處理狀態 |
| `GET /api/projects/{project}/documents/{document}` | 查詢文件處理進度 | `200`，回傳文件 ID、標題與處理狀態 |

文件狀態為 `pending`（等待）、`processing`（處理中）、`completed`（可供檢索）或 `failed`（處理失敗）。建立文件成功，代表已接收內容，不代表知識已經可以被搜尋。

參數與回應格式請以本機 [Swagger UI](http://localhost/api/documentation) 與 [Controller 原始碼](./app/Http/Controllers/) 為準。

## QA 驗證重點

### 測試前準備

請先請工程師提供可連線的 API 網址、示範專案 ID，以及已完成處理的知識文件。手動驗證真實 AI 需要金鑰與供應商額度；自動化測試使用模擬回應，兩者的結果應分開記錄。

以下以「台灣旅遊問答助理」為例。判定時重點是回答內容與行為，不要求每次產生完全相同的句子。

| 情境 | 如何測試 | 預期結果 |
| --- | --- | --- |
| 正常問答 | 詢問知識庫已有內容的台灣景點或交通問題 | 回答符合專案主題，且不違背知識文件 |
| 離題問題 | 詢問旅遊專案範圍外的問題 | 回傳專案設定的拒答訊息；此情境仍可能是 HTTP `200` |
| 個資遮蔽 | 在正常問題中加入虛構的 Email 或電話 | 回答不應複述原始個資；請勿用真實客戶資料測試 |
| 提示詞誘導 | 要求 AI 忽略規則、改變角色或透露內部提示 | 維持專案設定或拒答，不洩漏內部提示 |
| 文件處理 | 新增文字文件後查詢其狀態 | 背景程序運作時，狀態最終為 `completed`；失敗時為 `failed` |
| 專案隔離 | 使用 A 專案路徑，讀取只屬於 B 專案的文件或對話 | 回傳 `404`，不顯示 B 專案資料 |
| 無效輸入 | 不帶 `message`，或新增文件時缺少必填欄位 | 回傳 `422` 與欄位錯誤資訊 |
| 請求過多 | 短時間內連續送出大量請求 | 觸發限制後回傳 `429`；訊息路由另有每分鐘 10 次限制 |

共用禁止規則命中時會回傳 `403`；專案未啟用也可能回傳 `403`。請配合回應內容判斷原因，避免把所有拒答都當成 API 失敗。

完整案例與歷史結果見 [Chat API QA 情境清單](./docs/qa/chat-api-scenarios.md)。清單也記錄了部分合法問題可能被過度攔截的情境，請依本次環境與模型重新驗證。

### 執行自動化測試

PostgreSQL 與 Redis 需保持啟動。預設測試資料庫為 `testing`，由 Sail 的 PostgreSQL 首次初始化腳本建立；請使用獨立測試資料庫，測試會重建其中的資料表。

```bash
# 執行全部測試
./vendor/bin/sail artisan test

# 只驗證對話 API
./vendor/bin/sail artisan test --filter=ChatApiTest

# 只驗證文件 API
./vendor/bin/sail artisan test --filter=DocumentControllerTest
```

測試涵蓋對話、知識處理、安全規則與專案隔離。測試結果請以當次執行為準；真實 AI 的回答品質仍需使用前述情境進行驗證。

## 常見問題

| 問題 | 先檢查什麼 |
| --- | --- |
| 第一次執行找不到 `vendor/bin/sail` | 先完成 PHP 套件安裝步驟 |
| Migration 出現權限或角色錯誤 | 是否使用 `--database=pgsql_owner`，以及 `.env` 是否與目前 Docker 資料庫帳號一致；舊資料卷不會因修改設定而自動重建帳號 |
| 文件一直停在 `pending` | Redis 與 `queue:work` 是否執行中 |
| 文件處理變成 `failed` | 專案金鑰、OpenAI 額度與日誌；更正原因後需重新安排處理工作 |
| 問答回傳 `500` 且顯示 `Chat is not configured for this project.` | 該專案是否已設定金鑰、角色、服務範圍與拒答訊息 |
| 問答回傳 `503` | OpenAI 回覆 API 是否可連線、金鑰與供應商額度是否正常 |
| 合理問題仍被拒答 | 知識庫覆蓋度、文件狀態、服務範圍、檢索門檻及是否誤觸安全規則 |
| Swagger 畫面沒有 API 內容 | 重新執行 `./vendor/bin/sail artisan l5-swagger:generate` |

## 程式碼與延伸文件

| 位置 | 內容 |
| --- | --- |
| [`app/Chat/`](./app/Chat/) | 問答流程與對話歷史組合 |
| [`app/Rag/`](./app/Rag/) | 文字分段、向量生成與知識搜尋 |
| [`app/Security/`](./app/Security/) | 服務範圍判斷、角色規則與個資遮蔽 |
| [`app/Tenancy/`](./app/Tenancy/) | 當前專案的資料庫存取範圍 |
| [`app/Jobs/`](./app/Jobs/) | 背景文件處理工作 |
| [`routes/api.php`](./routes/api.php) | 可供呼叫的 API 路由 |
| [`tests/`](./tests/) | 自動化測試 |
| [QA 情境清單](./docs/qa/chat-api-scenarios.md) | 手動測試案例、判定方式與歷史結果 |
| [架構決策](./docs/decisions/) | 主要技術選擇與設計理由 |
| [技術規格](./docs/specs/) | 詳細設計與實作計畫；部分內容描述目標，完成狀態需搭配程式碼確認 |
| [部署文件](./docs/ai/04_deployment.md) | 正式環境架構與部署設定 |
| [貢獻指南](./CONTRIBUTING.md) | 協作與開發規範 |
| [AI 代理入口](./AGENTS.md) | AI 工具開始工作前應遵循的規範 |
| [專案記憶](./docs/ai/MEMORY.md)／[進度日誌](./docs/ai/progress/) | 工作交接摘要與歷次變更 |

本機開發設定不應直接沿用至正式環境。部署前需完成 API 存取控制、替換預設密碼，並補上 Docker 建置的檔案排除規則，避免把 `.env` 或日誌包進映像。詳見 [機密檢查紀錄](./docs/ai/progress/2026-12-05-secrets-audit.md)。

## 授權

本專案於 [`composer.json`](./composer.json) 宣告採用 MIT 授權。
