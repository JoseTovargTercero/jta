# Project & Agent Guidelines

## Design & UI/UX Reviews (Apple HIG via `apple-design` skill)

When reviewing, critiquing, or improving UI/UX designs, follow the Apple HIG based design review process defined in [.agents/skills/apple-design/SKILL.md](file:///c:/xampp/htdocs/jta/.agents/skills/apple-design/SKILL.md):

1. **Consult SKILL.md**: Refer to [.agents/skills/apple-design/SKILL.md](file:///c:/xampp/htdocs/jta/.agents/skills/apple-design/SKILL.md) for Apple's eight design principles, the five audit lenses (accessibility, platform conventions, visual design and craft, interaction, writing), the report format, and the design improvement process.
2. **Selective Reference Loading**: Pick guideline files under `.agents/skills/apple-design/references/`:
   - Always load: `accessibility.md`, `layout.md`, `typography.md`, `color.md`, and the relevant platform overview (`designing-for-ios.md` or `designing-for-macos.md`), plus `references/cross-platform.md` when evaluating web, Flutter, React Native, Tauri, or Electron interfaces.
   - Load 3 to 6 contextual files for what is on screen from `.agents/skills/apple-design/references/hig/` (e.g., `buttons.md`, `modality.md`, `navigation.md`, `materials.md`, etc.). Never load the entire directory at once.
   - For ambiguous topics, consult `.agents/skills/apple-design/references/hig-lookup.md`.
3. **Citations & Precision**:
   - Cite every recommendation with `file.md › Heading` accompanied by a short quote or specific guideline metric.
   - Clearly distinguish between formal HIG guidelines and design-craft judgment.
4. **Vocabulary & Framework Adaptation**: Adapt terminology to the framework in use (HTML/CSS/JS, Web, Flutter, React Native, SwiftUI, etc.).
5. **Severity & Structure**: Tag findings as `Critical`, `High`, `Medium`, or `Low`. Use the standard structure:
   - Summary
   - Critical issues (blocking)
   - Improvements (recommended)
   - Craft notes (polish and point of view)
   - What works (strengths to preserve)
   - Platform notes
6. **Code Audits**: When auditing code directly, follow `.agents/skills/apple-design/references/code-audit.md` and cite `path:line`.

**Trigger Conditions**: Activate this process whenever asked to review a design, audit UI/UX, verify accessibility, improve layout/hierarchy, adapt responsive viewports, evaluate glassmorphism/Liquid Glass, review icons or components, or evaluate visual/interaction quality.

---

## Workspace Context

- Brand guidelines and project design tokens are documented in [DESIGN.md](file:///c:/xampp/htdocs/jta/DESIGN.md). Always respect local brand tokens (`--jta-*`) when proposing visual changes.
