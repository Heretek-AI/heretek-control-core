---
name: "Sandbox, Self-Hosted Libraries & Plugin Export"
description: "Authoring custom Sandbox widgets, using self-hosted Brand Kits, Prompts, and Templates, and exporting Sandbox widgets as a standalone WordPress plugin"
---

# Sandbox, Self-Hosted Libraries & Plugin Export Guide

## Self-Hosted Libraries

- **Brand Kits**: Manage site color palettes, typography scales, and spacing tokens locally in WordPress without external cloud calls.
- **Prompt Library**: Store and reuse structured site-building and content-editing prompts.
- **Templates**: Browse and apply templates from the bundled self-hosted template library (`assets/templates/templates-bundle.json`).

## Sandbox & Export as Plugin

1. Prototype custom Elementor widgets inside the Sandbox environment and dry-run schema/generator checks using `validate_widget_spec`. Visual widget preview is a manual step in the Elementor editor (the sandbox REST preview endpoint only covers blocks).
2. Use **Export as Plugin** to package validated Sandbox widgets into a clean, standalone installable WordPress plugin ZIP that runs independently of Heretek Control Core.
