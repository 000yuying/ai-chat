# 2026-06-17 — PR Template 與 Release 策略

- **執行者**：Claude
- **參考**：`~/line_menu_bot_backend` 的 `release.yml`、`00_core_mandates.md`、`package.json` release 設定
- **改動檔案**：
  - 新增 `.github/PULL_REQUEST_TEMPLATE.md`（已先行 commit `f222c46`）
  - 更新 `docs/ai/04_deployment.md`（新增「Release 策略(規劃)」段）
- **決定**：
  - **PR Template**：採用，落實 `CONTRIBUTING.md` 的 PR 規範到 GitHub UI。
  - **Semantic Release**：**暫不啟用**。雖然本專案是 Node 專案、工具可原生運作，但設計階段多為文件 commit，現在發版會產生版號噪音。待 Laravel 實作開始、有實際功能可發布時再加（how-to 已記於 `04_deployment.md`）。
- **遺留 / 下一步**：
  - 實作開始時依 `04_deployment.md` 的步驟啟用 semantic-release。
  - CI（Pint / Larastan / PHPUnit≥80%）同樣待 Laravel 實作後 wire up。