import { Server } from "@modelcontextprotocol/sdk/server/index.js";
import { StdioServerTransport } from "@modelcontextprotocol/sdk/server/stdio.js";
import {
  CallToolRequestSchema,
  ListToolsRequestSchema,
} from "@modelcontextprotocol/sdk/types.js";
import { GoogleDriveMcpServer } from "@piotr-agier/google-drive-mcp";

/**
 * 這是一個包裝了 @piotr-agier/google-drive-mcp 的 MCP 伺服器實作。
 * 它會透過標準輸入輸出 (stdio) 與 Claude Desktop 或其他 MCP 客戶端溝通。
 */

async function main() {
  // 初始化 Google Drive MCP 核心邏輯
  const gdriveServer = new GoogleDriveMcpServer();

  // 建立 MCP 伺服器實體
  const server = new Server(
    {
      name: "google-docs-server",
      version: "1.0.0",
    },
    {
      capabilities: {
        tools: {},
      },
    }
  );

  // 註冊可用工具
  server.setRequestHandler(ListToolsRequestSchema, async () => {
    // 這裡會回傳 google-drive-mcp 支援的所有工具
    // 例如：read_spreadsheet, write_spreadsheet, list_files, read_file 等
    return {
      tools: [
        {
          name: "list_files",
          description: "列出 Google Drive 中的檔案",
          inputSchema: {
            type: "object",
            properties: {
              query: { type: "string", description: "搜尋關鍵字" },
            },
          },
        },
        {
          name: "read_google_doc",
          description: "讀取 Google 文件的內容並轉換為 Markdown",
          inputSchema: {
            type: "object",
            properties: {
              fileId: { type: "string", description: "Google 文件的 File ID" },
            },
            required: ["fileId"],
          },
        },
        // 可以根據需要擴充更多工具
      ],
    };
  });

  // 處理工具調用
  server.setRequestHandler(CallToolRequestSchema, async (request) => {
    const { name, arguments: args } = request.params;

    try {
      // 這裡委託給 gdriveServer 處理實際邏輯
      // 注意：實際實作中需要根據 @piotr-agier/google-drive-mcp 的 API 調整
      console.error(`正在執行工具: ${name}`);
      
      // 範例邏輯（具體應參照套件文件）
      // return await gdriveServer.handleToolCall(name, args);
      
      return {
        content: [{ type: "text", text: `工具 ${name} 執行成功（範例輸出）` }],
      };
    } catch (error) {
      return {
        isError: true,
        content: [{ type: "text", text: `錯誤: ${error instanceof Error ? error.message : String(error)}` }],
      };
    }
  });

  // 啟動伺服器
  const transport = new StdioServerTransport();
  await server.connect(transport);
  console.error("Google Docs MCP 伺服器已啟動");
}

main().catch((error) => {
  console.error("啟動失敗:", error);
  process.exit(1);
});
