# AGENTS.md

Single source of truth for every coding agent working in `Heretek-AI/heretek-control-core` (Claude Code, Gemini/Antigravity, Codex, Cursor, Copilot, and any other agent that reads `AGENTS.md`). `CLAUDE.md` and `GEMINI.md` are thin pointers to this file; do not duplicate knowledge there.

## Project Overview

Heretek Control Core is an unlocked, self-hosted WordPress Model Context Protocol (MCP) server plugin built for PHP 8.1+ and WordPress 6.9+. It exposes WordPress core, Elementor, Gutenberg, Tier 1 and Tier 2 page builders, WooCommerce, GSAP animations, and ecosystem plugin integrations over the WordPress Abilities API and MCP Adapter, backed by a React admin suite built with `@wordpress/scripts`.

- Main plugin bootstrap: `heretek-control-core.php`
- Legacy compatibility forwarder: `emcp-tools.php`
- Text domain: `emcp-tools`
- Internal class prefix: `EMCP_Tools_*` (retained for backwards compatibility with hooks, options, and REST routes)
- License: `GPL-2.0-or-later`

## Working Rules

- **Copy style:** Never use em dashes in any copy written for this repository (docs, skills, UI strings, commit messages, PR descriptions). Restructure with a colon, comma, or full stop.
- **Design standards:** Flat colors only, no gradients, no generic AI-generated layouts, no upstream EMCP/Freemius upsell copy. Use logical CSS properties (`margin-inline`, `padding-block`, `inset-inline`, `border-inline-start`) in `admin-src/**/*.css`.
- **Branch and git hygiene:** Always work on a topic branch; never push directly to `main`. Stage explicit repo-relative paths (`git add -- <files>`), never `git add -A` or `git add .`. Sign off commits (`git commit --signoff`). Never bypass git or Lefthook gates (`--no-verify`, `LEFTHOOK=0`).
- **Untracked local directories:** Never stage `.opencode/` or any local scratch artifacts. Never commit machine-local filesystem paths, `file:` URIs, or secrets.
- **Release discipline:** Build and test locally. Never tag, publish a GitHub release, or deploy until explicitly asked.
- **Fleet-managed `lefthook.yml`:** `lefthook.yml` is synced from `Heretek-AI/.github`. Do not edit `lefthook.yml` directly; place repository-specific hook overrides in `lefthook-local.yml`.

## Repository Layout

- `heretek-control-core.php`: Plugin header, constants, autoloader setup, and bootstrap handoff to `EMCP_Tools_Bootstrap`.
- `includes/admin/catalog/`: Modular tool catalog split by domain (`class-catalog-registry.php`, `catalog-elementor.php`, `catalog-wordpress.php`, `catalog-site-ops.php`, `catalog-integrations.php`).
- `includes/admin/rest/`: WordPress REST API controllers backing the React admin screens (`project-memory`, `skills`, `migrate`, `chat`, `templates`, `sandbox`, `brand-kits`, `prompts`, etc.).
- `includes/modules/`: Feature modules wired by `EMCP_Tools_Pro_Loader` (including `class-gsap-module.php`, `class-project-memory.php`, `class-backup-migrate.php`, `class-sandbox-exporter.php`, and integration modules).
- `includes/abilities/`: WordPress Abilities API registrations grouped by capability area (`class-gsap-abilities.php`, `class-skill-abilities.php`, etc.).
- `includes/integrations/`: Shared integration base classes (`EMCP_Tools_Builder_Integration_Base`, `EMCP_Tools_Plugin_Integration_Base`) and Tier 1 / Tier 2 page builder and ecosystem plugin adapters.
- `includes/gsap/`: GSAP 3.12.7 frontend enqueueing, presets, and animation storage (`assets/vendor/gsap/` ships `gsap.min.js`, `ScrollTrigger.min.js`, `Flip.min.js`, and `TextPlugin.min.js`).
- `includes/remote/`: Widget Data Layer (`EMCP_Tools_Widget_Query`, `EMCP_Tools_Shortcode_Registry`, remote JSON data fetchers).
- `admin-src/`: React admin application source (compiled into `assets/admin/` via `npm run build`).
- `assets/templates/templates-bundle.json`: Self-hosted template library (no external cloud dependency).
- `skills/`: Bundled runtime MCP skill packs (`skills/<slug>/SKILL.md`) discovered by `EMCP_Tools_Skill_Catalog::get_all()`.
- `.agents/skills/`: Repository developer skills (symlinked at `.claude/skills`).
- `tests/`: PHPUnit and standalone integration/bundle tests (`tests/bootstrap.php`, `tests/phpunit.xml`, `tests/test-skills-bundle.php`).

## Architecture & Coding Invariants

1. **Integration base classes:** New page builder integrations must extend `EMCP_Tools_Builder_Integration_Base`, and new plugin/ecosystem integrations must extend `EMCP_Tools_Plugin_Integration_Base`. Keep concrete adapters focused on plugin-specific detection, read/write operations, and metadata to stay well under SonarCloud duplication limits (`<= 3%`).
2. **Runtime lifecycle (`boot()`):** Any module registered in `EMCP_Tools_Pro_Loader::wire_runtime_hooks()` must expose a public `boot()` method that registers its WordPress hooks (such as `wp_abilities_api_init`).
3. **Slashing JSON payloads:** Always apply `wp_slash()` to JSON strings before passing them to `wp_update_post()` or `update_post_meta()` because WordPress calls `wp_unslash()` internally and will strip escaped characters.
4. **Change log API:** Always call `EMCP_Tools_Change_Log::record( array $entry )` with a single associative array payload, never positional arguments.
5. **Security and path containment:** Validate user-supplied paths and slugs strictly, enforce WordPress capability checks (`current_user_can`) and REST nonces/permissions on every endpoint, sanitize inputs, and escape outputs.
6. **Version gates:** Builder and plugin integration version gates should be tested floors (not brittle upper caps) unless an upstream major version breaks compatibility.
7. **Test stubs:** When adding a new PHP class exercised by unit tests, ensure `tests/bootstrap.php` stubs any required WordPress functions cleanly and never weaken or skip existing tests.

## Common Commands

```bash
# PHP syntax & unit tests
composer install
vendor/bin/phpunit -c tests/phpunit.xml
php tests/test-skills-bundle.php

# Admin UI build, lint & unit tests
npm ci
npm run build
npm test
npm run lint:js
npm run lint:style

# Verify Lefthook config (merges lefthook.yml + lefthook-local.yml)
lefthook dump
```

## Skills Reference

- **Developer skills** live in `.agents/skills/` (symlinked to `.claude/skills/`). Includes the Heretek-AI org-synced workflow skills plus `heretek-control-core-dev` for repo-specific development patterns.
- **Runtime MCP skills** live in `skills/<slug>/SKILL.md` and are served to connected AI clients via the `get-skill` ability and the Agent Skills admin screen.
