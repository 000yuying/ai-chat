# 2026-06-17 — 文件結構優化(多 Agent 協作)

- **執行者**：Claude
- **改動檔案**：
  - 新增 `AGENTS.md` / `CLAUDE.md` / `GEMINI.md` / `.cursor/rules/00-entrypoint.mdc`（多 Agent 統一入口）
  - 新增 `docs/decisions/`（ADR 0001–0005 + README 索引）
  - 新增 `CONTRIBUTING.md`（人類協作者規範）
  - 新增 `docs/ai/progress/`（append-only 進度日誌）
  - 重整 `docs/ai/MEMORY.md`（決策改為連結 ADR、進度移至本目錄）
  - 更新 `docs/ai/02_agent_handoff.md`（移交流程改為新增 progress 檔）
- **完成事項**：
  - 解決「不同 Agent 不會自動讀取 `docs/ai/` 規範」的入口問題。
  - 解決「多 Agent 並發寫 `MEMORY.md` 必然衝突」的問題（拆出 append-only 日誌）。
  - 將分散在 `MEMORY.md` 的核心決策沉澱為可追溯的 ADR。
  - 明確標註「實作現況(Node.js MCP) vs 目標願景(Laravel/PHP)」的落差。
- **遺留 / 下一步**：
  - `docs/runbooks/`(部署 / 回滾手冊)待有實作後再建。
  - MEMORY.md「下一步計畫」維持原本的 DB 實作 / 安全層 / RAG 引擎 / API 開發。