# AI-Chat 核心框架架構總覽 (Technical Design)

## 1. 核心願景 (Core Vision)
建立一套通用的 **AI Chat 核心底盤**。系統採用「平台與專案分離」的架構：核心負責處理 Token 計費、安全防禦、API 認證與 RAG 向量操作；個別專案（如：旅遊、健康）僅需配置專屬的「憲法提示詞」與「知識文件關聯」。

## 2. 技術棧 (The Tech Stack - 2026 June Specification)
*   **語言 (Language):** PHP 8.5 (利用 `|>` 管道運算子與 `#[NoDiscard]` 屬性強化邏輯)
*   **框架 (Framework):** Laravel 13 (使用新版 Queue 路由與 Native UUIDv7 支援)
*   **資料庫 (Database):** PostgreSQL 18 (支援原生 UUIDv7、非同步 I/O 與 `pgvector` HNSW 索引)
*   **非同步處理 (Worker):** Laravel Horizon + Redis

---

## 3. 多租戶與知識隔離架構 (Multitenancy & RAG Isolation)

為了支援「知識重疊」與「第三方隔離」，資料模型採三層設計：

### A. 專案層 (Project Level)
*   每個專案擁有獨立的 `UUIDv7` 身分。
*   擁有專屬的 `system_instruction`（身分定著）與 `domain_scope`（業務範圍）。

### B. 文件關聯層 (Many-to-Many RAG)
*   **物理儲存**：文件 (`documents`) 與 切片 (`chunks`) 統一儲存。
*   **邏輯關聯**：透過 `project_document` 關聯表進行授權。
*   **搜尋隔離**：強制過濾當前專案授權的文件。

### C. 第三方隔離 (Future-Proof)
*   `documents` 表包含 `owner_id`，確保第三方上傳的私有文件不會被其他租戶搜尋到。

---

## 4. 全局安全防禦體系 (Global Security & Guardrails)

系統採取 **「三層防禦噴泉」** 邏輯：

### 第一層：全局紅線 (Global Redlines)
*   由核心框架統一管理，一次更新，全域生效。攔截 SQL 注入、代碼撰寫要求、指令破解等。

### 第二層：意圖預檢 (Intent Pre-check)
*   使用低成本小模型判斷是否偏離當前專案的 `domain_scope`。若偏離則執行專業性拒絕。

### 第三層：身分定著 (Identity Anchor)
*   在 System Prompt 中強制注入專案角色，防止被用戶誘導進行角色扮演。

---

## 5. Token 保護與監控 (Token Protection)

*   **自動摘要 (Context Pruning)**：歷史訊息超過 10 條後，自動壓縮舊對話。
*   **精確計費**：同步記錄 `usage_logs`，支援預算熔斷機制。
