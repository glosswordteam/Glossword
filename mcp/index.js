import { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { StdioServerTransport } from "@modelcontextprotocol/sdk/server/stdio.js";
import mysql from "mysql2/promise";
import { z } from "zod";

const tablePrefix = process.env.GW_TABLE_PREFIX || "gw_";
if (!/^[A-Za-z0-9_]+$/.test(tablePrefix)) {
  throw new Error("GW_TABLE_PREFIX may contain only letters, digits, and underscores");
}

const connection = await mysql.createConnection({
  host: process.env.MYSQL_HOST || "mysql",
  port: Number(process.env.MYSQL_PORT || 3306),
  database: process.env.MYSQL_DATABASE || "glossword18",
  user: process.env.MYSQL_USER || "glossword",
  password: process.env.MYSQL_PASSWORD || "glossword",
  charset: "utf8mb4",
  supportBigNumbers: true,
  bigNumberStrings: true,
});

const server = new McpServer({
  name: "glossword-template-mcp",
  version: "1.0.0",
});

const themeIdSchema = z.string().min(1).max(128).regex(
  /^[A-Za-z0-9_-]+$/,
  "Theme ID may contain only letters, digits, underscores, and hyphens",
);
const templateKeySchema = z.string().min(5).max(128).regex(
  /^tpl_[A-Za-z0-9_]+$/,
  "Only template settings with keys starting with tpl_ are supported",
);
const contentSchema = z.string().max(65535).refine(
  (content) => Buffer.byteLength(content, "utf8") <= 65535,
  "Template content must fit a MySQL BLOB",
);

function textResult(value) {
  return {
    content: [{ type: "text", text: JSON.stringify(value, null, 2) }],
  };
}

function rawTextResult(value) {
  return {
    content: [{ type: "text", text: value }],
  };
}

function errorResult(error) {
  return {
    content: [{ type: "text", text: error.message }],
    isError: true,
  };
}

function registerTool(name, description, schema, handler, formatResult = textResult) {
  server.tool(name, description, schema, async (input) => {
    try {
      return formatResult(await handler(input));
    } catch (error) {
      return errorResult(error);
    }
  });
}

registerTool(
  "list_visual_themes",
  "List visual themes available in the Glossword database.",
  {},
  async () => {
    const [rows] = await connection.execute(
      `SELECT id_theme, theme_name FROM \`${tablePrefix}theme\` ORDER BY id_theme`,
    );
    return rows.map((row) => ({
      id_theme: row.id_theme,
      theme_name: row.theme_name.toString("utf8"),
    }));
  },
);

registerTool(
  "list_visual_theme_template_keys",
  "List template setting keys (tpl_*) for a visual theme.",
  { theme_id: themeIdSchema },
  async ({ theme_id }) => {
    const [rows] = await connection.execute(
      `SELECT settings_key FROM \`${tablePrefix}theme_settings\`
       WHERE id_theme = ? AND LEFT(settings_key, 4) = 'tpl_'
       ORDER BY settings_key`,
      [theme_id],
    );
    return rows.map((row) => row.settings_key);
  },
);

registerTool(
  "read_visual_theme_template",
  "Read one template setting from a visual theme.",
  {
    theme_id: themeIdSchema,
    settings_key: templateKeySchema,
  },
  async ({ theme_id, settings_key }) => {
    const [rows] = await connection.execute(
      `SELECT settings_value FROM \`${tablePrefix}theme_settings\`
       WHERE id_theme = ? AND settings_key = ?`,
      [theme_id, settings_key],
    );
    if (rows.length !== 1) {
      throw new Error(`Expected one matching template; found ${rows.length}`);
    }
    return rows[0].settings_value.toString("utf8");
  },
  rawTextResult,
);

registerTool(
  "update_visual_theme_template",
  "Update one tpl_* template. The write succeeds only if expected_content still matches the database value.",
  {
    theme_id: themeIdSchema,
    settings_key: templateKeySchema,
    expected_content: contentSchema,
    new_content: contentSchema,
  },
  async ({ theme_id, settings_key, expected_content, new_content }) => {
    if (new_content.length === 0) {
      throw new Error("Template content must not be empty");
    }
    if (expected_content === new_content) {
      return { updated: false, message: "Database content already matches." };
    }

    await connection.beginTransaction();
    try {
      const [result] = await connection.execute(
        `UPDATE \`${tablePrefix}theme_settings\`
         SET settings_value = ?,
             date_modified = UNIX_TIMESTAMP(),
             date_compiled = 0,
             code = '',
             code_i = ''
         WHERE id_theme = ? AND settings_key = ? AND settings_value = ?`,
        [new_content, theme_id, settings_key, expected_content],
      );
      if (result.affectedRows !== 1) {
        throw new Error(
          "Template was not updated: it was not found or its content changed. Read it again before retrying.",
        );
      }
      await connection.commit();
      return { updated: true, theme_id, settings_key };
    } catch (error) {
      await connection.rollback();
      throw error;
    }
  },
);

const transport = new StdioServerTransport();
await server.connect(transport);

async function shutdown() {
  await server.close();
  await connection.end();
}

process.once("SIGINT", () => shutdown().catch((error) => {
  console.error(error);
  process.exitCode = 1;
}));
process.once("SIGTERM", () => shutdown().catch((error) => {
  console.error(error);
  process.exitCode = 1;
}));
