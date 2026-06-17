# 2026-06-17 — 補上測試與部署文件

- **執行者**：Claude
- **參考**：`~/line_menu_bot_backend`（成熟 Laravel 專案的 `docs/ai/04_deployment.md`、`05_testing.md` 與 CI 設定）
- **改動檔案**：
  - 新增 `docs/ai/03_testing.md`（測試規範，沿用編號慣例）
  - 新增 `docs/ai/04_deployment.md`（部署文件）
  - 新增 `docs/runbooks/README.md`（操作 SOP 佔位，規劃條目）
  - 更新 `README.md`（補齊 docs/ai 索引 02–04 與交叉連結）
- **完成事項**：
  - 依本專案實際技術棧（Laravel/PHP/PG18 + LLM/RAG）改寫，而非照抄 LINE 專案內容。
  - 測試文件對齊既有 TDD 立場，並依各 ADR 列出領域必測項目（多租戶隔離、三層安全、三段式回覆、Token 計費），強制 Mock LLM 不消耗 Token。
  - 部署文件保留參考專案的 nginx/Cloudflare/Docker 模式，補上 pgvector、Queue worker、LLM 金鑰等本專案特有設定，並標註「願景棧 vs 現況 MCP 伺服器」。
- **遺留 / 下一步**：
  - `docs/runbooks/` 具體 SOP 待 Laravel 實作開始後補齊。
  - 待 CI 建立時，落實 `--coverage --min=80` 與 Pint / Larastan 檢查。