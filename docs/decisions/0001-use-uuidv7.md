# 0001 — 全面採用 UUIDv7 作為主鍵

- **狀態**：Accepted
- **相關**：[0005 技術棧](./0005-tech-stack.md)、[`docs/specs/01_Database_Schema.md`](../specs/01_Database_Schema.md)

## 背景 (Context)

本框架為多租戶 AI 對話系統，資料表（`projects`、`documents`、`messages` 等）需要全域唯一識別碼。自增整數 (auto-increment) 會洩漏資料量、難以跨服務合併、且不利於分散式寫入。傳統 UUIDv4 雖隨機唯一，但完全亂序會破壞 B-Tree 索引的寫入區域性，導致索引膨脹與寫入效能下降。

## 決策 (Decision)

全面採用 **UUIDv7** 作為所有主鍵。UUIDv7 內含時間戳前綴，兼具：

- 全域唯一、不洩漏序列資訊。
- **時間排序性**：新紀錄的鍵值單調遞增，保留索引寫入區域性。
- Laravel 13 原生支援，PostgreSQL 18 可高效儲存。

## 取捨與後果 (Consequences)

- ✅ 兼顧唯一性與排序效能，適合高頻寫入的訊息表。
- ✅ 可依主鍵近似時間排序，減少額外的 `created_at` 索引需求。
- ⚠️ 16 bytes 比 bigint 大，索引體積較高；對本專案的查詢模式可接受。
- ⚠️ 依賴 UUIDv7 的時間戳，須確保產生端時鐘可靠。