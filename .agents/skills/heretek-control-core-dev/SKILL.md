---
name: heretek-control-core-dev
description: Repository-specific development patterns for Heretek Control Core: adding page builder or plugin integrations, wiring the modular tool catalog, building the React admin suite, and enforcing PHP/JS/CSS invariants.
---

# Heretek Control Core Development Skill

Use this skill when adding integrations, abilities, REST endpoints, or React admin screens in `Heretek-AI/heretek-control-core`.

## 1. Adding a Page Builder or Plugin Integration

1. **Choose the shared base class**:
   - Page builders extend `EMCP_Tools_Builder_Integration_Base` (`includes/abilities/class-builder-integration-base.php`).
   - WordPress plugin and ecosystem integrations extend `EMCP_Tools_Plugin_Integration_Base` (`includes/abilities/class-plugin-integration-base.php`).
   - Keep concrete adapters focused on detection, version floor checks, and plugin-specific read/write operations so SonarCloud duplication stays at or below 3%.
2. **Expose `boot()`**:
   - Every module wired inside `EMCP_Tools_Pro_Loader::wire_runtime_hooks()` must expose a public `boot()` method that attaches its WordPress hooks (for example `wp_abilities_api_init`).
3. **Register the ability and catalog metadata**:
   - Load the integration class and register it inside `EMCP_Tools_Ability_Registrar` (`includes/abilities/class-ability-registrar.php`) so the tools are exposed to MCP.
   - Add tool metadata in the appropriate domain file under `includes/admin/catalog/` (`catalog-elementor.php`, `catalog-wordpress.php`, `catalog-site-ops.php`, or `catalog-integrations.php`) so the admin Tool Catalog displays it.
4. **Preserve WordPress data integrity**:
   - Apply `wp_slash()` to JSON payloads before calling `wp_update_post()` or `update_post_meta()`.
   - Record change history with `EMCP_Tools_Change_Log::record( array $entry )` using a single associative array argument.
   - Enforce `current_user_can()` checks on every write and privileged read.
5. **Add PHPUnit coverage**:
   - Add unit tests under `tests/` and stub any required WordPress globals or functions in `tests/bootstrap.php`.
   - Run `vendor/bin/phpunit -c tests/phpunit.xml`.

## 2. Modifying the React Admin Suite (`admin-src/`)

1. Follow flat-color design rules: no gradients, no upstream EMCP/Freemius upsell banners, and use logical CSS properties (`margin-inline`, `padding-block`, `inset-inline`, `border-inline-start`).
2. Keep JSDoc types specific (avoid `Function` or `*` so ESLint/TypeScript checks pass cleanly).
3. Rebuild and verify after every change:

```bash
npm run build
npm run lint:js
npm run lint:style
npm test
```

## 3. Adding or Updating Runtime MCP Skills (`skills/`)

1. Bundled runtime skill packs live in `skills/<slug>/SKILL.md` (with optional one-level nested folders like `skills/emcp-themes/astra/SKILL.md`).
2. Include `name:` and `description:` in YAML frontmatter so `EMCP_Tools_Skill_Catalog::get_all()` discovers and indexes them.
3. Verify discovery and ZIP packaging with:

```bash
php tests/test-skills-bundle.php
```
