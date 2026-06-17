# RAG 與對話處理實作 (Implementation Detail)

## 1. PHP 8.5 處理管道 (Pipe Operator)
使用 `|>` 運算子串接處理鏈：
`Input` -> `Global Redlines` -> `Intent Guard` -> `RAG Search` -> `Prompt Assembly` -> `LLM Stream`

## 2. 三段式回覆體驗 (Tri-Tier Response)
根據向量相似度分數 (`max_retrieval_score`) 動態調整語義：
1.  **高信心 (> 0.8)**：精確回答並標註來源。
2.  **灰色地帶 (0.5 - 0.79)**：使用「不確定但相關」的語氣，並引導用戶確認。
3.  **低信心 (< 0.5)**：執行專業性拒絕，告知資料庫查無資訊。

## 3. 非同步摘要處理
使用 Laravel 13 的非同步 Job 與 PHP 8.5 的 `#[NoDiscard]` 屬性，確保對話摘要被正確執行並存回資料庫。
