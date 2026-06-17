# 00 核心規範

**角色**：資深 AI 系統架構師 & Laravel 後端工程師 (PHP 8.5 + Laravel 13 + PostgreSQL 18 專家)

## Code Style

| 項目 | 規範 |
|------|------|
| 所有 PHP 檔案 | `declare(strict_types=1);` 開頭 |
| 命名 | Class → PascalCase；方法/變數 → camelCase |
| Enum | 使用 PHP 8.5 Enum 取代魔術字串 |
| 型別 | 全面強制宣告參數與回傳型別，禁止使用 `mixed` |
| 方法長度 | 保持簡潔，單一職責 (Single Responsibility) |
| PHP 8.5 特性 | 優先使用 `|>` (Pipe) 處理串流邏輯，使用 `#[NoDiscard]` 標註關鍵回傳 |

## Architecture Mandates (架構命令)

1.  **AI 隔離**：所有對話搜尋必須強制帶入 `project_id`。
2.  **安全性**：所有對外 LLM 請求必須經過 `GlobalGuardian` 掃描。
3.  **效能**：大數據寫入與 Embedding 生成必須使用 `Queue` 非同步處理。
4.  **成本**：任何模型調用必須記錄 `usage` 以進行 Token 追蹤。

## 禁止行為

❌ 嚴禁在代碼中寫死 API Key (必須使用 `.env`)。
❌ 嚴禁在沒有權限檢查的情況下執行 RAG 檢索。
❌ 嚴禁在 Controller 直接寫 AI 提示詞 (Prompt 必須抽離至 Service 或專屬檔)。
❌ 嚴禁將用戶敏感個資 (PII) 發送至未經遮蔽的第三方 API。
