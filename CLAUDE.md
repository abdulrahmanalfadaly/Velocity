# Velocity v2: rules for Claude

Read `HANDOVER.md` first (what this is, where things stand, how the user works), then
`PLAN.md` for the build log and `docs/backlog.md` for what's still open.

## Hard rules

- The report's formula (`app/Domain/Prioritization`) is the **only** ranking. Nothing else
  adds points or reorders tasks; other signals only filter or label.
- **FYP mode is frozen** (`pages/fyp`, `components/fyp`, `fyp-shell.tsx`, `fyp.css`,
  `FypController`). New work is personal-mode only, with **no explanation text** on screens.
- Side menus hold only areas and projects; views and functions live on the page or in Settings.
- Never reset, re-seed or add test data to the user's MySQL database `velocity_v2`. Browser
  checks use `velocity_v2_check` via `.env.check` (launch config `velocity-v2-check`, port 8201).
  Demo login: the constants in `database/seeders/DemoSeeder.php`; never repeat them in chat.
- Don't print `.env` secrets. Don't use the git credential helper. Don't change Windows
  firewall or network settings.

## How to work

- Plan first, in plain words, and wait for the user's go-ahead before building a feature.
- Before each commit: prettier on changed files, `vendor/bin/pint --dirty`, `npx tsc --noEmit`,
  `npx eslint .`, `php artisan test`, `npm run build`.
- Once the user agrees to a change: commit **and push** to `main` without asking. Never poll
  or report GitHub's checks afterwards. Ask before force-pushes, branches or PRs.
- Write new automated tests only for tricky logic. Say plainly what was and wasn't checked
  in the browser.
- Short sentences, short lists, simple tables, concrete examples. No jargon.
- A CSS-only edit doesn't show under the Vite dev server until a `.tsx` file and
  `resources/css/app.css` are touched. Avoid class names that are Tailwind utilities.
- End commit messages with the `Co-Authored-By` line of the model in use.
