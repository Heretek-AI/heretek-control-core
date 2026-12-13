---
name: "GSAP Animation Engine"
description: "Inspecting GSAP 3.12.7 runtime setup and creating or managing GSAP animations and ScrollTrigger configurations"
---

# GSAP Animation Engine Guide

Heretek Control Core ships a self-hosted GSAP 3.12.7 runtime (`gsap.min.js`, `ScrollTrigger.min.js`, `Flip.min.js`, and `TextPlugin.min.js`) with MCP abilities for safe animation authoring.

## Capabilities

- Inspect GSAP runtime setup, available plugin scripts, and saved animations on a post via `gsap-read` (`get-setup`, `list-plugins`, `list-animations`).
- Attach `gsap.from`-based entrance and `ScrollTrigger` animations to page selectors or builder elements without injecting raw inline `<script>` tags.
- Respect `prefers-reduced-motion` and avoid layout thrashing by animating transform and opacity properties.

## Best Practices

1. Inspect existing animations on a post or page before adding new triggers to avoid selector collisions.
2. Use `ScrollTrigger` with explicit `start` and `end` bounds rather than unguarded scroll listeners.
3. Remove unused animations cleanly through the GSAP ability tools instead of editing raw post meta manually.
