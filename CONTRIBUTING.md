# 貢獻指南 (Contributing)

本文件規範**人類協作者**的工作流程。AI 代理的規範請見 [`AGENTS.md`](./AGENTS.md) 與 `docs/ai/`。

## 開始之前

1. 閱讀 [`docs/ai/00_core_mandates.md`](./docs/ai/00_core_mandates.md) 了解 Code Style 與禁止行為。
2. 閱讀 [`docs/decisions/`](./docs/decisions/) 了解既有架構決策的脈絡。
3. 查看 [`docs/ai/MEMORY.md`](./docs/ai/MEMORY.md) 確認當前進度與下一步。

## 分支策略 (Branching)

- `main`：穩定分支，受保護，僅透過 PR 合併。**禁止直接 push 到 `main`**。
- 每個新功能 / 修復**都必須先從最新的 `main` 開分支**再進行：`feat/<簡述>`、`fix/<簡述>`、`docs/<簡述>`。
- 一個分支只做一件事，保持小而專注，便於審查。

## 變更範圍 (Scope)

> 與 [`docs/ai/02_agent_handoff.md`](./docs/ai/02_agent_handoff.md)「協作金律 → 最小化改動」一致，**人類與 AI 代理共用此規則**。

- **不超出任務範圍**：只改動本任務所需的程式碼，**不順手重構 / 改動範疇外的正常代碼**。
- 發現範疇外的問題 → 另開 issue 或獨立分支處理，**不混進當前 PR**。
- 格式化工具（Pint 等）只套用在本次改動的檔案，避免無關 diff 淹沒審查。

## Commit 規範 (Conventional Commits)

格式：`<type>(<scope>): <說明>`

| type | 用途 |
|------|------|
| `feat` | 新功能 |
| `fix` | 修復 |
| `docs` | 文件 |
| `refactor` | 重構（不改行為） |
| `test` | 測試 |
| `chore` | 雜項 / 建置 / 依賴 |

範例：`feat(rag): 加入權重優先級排序`、`docs(adr): 新增 0006 快取策略決策`。

## Pull Request 流程

> **CI 現況**：本專案**尚未**設定自動化 PR 檢查（無 `.github/workflows/`）。以下檢查目前**靠人工於本機執行**;待 Laravel 實作開始後,將依 [`docs/ai/04_deployment.md`](./docs/ai/04_deployment.md) 的 CI/CD 規劃 wire up（Pint + Larastan + `--coverage --min=80`）。

1. 確保通過測試與格式檢查（PHP 端：`php artisan test`；Node 端依 `package.json` 腳本）。
2. PR 說明須含：**改了什麼、為什麼、如何驗證**。
3. 若引入新的重大架構決策，**一併新增 ADR** 至 `docs/decisions/` 並更新其索引。
4. 若影響專案進度或決策，**更新 `docs/ai/MEMORY.md`**。
5. 至少一位協作者審查通過後方可合併。

## 並行協作注意事項

- **`docs/ai/MEMORY.md` 易產生衝突**：多人 / 多 Agent 同時修改時，請在小範圍內快速更新並儘早合併，避免長期持有未合併的變更。
- 重大決策請以 ADR 沉澱，而非散落在 commit 訊息或 PR 討論中。

## 何時該寫 ADR

當決策符合以下任一條件，請新增 ADR（見 [`docs/decisions/README.md`](./docs/decisions/README.md)）：

- 影響整體架構或跨多個模組。
- 難以回頭（資料模型、技術棧、安全模型）。
- 未來的人 / Agent 會問「為什麼當初這樣做」。