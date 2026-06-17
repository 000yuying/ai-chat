# Google Docs MCP Server

這是一個基於 Model Context Protocol (MCP) 的 Google Drive/Docs 伺服器，讓 AI (如 Claude) 可以讀取、搜尋及管理你的 Google 文件。

## 🚀 快速開始

### 1. 準備 Google Cloud 憑證
1. 前往 [Google Cloud Console](https://console.cloud.google.com/)。
2. 建立新專案。
3. 啟用 **Google Drive API** 和 **Google Docs API**。
4. 設定 **OAuth 同意畫面** (OAuth Consent Screen)，將自己新增為測試使用者。
5. 在「憑證」中建立一個 **OAuth 用戶端 ID**，類型選擇 **「桌面應用程式」(Desktop App)**。
6. 下載 JSON 憑證，並將其內容填入 `.env` 檔案中。

### 2. 設定環境變數
複製 `.env.example` 並重新命名為 `.env`：
```bash
cp .env.example .env
```
編輯 `.env` 並填入你的 `CLIENT_ID` 和 `CLIENT_SECRET`。

### 3. 安裝與執行
```bash
npm install
npm run build
npm start
```

## 🛠 配置到 Claude Desktop
將以下內容加入到你的 `claude_desktop_config.json`：

```json
{
  "mcpServers": {
    "google-docs": {
      "command": "node",
      "args": ["/你的專案絕對路徑/dist/index.js"],
      "env": {
        "GDRIVE_OAUTH_CLIENT_ID": "你的_CLIENT_ID",
        "GDRIVE_OAUTH_CLIENT_SECRET": "你的_CLIENT_SECRET",
        "GDRIVE_OAUTH_REDIRECT_URI": "http://localhost:3000"
      }
    }
  }
}
```
