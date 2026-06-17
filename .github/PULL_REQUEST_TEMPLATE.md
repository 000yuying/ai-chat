<!--
本模板對應 CONTRIBUTING.md 的 PR 流程。請完整填寫，方便審查者快速理解。
Commit 請遵循 Conventional Commits（feat / fix / docs / refactor / test / chore）。
-->

## 變更內容 (What)

<!-- 這個 PR 改了什麼？簡述重點。 -->

## 動機 (Why)

<!-- 為什麼要改？解決什麼問題 / 對應哪個任務或 spec。 -->

## 驗證方式 (How verified)

<!-- 如何確認可行？貼上測試指令與結果，或手動驗證步驟。 -->

```bash
# 例：php artisan test tests/Feature/Api
```

## 檢查清單 (Checklist)

- [ ] Commit 訊息符合 Conventional Commits 格式
- [ ] 通過測試與格式檢查（PHP：`php artisan test` + Pint；Node：`package.json` 腳本）
- [ ] 無寫死 API Key / 敏感資訊（一律走 `.env`）
- [ ] 若有重大架構決策 → 已新增 ADR 至 `docs/decisions/` 並更新索引
- [ ] 若影響進度或下一步 → 已在 `docs/ai/progress/` 新增日誌（必要時更新 `docs/ai/MEMORY.md`）
- [ ] 改動範圍正確（未把 PHP 願景棧與現況 Node.js MCP 伺服器混用）

## 相關連結 (References)

<!-- 對應的 spec / ADR / issue，例如：closes #1、docs/specs/03_RAG_Implementation.md -->