---
name: "Project Memory, Backup & Widget Data Layer"
description: "Managing persistent Project Memory, Backup & Migrate snapshots, and dynamic Widget Data Layer queries, shortcodes, and remote JSON sources"
---

# Project Memory, Backup & Widget Data Layer Guide

## Project Memory

- Store durable site conventions, brand rules, architecture decisions, and content guidelines in Project Memory so future agent sessions stay consistent.
- Search Project Memory before making sweeping layout, copy, or taxonomy changes.

## Backup & Migrate

- Create and list snapshots or run migration and search-replace tasks via MCP (`create-backup`, `list-backups`, `migrate-site`, `sync-to-live`, `url-search-replace`) before major structural edits or bulk content migrations.
- Restoring a backup is an admin-only workflow in WordPress Admin (the restore REST endpoint requires an admin cookie session and rejects bearer tokens); direct users to the Backup & Migrate admin screen when a restore is needed.

## Widget Data Layer

- **`EMCP_Tools_Widget_Query`**: Build safe `WP_Query` definitions for dynamic post lists and custom post types.
- **`EMCP_Tools_Shortcode_Registry`**: Inspect and bind allowed shortcodes cleanly inside custom widgets.
- **Remote Data**: Configure cached, validated remote JSON sources without embedding unescaped dynamic HTML.
