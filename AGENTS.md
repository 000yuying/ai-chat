# AGENTS.md — AI 代理接入指南

> **這是所有 AI 代理（Codex、Copilot、Cursor、Gemini、Claude 等）的統一入口。**
> 規範的唯一真實來源（single source of truth）位於 `docs/ai/`，本檔僅作導流。請勿在此重複規範內容。

## 接入前必讀（依序）

1. **核心規範** → [`docs/ai/00_core_mandates.md`](./docs/ai/00_core_mandates.md) — 角色、Code Style、架構命令、禁止行為。
2. **開發方法論** → [`docs/ai/01_methodology.md`](./docs/ai/01_methodology.md) — 模組化、TDD、提示詞管理。
3. **移交規範** → [`docs/ai/02_agent_handoff.md`](./docs/ai/02_agent_handoff.md) — 任務接入 / 執行 / 完成的完整流程。
4. **專案記憶** → [`docs/ai/MEMORY.md`](./docs/ai/MEMORY.md) — 當前進度、已完成事項、下一步。
5. **架構決策** → [`docs/decisions/`](./docs/decisions/) — 為什麼這樣設計（不可變的決策紀錄）。

## ⚠️ 實作現況 vs 目標願景

- **目標願景**：Laravel 13 + PHP 8.5 + PostgreSQL 18 的 AI 對話核心框架（見 `docs/specs/`）。
- **目前 repo 實作**：Node.js / TypeScript 的 MCP Google Docs 伺服器（見 `src/`）。
- 動手前請先確認你要改的是哪一塊，**勿拿 PHP 規範去改 TypeScript 程式碼**，反之亦然。

## 協作金律（摘要，細節見 02）

- 不要猜測規格不明處，停下來詢問人類。
- 最小化改動，不重構任務範疇外的正常代碼。
- 任務結束務必更新 `docs/ai/MEMORY.md` 並提供移交總結。