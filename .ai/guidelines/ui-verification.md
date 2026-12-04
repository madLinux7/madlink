# UI verification

- For routine UI checks, use chrome-devtools MCP access to the running local app. Inspect the affected page, interaction, and relevant viewport sizes.
  - Dashboard (runs with `pnpm dev`): http://localhost:5174/dashboard/
  - Public pages: http://localhost:8080/{slug}/
- For every UI/UX adjustment, compare the rendered result directly with adjacent controls before reporting completion. Check outer height, font size, padding, border radius, alignment, and spacing. Neighboring controls must use matching dimensions and typography unless a concrete functional or design reason justifies a difference; explain that reason.
- Inspect the whole affected surface, not only the changed control. Check desktop and mobile layouts and all affected states, including active, disabled, focus, and tab changes. Preserve toolbar positions and dimensions when controls become disabled.
- Use existing design tokens and shared sizing rules. Account for the complete outer box, including padding and borders; matching an inner button height does not establish matching control heights.
- Typecheck, lint, builds, and source inspection do not establish visual acceptance. If chrome-devtools access fails, report the exact blocker and mark visual verification as pending. Do not claim the UI is visually finished or consistent without rendered evidence. Use user-provided screenshots as evidence for the states and viewports they actually show.
- Run `tests/seed-container.sh` only when the user explicitly requests isolated UI verification or a full screenshot/regression sweep. A general request to check or verify a UI change does not authorize this script.
- If a check requires changing real accounts, permissions, themes, or other persistent data, explain why isolation is needed and ask before running the script.
- If chrome-devtools access is unavailable, report that limitation rather than automatically starting the isolated container workflow
