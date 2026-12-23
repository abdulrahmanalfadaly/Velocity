# Velocity v2: handover for the next Claude

Written 16 Dec 2026 at the end of a long build. Read this first, then `PLAN.md`
(the build log, phase by phase) and `docs/backlog.md` (what's still unticked).
`CLAUDE.md` at the root holds the short rules and is loaded automatically.

## 1. What this is

Velocity is the user's own task manager. One app, two faces, chosen per account in
**Settings › FYP mode**:

| | FYP mode | Personal mode (the real app) |
|---|---|---|
| Who it's for | The Final Year Project report and its study (Nilai University) | The user, every day |
| Screens | My tasks, History, Weights & method | Home, Tasks, Planner, Notes, Habits, People, Review, Goals map, project pages |
| Explanations | All of them (score parts, "why is this #N", AHP) | None at all |
| Status | **Frozen.** Change it only when the user asks | Where all new work goes |

The one rule both faces share: **the report's formula is the only ranking.** Every task
gets a score from importance, urgency, deadline proximity and workload pressure (SAW over
fixed bounds, AHP default weights 42 / 23 / 23 / 12). Nothing else ever adds points or
reorders: status, energy, areas, projects and goals only filter or label. The engine is
`app/Domain/Prioritization` (ported from the FYP app, tests in `tests/Unit/Prioritization`).

Stack: Laravel 12 (PHP 8.2) + Inertia 2 + React 19 + TypeScript + Tailwind 4, MySQL from
XAMPP, all on the user's Windows PC. Tests use SQLite in memory.

## 2. Where everything lives

| Thing | Where |
|---|---|
| The code (git, branch `main`) | `C:\xampp\htdocs\Projects\Personal\Velocity` (since the PC reset, 23 Dec 2026), remote `github.com/abdulrahmanalfadaly/Velocity`. Keep `#` out of the path: Vite and Tailwind can't build in a folder whose path has a `#` |
| The user's real database | MySQL `velocity_v2`. **Never reset, re-seed or fill with test data.** Additive `php artisan migrate --force` is fine |
| The test copy for browser checks | MySQL `velocity_v2_check`, `.env.check` (port 8201, kept out of git via `.git/info/exclude`). Re-seed freely: `php artisan migrate:fresh --seed --seeder="Database\Seeders\DemoSeeder" --force --env=check` |
| Demo login for the test copy | The `EMAIL` / `PASSWORD` constants in `database/seeders/DemoSeeder.php`. Never repeat them in chat |
| Browser-pane launch configs | This repo's `.claude/launch.json`: `velocity-v2` (8200, real DB), `velocity-v2-check` (8201, test copy), `vite` (5173) |
| Approved mockups | `D:\PC-backup-2026-12-19\xampp-htdocs\1Projects\Personal\Velocity #\design\mockups` (open `index.html`) |
| The FYP report and plain-PHP FYP app | `C:\Users\abdul\OneDrive\Desktop\FYP\Final report.docx`; the plain-PHP app is `D:\PC-backup-2026-12-19\xampp-htdocs\1Projects\Personal\Velocity #` |
| The old Codex/GPT version (Next.js) | Deleted on 17 Dec 2026 (it is in the Recycle Bin). Scope reference only; don't copy its UI or code |
| The user guide (every option, with scenarios) | Claude Doc "Velocity: a beginner's guide": https://claude.ai/artifact/VSEQsQ855EKWgQN2YKUJbi (on the user's account) |
| One-click start | `scripts/Velocity.bat`, with a shortcut on the Desktop. `scripts/taskbar.ps1` gives its window Velocity's icon and makes a taskbar pin start it. Apache must stay off this folder: the root `.htaccess` denies it |

## 3. Where things stand (16 Dec 2026)

Everything planned is built, pushed and green: **337 tests**, `tsc`, `eslint`, `pint`
and `npm run build` all pass at commit `3e0607b`. The last stretch of work, newest first:

| Commit | What |
|---|---|
| `3e0607b` | Events belong to the user's own areas (the fixed Classes / Work / Personal list is gone) |
| `638febf` | Seven fixes found while writing the guide (locked blocks, Longest block, search focus, notes in areas, goal %, "2 hours", project chip) |
| `c0b2bc4`, `3b0e906` | Follow-ups: Home card, Done menu, counted nudges, auto follow-up day, People link, day reminder, quick-add words, check-in message, Review card |
| `7024c5e` | Habit panel: month calendar instead of the 16-week grid |
| `2dee4ac` | See-through and blur on every card (Settings › Appearance › Cards) |
| `866e9f8`, `7bee47f` | Notes: full-width canvas, list as a panel, no preview line |
| `a865856` … `03e08a4` | Timeline redesign (5 spans), Planner sizing, Planner header and side menu |

Nothing is half-done. The user's real DB is migrated to the latest schema (their one event
"Testing" sits in their Personal area).

## 4. Decisions the user made (don't reopen them)

- **Side menus hold only areas and projects.** Every view or function moves onto its page
  (tabs, chips, drop-downs) or into Settings. Nothing is ever just dropped (one exception the
  user asked for: the Planner's calendar filters). Done for Tasks and Planner; the other
  sections wait for the user's own changes.
- **No blocking between tasks** in personal mode ("Starts after" / "Blocks" removed).
- **Subtasks are one list**: light unranked items with "Make it a task"; the word "steps"
  appears on no screen.
- **Weights live only in Settings › Tasks**, not on the Tasks page.
- **Dark theme colours**: page #272727, side menu #222, cards #303030; task-card colour
  #2b2b2b with See-through and Blur sliders the user tunes themselves.
- **Timeline** looks like the Goals map (dotted ground, flowing dots, glowing Now line); 2 weeks,
  2 months, 3 months, 6 months, 1 year. Nothing may overlap.
- **Planner**: one scroll, hour height 60–76 px fitted to the working day, 13.5 px titles.
  "Plan books each day": Fill working hours (default) or Up to Hours a day.
- **Follow-ups matter a lot to the user.** Keep the whole loop working (wait → day comes →
  nudge → repeat or close).
- **Events use the user's areas**; other fixed lists (statuses, habit kinds, contact kinds,
  goal colours Rose/Teal/Olive) stay fixed on purpose.
