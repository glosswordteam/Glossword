# Glossword template MCP server

This stdio MCP server runs in the Compose network and connects to the `mysql`
service. It does not publish the database port to the host.

Build the image after changing the server or its dependencies:

```sh
docker compose build mcp
```

Configure an MCP client to launch it from the repository root:

```json
{
  "mcpServers": {
    "glossword-templates": {
      "command": "docker",
      "args": [
        "compose",
        "--profile",
        "mcp",
        "run",
        "--rm",
        "-T",
        "mcp"
      ]
    }
  }
}
```

The server provides tools to list themes, list a theme's `tpl_*` settings, read
one template, and update one template. Updates require the exact current
content, so stale edits are rejected. Successful updates clear the compiled
template fields and reset `date_compiled` to make Glossword recompile the
template.

The server deliberately does not expose arbitrary SQL, inserts, or deletes.
It uses the development database credentials already configured in
`docker-compose.yml`; do not point this Compose stack at production data.
