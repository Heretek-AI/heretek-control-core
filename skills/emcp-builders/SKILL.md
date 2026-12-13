---
name: "Page Builders (Tier 1 & Tier 2)"
description: "Inspecting and editing Bricks, Breakdance, Divi 5, Oxygen 6, Beaver Builder, Avada, Flatsome, WPBakery, Kirki, Thrive, and Visual Composer"
---

# Page Builders Integration Guide

Heretek Control Core supports Elementor, Gutenberg, and 11 additional WordPress page builders through `EMCP_Tools_Builder_Integration_Base`.

## Tier 1 Builders

- **Bricks**: Read/write Bricks element trees, global classes, and templates.
- **Breakdance**: Inspect and update Breakdance document trees and design presets.
- **Divi 5**: Read and mutate Divi 5 block-serialized layouts and module attributes.
- **Oxygen 6**: Inspect and update Oxygen component trees, selectors, and templates.

## Tier 2 Builders

- **Beaver Builder**, **Avada (Fusion Builder)**, **Flatsome (UX Builder)**, **WPBakery Page Builder**, **Kirki Customizer**, **Thrive Architect**, and **Visual Composer**.

## Safe Editing Workflow

1. Check builder detection and active status before attempting writes.
2. Read the current page tree or shortcode structure first.
3. Apply minimal structural edits, preserving existing IDs and CSS classes where possible.
4. Confirm the saved output with a follow-up read call and check Change History if rollback is needed.
