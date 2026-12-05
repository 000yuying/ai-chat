# 2026-12-05 — 專案機密與金鑰檢查

- **執行者**：Codex
- **任務**：確認工作目錄與 Git 歷史是否存在機密資料、寫死的金鑰或憑證。
- **改動**：僅新增本日誌、更新進度索引與 MEMORY 下一步；未修改憑證、程式或部署設定。

## 範圍與方法

- 工作目錄：掃描 262 個文字檔，包括被忽略的 `.env`、IDE 設定、Laravel 日誌與快取；排除第三方 `vendor/`、`node_modules/`、Git 內部檔案，另有 1 個二進位檔未做內容判讀。
- Git：使用 `git rev-list --objects --all` 與 `git cat-file --batch` 檢查本機所有 refs 可達的 127 個提交、421 個 blob，並檢查提交訊息。
- 使用自訂唯讀模式比對：常見供應商 API Key、AWS/GitHub/Google/Slack/Stripe 憑證、私鑰、JWT、含帳密的 URL、Laravel APP_KEY、敏感名稱賦值與高熵字串；另確認測試／文件占位值及個資格式候選。
- 全程僅輸出位置與遮蔽後的分類，未輸出真實金鑰、未呼叫供應商 API 驗證有效性。

## 結果

1. **本機存在機密，但未發現真實 API Key 或私鑰被提交。**
   - `.env:3` 的 `APP_KEY`、`.env:61` 的 `OPENAI_API_KEY` 均已填入非空值；後者符合 OpenAI Key 格式，是否仍有效未驗證。
   - `.env` 未被 Git 追蹤，由 `.gitignore:3` 排除；`git log --all -- .env` 無紀錄。
   - 本機這兩個金鑰的完整值未出現在受查 Git 歷史；其他模式比對亦未找到真實金鑰／私鑰候選。測試與計畫文件中的 API Key 為占位值。
   - `.env` 權限為 `0644`；若工作目錄允許其他本機使用者存取，檔案可被讀取，建議調整為 `0600`。

2. **已版本化的開發預設密碼仍被本機使用。**
   - `.env.example:21` 與 `docs/specs/implementation/2026-06-17-db-tenant-chat-plan.md:134` 含相同開發用 DB 密碼，且與目前 `.env:21` 相同。
   - `.env.example:31`、CI workflow 另含開發／測試預設密碼；不能視為正式環境的保密憑證。
   - 建議各環境使用獨立密碼；本次未連線資料庫確認伺服器實際密碼，亦未修改環境。

3. **Docker 本機建置有夾帶機密的風險。**
   - 根目錄沒有 `.dockerignore`，`docker/production/Dockerfile:33` 執行 `COPY . .`。
   - 若以含本機 `.env` 的根目錄作為 build context，該檔、日誌與其他本機檔案會被複製進映像；`.gitignore` 不會阻止 Docker 複製。
   - 建議新增 `.dockerignore`，排除 `.env` 與環境變體、私鑰、日誌、`.git/`、IDE 設定和第三方本機依賴；依部署需求保留 `.env.example`。
   - 未檢查已發布映像或 registry，不能據此宣稱既有映像已洩密；CI checkout 也不等同於包含本機 `.env` 的工作目錄。

4. **日誌含測試資料與密碼雜湊。**
   - `storage/logs/laravel.log:80` 等錯誤 SQL 記錄包含測試帳號 email 與密碼雜湊；檢出的 email 均屬範例網域。
   - 日誌被 Git 忽略，本次未檢出明文 API Key；分享日誌時仍應先遮蔽資料。
   - 測試／QA 文件中的身分證、電話與 email 格式出現在遮蔽功能測試情境，不能單憑格式命中認定為真實客戶個資。

## 限制與驗證

- 此為本機靜態檢查，並非所有型態機密均可由模式辨識；未存取資料庫、執行中的容器、已發布映像、遠端未抓取分支、Git 不可達物件或外部服務帳戶。
- 未安裝額外掃描器，環境內亦無 `gitleaks`／`trufflehog`；可在後續導入 CI secret scanning。
- 本次僅修改 Markdown，未執行應用程式測試；以 `git diff --check` 驗證文件格式。
- **下一步**：優先補 Docker build context 排除規則、替換環境預設密碼並收緊 `.env` 讀取權限；若確認某個金鑰曾隨檔案或映像對外分享，再撤銷並重新簽發該供應商金鑰。
