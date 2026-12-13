---
name: "Plugins & Ecosystem Integrations"
description: "Driving ACF, Meta Box, Forms, SEO, Translation, LMS, CRM, Events, SMTP, Membership, and Crocoblock integrations"
---

# Plugins & Ecosystem Integrations Guide

Control supported WordPress plugins through the standardized read/write dispatcher pattern (`<slug>-read` and `<slug>-write`) backed by `EMCP_Tools_Plugin_Integration_Base`.

## Supported Plugin Categories

- **Custom Fields & Data**: ACF, Meta Box, Pods, CPT UI, TablePress, Crocoblock JetEngine & JetSmartFilters.
- **Forms & Messaging**: Contact Form 7, WPForms, Gravity Forms, Flamingo, FluentSMTP, WP Mail SMTP, MailPoet.
- **SEO & Redirects**: Yoast SEO, Rank Math, Redirection.
- **Multilingual & Text**: Polylang, TranslatePress, Page Text batch updates.
- **LMS, CRM, Funnels & Events**: Tutor LMS, LifterLMS, FluentCRM, FunnelKit, The Events Calendar.
- **Membership**: Ultimate Member.

## Workflow Rules

1. Always run a read action first to inspect plugin detection, active version, and existing IDs before mutating data.
2. Prefer targeted updates over full overwrites so existing settings and metadata are preserved.
3. Verify changes with a follow-up read call. Before relying on Change History rollback, check whether the recorded entry is reversible (some operations, such as Polylang `link-translations`, are recorded as `not_reversible`) and preserve a separate recovery path when needed.
