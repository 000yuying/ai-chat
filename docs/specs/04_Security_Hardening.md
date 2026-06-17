# 資安加固與漏洞防禦 (Security & Hardening)

## 1. 間接提示詞注入 (Indirect Injection)
*   對外部文件進行 Ingestion 前掃描。
*   在 Prompt 中宣告資料權限，防止參考資料取代系統指令。

## 2. 數據權限隔離 (Multitenancy Safety)
*   **Row-Level Security (RLS)**：在 PostgreSQL 18 開啟 RLS，確保專案資料物理隔離。
*   **UUIDv7**：防止透過連續 ID 進行的爬取攻擊。

## 3. PII (個人資訊) 保護
*   實作 PII Middleware，在數據發往外部 LLM 前自動遮蔽身分證、電話、信用卡等敏感資訊。

## 4. 輸出安全 (Output Sanitization)
*   偵測回傳內容中是否包含系統指令關鍵字。
*   攔截非預期的程式碼輸出，防止 AI 被利用於生成惡意腳本。
