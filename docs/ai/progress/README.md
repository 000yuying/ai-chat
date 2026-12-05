# 進度日誌 (Progress Log)

本目錄是 **append-only(只新增、不修改既有檔)** 的工作日誌。每次工作 session 由各 Agent / 協作者**新增一個檔**,而非共同編輯同一份 → 從根本避免多人 / 多 Agent 並發寫入 `MEMORY.md` 的 merge conflict。

## 與 MEMORY.md 的分工

- **`MEMORY.md`(穩定快照)**:當前階段、決策索引、**進行中**的下一步。低頻更新,衝突風險低。
- **本目錄(流水日誌)**:每次任務「做了什麼」的紀錄。高頻新增,各檔獨立不碰撞。
- **`docs/decisions/`(ADR)**:不變的「決策與理由」。

## 命名規範

`YYYY-MM-DD-<簡述>.md`,例如 `2026-06-17-init-db-migrations.md`。同日多筆就加序號或不同簡述。

## 每筆內容範本

```markdown
# 2026-06-17 — <任務簡述>

- **執行者**：Claude / Gemini / 人名
- **改動檔案**：...
- **完成事項**：...
- **遺留 / 下一步**：...(若影響全局,記得同步更新 MEMORY.md 的「下一步計畫」)
```

## 索引

| 日期 | 任務 | 執行者 |
|------|------|--------|
| [2026-06-17](./2026-06-17-docs-structure-optimization.md) | 文件結構優化(多 Agent 入口、ADR、CONTRIBUTING) | Claude |
| [2026-06-17](./2026-06-17-testing-deployment-docs.md) | 補上測試與部署文件(參考 line_menu_bot_backend) | Claude |
| [2026-06-17](./2026-06-17-pr-template-and-release-strategy.md) | PR Template 與 Release 策略(暫緩 semantic-release) | Claude |
| [2026-06-17](./2026-06-17-env-foundation-impl.md) | 環境地基切片實作(Laravel13+Sail+pgvector,5 task) | Claude |
| [2026-06-17](./2026-06-17-db-tenant-chat-impl.md) | 租戶+對話核心切片(3表+RLS+Eloquent scope,5 task) | Claude |
| [2026-06-18](./2026-06-18-db-rag-knowledge-impl.md) | RAG 知識庫資料層(documents/chunks/pivot+共享RLS,5 task) | Claude |
| [2026-06-18](./2026-06-18-rag-retrieval-impl.md) | RAG 檢索核心(pgvector cast+RetrievalService 相似度+priority,2 task) | Claude |
| [2026-06-22](./2026-06-22-rag-embedding-impl.md) | RAG Embedding 切片(domain migration + DB 註解) | Claude |
| [2026-06-22](./2026-06-22-chat-api-core-impl.md) | Chat API Core 切片全部完成（Task 1–4, 76/76 pass）| Claude |
| [2026-06-23](./2026-06-23-intent-guard-impl.md) | Intent Guard 第二層安全（Task 1–3, 90/90 pass）| Claude |
| [2026-06-23](./2026-06-23-tiered-reply-impl.md) | 三段式回覆 + RAG 檢索注入（Task 1–2, 101/101 pass）| Claude |
| [2026-06-23](./2026-06-23-identity-anchoring-impl.md) | Identity Anchoring 第三層安全（首尾錨點 + XML 隔離, 105/105 pass）| Claude |
| [2026-06-23](./2026-06-23-document-ingestion-impl.md) | Document Ingestion pipeline（EmbeddingStatus + Job GUC fix + API, 113/113 pass）| Claude |
| [2026-06-23](./2026-06-23-pii-output-sanitization-impl.md) | PII Masking + Output Sanitizer + jailbreak 防禦 + ProjectSeeder + SecurityQaTest | Claude |
| [2026-06-24](./2026-06-24-code-review-fixes.md) | Code Review 全面修正（Rate Limiting、RLS保障、UUID驗證、Redline多字詞組等，138/138 pass）| Claude |
| [2026-06-24](./2026-06-24-local-onboarding-seed-qa.md) | 本機啟動修正（compose owner bootstrap）、DocumentSeeder、QA 重跑+進階越獄章節、CrisisResponseService、PII 問句誤拒雙層修法（145/145 pass）| Claude |
| [2026-12-05](./2026-12-05-secrets-audit.md) | 機密／金鑰檢查（工作目錄與 127 個 Git 提交），確認本機環境金鑰、預設 DB 密碼與 Docker 夾帶風險 | Codex |
| [2026-12-05](./2026-12-05-readme-rewrite.md) | README 白話改寫，補齊 PM／工程師／QA 閱讀入口、啟動步驟與驗證方式 | Codex |
