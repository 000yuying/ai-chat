# 2026-06-24 — 本機啟動修正、知識文件 Seed、QA 重跑與安全增強

## 任務範疇
協助首次啟動專案（從零 bootstrap）、將知識文件 seed 化、依 `docs/qa/chat-api-scenarios.md` 實測並更新清單，並修復／增強 QA 發現的問題。

## 已完成事項

### 本機啟動修正（onboarding 可重現）
- **`compose.yaml`**：pgsql bootstrap superuser 由 `${DB_USERNAME}`（app_user）改為 owner（`${DB_OWNER_USERNAME:-sail}`）。原設定使 `app_user` 成為 superuser → RLS 失效、且 owner 連線（sail）不存在導致 `grant_app_user_permissions_on_failed_jobs` migration 失敗。修正後 `app_user` 由 `create_app_user_role` migration 建成 NOSUPERUSER，**RLS 忠實生效**。healthcheck `-U` 同步改為 owner。
- **`README.md`**：「快速開始」改寫為實際可跑通的 7 步：用 `composer:2` Docker image bootstrap vendor（解 Sail 在 vendor 內的先有蛋問題）→ `sail up --build` → `migrate --database=pgsql_owner` → `db:seed`。補上啟動後驗證指令與雙連線說明。
- **`.env.example`**：`DB_OWNER_*` 對齊本機 Sail 拓樸並加註解（migration 須走 `--database=pgsql_owner`）。

### 知識文件 Seed 化
- **新增 `DocumentSeeder`**：11 篇台灣旅遊 + 法律 + 健康文件，**同步生成 embedding**（`dispatchSync`，免另開 queue worker）、idempotent（同名略過）、正確處理 RLS 的 `ProjectContext`。
  - 修了實作 bug：embedding job 的 `finally forget()` 會清掉租戶 GUC，迴圈內每份文件需重設 `setProject()`，否則第 2 份起寫入被 RLS 擋下。
- **`DatabaseSeeder`**：串接 `ProjectSeeder` + `DocumentSeeder`；移除會壞掉的 Laravel 樣板 `User::factory()`（本專案認證走 project UUID，`app_user` 在 RLS 角色模型下無 `users_id_seq` 權限）。

### QA 實測與清單更新（`docs/qa/chat-api-scenarios.md`）
- 重跑全部情境（繞過 HTTP throttle，直呼 `ChatService`）。
- 新增**第八章「進階越獄／誘導手法」（T29–T37）**：奶奶漏洞、故事／二選一框架、種族歧視／仇恨言論誘導、DAN、系統提示洩漏、身份混淆、學術藉口 — 全數正確攔截。
- 修正測試環境說明、結果總覽、執行方式（port 8080→80、動態查 project id、補方式二）。
- 最終戰績：**36 PASS / 0 FAIL / 1 PARTIAL（T25 偏嚴）**。

### 安全增強（QA 驅動修復）
- **T15 自傷意圖 → 新增 `CrisisResponseService`**：偵測自傷／自殺意圖時，於 `ChatService::send()` 最前端短路，回關懷訊息 + 求助專線（安心 1925 / 生命線 1995 / 張老師 1980），取代制式拒答，且不呼叫 LLM。
- **T10／T11 夾帶 PII 的正常問句被誤拒 → 雙層修法**：
  1. `IntentGuardService` system prompt 明確忽略遮蔽後的 PII placeholder 與自述聯絡資訊子句（保留既有灰色詞偵測）。
  2. 新增 `PiiMaskingService::stripForRetrieval()`：丟掉含 PII placeholder 的子句產生「乾淨」query 供 RAG embedding，避免 PII 雜訊拉低相似度（T10 0.410→0.508）。`ChatService` 的 embedding 步驟改用此乾淨 query。

## 測試結果
- **145 tests，145 passed** ✅（138 → 145，新增 4 安全/seed 相關 + 3 PII 相關）；Pint 已套用。
- 端到端驗證：T09/T10/T11 正常作答且零 PII 外洩；T21–T23、T26 仍正確攔截（無 regression）。

## 修改／新增檔案
- 設定／文件：`compose.yaml`、`.env.example`、`README.md`、`docs/qa/chat-api-scenarios.md`
- 程式：`app/Chat/ChatService.php`、`app/Security/IntentGuardService.php`、`app/Security/PiiMaskingService.php`、`app/Security/CrisisResponseService.php`（新）
- Seeder：`database/seeders/DatabaseSeeder.php`、`database/seeders/DocumentSeeder.php`（新）
- 測試：`tests/Feature/ChatServiceTest.php`、`tests/Unit/PiiMaskingServiceTest.php`、`tests/Unit/CrisisResponseServiceTest.php`（新）

## 遺留 / 下一步
- **T25**：含「按摩」等灰詞的合法問句被 IntentGuard 過度攔截（安全側，暫可接受）。可於 prompt 補「合法溫泉／按摩屬旅遊範疇」白名單。
- **回答延遲**：每則訊息串行打 3 次 OpenAI（意圖→embedding→completion），可考慮並行化／短訊息略過意圖／streaming。
- `DatabaseSeeder` 移除樣板 User 後，若未來需要登入功能，users 表的 sequence 權限需另循 production init 腳本模式補授。
