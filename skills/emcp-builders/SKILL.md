---
name: "Page Builders (Tier 1 & Tier 2)"
description: "Inspecting and editing Bricks, Breakdance, Divi 5, Oxygen 6, Beaver Builder, Avada, Flatsome, WPBakery, Kirki, Thrive, and Visual Composer"
---

# Page Builders Integration Guide

Heretek Control Core supports Elementor, Gutenberg, and 11 additional WordPress page builders through `EMCP_Tools_Builder_Integration_Base`.

## Tier 1 Builders

- **Bricks**: Read Bricks context, page element trees, templates, and global elements (`get-context`, `get-page`, `list-templates`, `list-global-elements`), and update page element trees (`update-page` for content, header, or footer).
- **Breakdance**: Inspect Breakdance context, page trees, and templates (`get-context`, `get-page`, `list-templates`), and update page element trees (`update-page`).
- **Divi 5**: Read and mutate Divi 5 block-serialized layouts and module attributes.
- **Oxygen 6**: Inspect Oxygen context, page trees, responsive classes, design tokens, templates, components, and conditions (`get-context`, `get-page`, `get-classes`, `get-design-tokens`, `list-templates`, `list-components`, `get-conditions`), and update page trees, global classes, and template conditions (`update-page`, `update-classes`, `update-conditions`).

## Tier 2 Builders

- **Beaver Builder**, **Avada (Fusion Builder)**, **Flatsome (UX Builder)**, **WPBakery Page Builder**, **Kirki Customizer**, **Thrive Architect**, and **Visual Composer**.

## Safe Editing Workflow

1. Check builder detection and active status before attempting writes.
2. Read the current page tree or shortcode structure first.
3. Apply minimal structural edits, preserving existing IDs and CSS classes where possible.
4. Confirm the saved output with a follow-up read call and check Change History if rollback is needed.