- Goal colours are limited so colour-blind readers can tell them apart.
- Features that need hosting (email, reminders while the app is closed, use from anywhere)
  wait until the user hosts on AWS EC2. Keep config in `.env`; no Windows-only paths in app code.

## 5. How the user likes to work with Claude

- **Plan before building.** For each new feature, show a short plan: what it does, the
  screens, the data, the decisions, what's left out. Wait for "ok" / "cook" / "yes". They trust
  your UI and backend logic, so present decisions, don't ask them to design.
- **Plain words.** Short sentences, short lists and simple tables, a concrete example when
  explaining something. No jargon or acronyms unless explained. They often ask "explain again
  in simple words" when a reply is too technical.
- **No explanation text on personal screens.** No "why it's ranked here", no legends, no
  helper captions. Those belong to FYP mode only.
- **Commit and push without asking** once they've agreed to the change. Never ask "push?".
  After pushing, **never watch or poll GitHub's checks**; they get the email if something fails.
  Ask before anything beyond a normal push (force-push, branches, PRs).
- **Testing policy:** run the checks before every commit; write new automated tests only for
  tricky logic; do a browser check on the test copy for anything visual. Report honestly what
  was and wasn't checked in the browser.
- **They send screenshots** and short messages. Read the screenshot carefully; it usually
  shows exactly the thing they mean.
- They notice visual details (spacing, text weight, overlaps, two scrollbars) and will say so
  directly. Fix the thing they named; don't redesign around it.
- **Security and process limits:** don't print `.env` secrets; don't use the git credential
  helper; don't change Windows firewall or network settings; don't touch the real database's data.
- End commit messages with the `Co-Authored-By` line of the model in use.

## 6. How to run and check

```powershell
# Daily
npm run dev                       # live reload (Vite on 5173; creates public/hot)
php artisan serve --port=8200     # the user's app, real DB

# Before every commit (what the old check script did)
npx prettier --write <changed .tsx/.ts/.css>
vendor/bin/pint --dirty           # or --test on named files
npx tsc --noEmit
npx eslint .
php artisan test                  # ~60 s, SQLite in memory
npm run build
```

Browser checks: start the `velocity-v2-check` launch config (port 8201), log in with the
DemoSeeder constants, and look at the pages. Things that bit us:

- **Vite caches `app.css`.** A change to `resources/css/velocity.css` alone doesn't show;
  `touch` a `.tsx` file and `resources/css/app.css`. If Vite serves an empty module ("does
  not provide an export named …"), touch that file again or restart `npm run dev`.
- **No Vite running (no `public/hot`)** means pages use the last `npm run build`.
- **Class names clash with Tailwind** (`ring`, `filter`, `blur`, `hidden`, `block`…) and with
  each other (Home owns `tl-*`; the Timeline uses `vt-*`). Grep `velocity.css` before picking a
  prefix.
- The browser pane is often hidden: screenshots can lag a frame; confirm with the DOM.
  Dropdown options need a `mousedown`. The check server is slow (1–2 s a request).
- In the shell, a `cd` doesn't persist and long heredocs sometimes fail; write a Python
  script to the scratchpad for multi-file edits (exact-once string replacements), then run it.
- If a formatter touches files outside your change (it once reformatted the frozen FYP
  code), `git checkout --` those files before committing.

Conventions in the code: controllers return `back()->with('toast', …)->with('undo',
$this->undo('action', $id, $data))`; `toast.tsx` maps undo action names to routes; Pops
(`habit-parts.tsx`) ignore `.pop-anchor` buttons; shared types in `resources/js/types/velocity.ts`;
`FollowUps`, `PlanBuilder`, `QuickAddParser`, `ReviewService` hold the rules.

## 7. What's next

Nothing is in flight. When the user comes back, the open threads are:

1. **The other sections' side menus** (Notes, Habits, People, Review): apply the "only areas and
   projects" rule when the user gives their changes. They said this waits for them.
2. **Backlog items left unticked on purpose** in `docs/backlog.md`: other sorts, a suggested-work
   score, the clash message, API version checks, GitHub App sign-in, capacity view. "Your call"
   items need the user's decision.
3. **Hosting on AWS EC2** when the user is ready: then email, reminders while closed and
   use-from-anywhere become possible (`PasswordResetLinkController::available()` already
   turns the forgot-password link on once a real mailer is set).
4. Small things noticed but not done: milestones can't be renamed or re-dated on screen and
   aren't sorted by date; projects can't be reordered in the menu (only areas can); "Remove
   area" and deleting a habit/person ask nothing first (Undo is the only safety net); the goal
   date set as a real date doesn't show in the map's You panel (only the "in words" one).
5. Keep the user guide (Claude Doc above) in step with changes; it was written on 25 Nov and
   updated for events-by-area on 26 Nov.

The user's own words that set the tone: "always give me your plan and structure before
building, and i trust your ui and logic in backend", "just push, dont ask me", and "you keep
adding comments and things that explains things that i dont need".
