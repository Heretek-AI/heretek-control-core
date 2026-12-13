# Heretek Control Core

Self-hosted, unlocked WordPress Model Context Protocol (MCP) server plugin for AI agents. Connect Claude, Cursor, Codex, Antigravity, ChatGPT, and any MCP-compatible client directly to your WordPress site with full local control over Elementor, Gutenberg, major page builders, WooCommerce, GSAP animations, and site operations.

## Requirements

- WordPress 6.9 or newer (tested up to 7.1)
- PHP 8.1 or newer
- Node.js 22+ (see `.nvmrc`; `@wordpress/scripts` requires `^22.22.2 || ^24.15.0 || >=26.0.0`, only needed when rebuilding the React admin UI from source)

## Key Capabilities

### Page Builders & Design Systems

- **Elementor & Elementor Pro**: Read and edit page trees, widgets, global styles, Theme Builder templates, and custom Sandbox widgets.
- **Gutenberg & Block Themes**: Full block tree inspection, pattern management, and FSE template editing.
- **Tier 1 Page Builders**: Bricks, Breakdance, Divi 5, and Oxygen 6.
- **Tier 2 Page Builders**: Beaver Builder, Avada (Fusion Builder), Flatsome (UX Builder), WPBakery Page Builder, Kirki Customizer, Thrive Architect, and Visual Composer.

### WordPress Core, Commerce & Ecosystem Integrations

- **Core Operations**: Posts, pages, custom post types, taxonomies, media, menus, options, users, security diagnostics, performance checks, and Change History with rollback.
- **WooCommerce**: Products, variations, categories, coupons, orders, and store configuration.
- **Custom Fields & Data**: ACF, Meta Box, Pods, CPT UI, TablePress, and Crocoblock (JetEngine & JetSmartFilters).
- **Forms, Mail & Marketing**: Contact Form 7, WPForms, Gravity Forms, Flamingo, FluentSMTP, WP Mail SMTP, FluentCRM, MailPoet, and FunnelKit.
- **SEO, Translation, LMS, Events & Membership**: Yoast SEO, Rank Math, Redirection, Polylang, TranslatePress, Page Text batch editing, Tutor LMS, LifterLMS, The Events Calendar, and Ultimate Member.

### GSAP Animation Engine & Widget Data Layer

- **GSAP 3.12.7 Runtime**: Self-hosted GSAP core plus `ScrollTrigger`, `Flip`, and `TextPlugin` (`assets/vendor/gsap/`) with dedicated MCP abilities and motion presets.
- **Widget Data Layer**: Safe `WP_Query` builder (`EMCP_Tools_Widget_Query`), `EMCP_Tools_Shortcode_Registry`, and cached remote JSON data bindings (`includes/remote/`).

### Unlocked React Admin Suite

All admin screens are self-hosted and unlocked with no external SaaS gate or license lockouts:

- **Dashboard & Modular Tool Catalog**: Filter, enable, and inspect tools organized across Elementor, WordPress, Site Operations, and Integrations.
- **Project Memory**: Persistent site guidelines, architectural notes, and brand rules shared across agent sessions.
- **Agent Skills & Custom Skills**: Browse bundled MCP `SKILL.md` playbooks in `skills/`, author custom skills, and export skill bundles.
- **Self-Hosted Libraries**: Local Brand Kits, Prompt Library, and bundled Templates (`assets/templates/templates-bundle.json`).
- **AI Chat**: Built-in admin chat workspace connected to your configured tools.
- **Backup & Migrate**: Export and restore plugin settings and site snapshots.
- **Sandbox & Export as Plugin**: Prototype custom widgets in the Sandbox and export them as a standalone installable WordPress plugin ZIP.

## Installation

1. Download the latest release ZIP from [GitHub Releases](https://github.com/Heretek-AI/heretek-control-core/releases) or clone this repository into `wp-content/plugins/heretek-control-core`.
2. If installing from a git checkout, run `composer install --no-dev` and `npm ci && npm run build`.
3. Activate **Heretek Control Core** in **WordPress Admin > Plugins**.
4. Open **Control Core** in WordPress Admin to configure authentication (Application Passwords or OAuth) and enable the tool groups you want exposed.

## Connecting an MCP Client

Heretek Control Core exposes a standard WordPress MCP endpoint via `wordpress/mcp-adapter`. Authenticate using a WordPress Application Password or OAuth token from the admin Connection screen.

Example Streamable HTTP MCP client configuration:

```json
{
  "mcpServers": {
    "wordpress": {
      "url": "https://your-site.example/wp-json/mcp/emcp-tools-server",
      "headers": {
        "Authorization": "Basic <base64(username:application_password)>"
      }
    }
  }
}
```

Check the **Connection** screen inside WordPress Admin for your exact site endpoint URL and ready-to-copy client snippets.

## Local Development

```bash
# Install PHP and JS dependencies
composer install
npm ci

# Build the React admin bundle
npm run build

# Run PHP and JS test suites
vendor/bin/phpunit -c tests/phpunit.xml
php tests/test-skills-bundle.php
npm test

# Run JS and CSS linters
npm run lint:js
npm run lint:style
```

See [AGENTS.md](AGENTS.md) for architecture conventions, coding invariants, and git/Lefthook workflow rules.

## Security

- Protected abilities and admin REST routes enforce WordPress capability checks (`current_user_can`) and REST authentication (public OAuth discovery metadata routes deliberately remain unauthenticated).
- JSON writers are expected to slash payloads with `wp_slash()` before database writes, SVG uploads are sanitized via `enshrined/svg-sanitize`, and supported destructive actions record snapshots in Change History.
- Report security vulnerabilities via GitHub Security Advisories on this repository.

## License

GPL-2.0-or-later. Originally derived from the open-source Elementor MCP plugin by Mian Shahzad Raza and maintained by [Heretek AI](https://github.com/Heretek-AI).
