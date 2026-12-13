---
name: "Project Memory, Backup & Widget Data Layer"
description: "Managing persistent Project Memory, Backup & Migrate snapshots, and dynamic Widget Data Layer queries, shortcodes, and remote JSON sources"
---

# Project Memory, Backup & Widget Data Layer Guide

## Project Memory

- Store durable site conventions, brand rules, architecture decisions, and content guidelines in Project Memory so future agent sessions stay consistent.
- Search Project Memory before making sweeping layout, copy, or taxonomy changes.

## Backup & Migrate

- Create snapshots before major structural edits, plugin configuration updates, or bulk content migrations.
- Export and restore configuration bundles cleanly through the Backup & Migrate endpoints.

## Widget Data Layer

- **`EMCP_Tools_Widget_Query`**: Build safe `WP_Query` definitions for dynamic post lists and custom post types.
- **`EMCP_Tools_Shortcode_Registry`**: Inspect and bind allowed shortcodes cleanly inside custom widgets.
- **Remote Data**: Configure cached, validated remote JSON sources without embedding unescaped dynamic HTML.
