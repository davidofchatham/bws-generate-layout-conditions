# Coding standards

Read before writing code and again at review time by the standards reviewer, on top of `AGENTS.md` and `CONTEXT.md`. It is an index, not a second rulebook: a rule with an owner is listed here as the consequence a reviewer checks, with a pointer to the owner, and the rule's own text stays there. Written out in full are the code-comment rule, the rules that have no other home, and the judgment checks that no harness can run.

## Text style

Owned outside this repo by the maintainer and copied here verbatim, so edit no line of the list. Check each against the diff.

- Prose in a changed file is one paragraph per line, as are GitHub issue and PR bodies and comments. Table rows and list items keep one line each, and code blocks stay as written. Commit messages, code comments, and docblocks stay wrapped, in the file's existing style or else the language's usual one.
- All prose (docs, comments, commit messages), and every new or renamed identifier, uses American English.
- A list of three or more uses the Oxford comma, in "and" and "or" lists alike.
- New or changed user-facing prose (README, docs, admin help text, and CHANGELOG copy) does not use the em dash as sentence punctuation. "No choice" dropdown options framed like "— Select —" (WordPress style) are allowed. Code comments, commit bodies, and PR bodies are exempt.
- "&" appears only in Title Case or ALL CAPS text; sentence case writes "and".
- These rules apply to text being written or edited anyway; untouched lines are not rewritten for style unless asked.

`readme.txt` and the condition and rule labels shown in the editor are user-facing prose too.

## Rules owned elsewhere

Check each against the diff. The owner decides what the rule says.

| What the reviewer checks | Owner |
|---|---|
| The unit suite passes (`vendor/bin/phpunit`). A failing gate is a blocker. | `.github/workflows/tests.yml` |
| The diff upholds every invariant it touches, and a changed decision is recorded on the invariant that owns it. | `docs/architecture.md` |
| The Detector reads WordPress and GP only through the environment seam. | `docs/architecture.md` V28 |
| Condition slugs and `gp-no-*` class names are unchanged unless V27 records the change and its migration: sites store them. | `docs/architecture.md` V8 and V27 |
| Domain terms match the glossary. | `CONTEXT.md` |
| Every cited id carries its marker: `FW-n`, `#n`, or `<feature-slug>/NN`. A bare integer is a defect. | `docs/agents/issue-tracker.md` |
| A committed file never cites a private path. | `docs/agents/issue-tracker.md`; `tools/guards/check-private-citations.sh` |
| Tracked prose, commit messages, and PR text name no client and hold no local path or email. | `AGENTS.md` §Committed content; `tools/guards/check-tracked-pii.sh` |
| `Stable tag` and the plugin header `Version` move together. | `docs/architecture.md` V16 |
| A merged spec's decisions, changelog delta, and design history are in place. | `AGENTS.md` §Spec lifecycle |
| `[Unreleased]` in `CHANGELOG.md` is the difference from the last release, not a work log. | `docs/agents/release.md` §Changelog |
| New code says `@since Unreleased`, and only the release commit writes the number. | `docs/agents/release.md` §`@since` |

## Rules with no other home

### A rewritten or retired invariant has every citation fixed

When the diff rewrites or retires a `V` invariant, grep its ID across the tree and fix each citation that now says something false. `docs/design-history/` is frozen and stays as written.

### Docs state what a test pins, not how many assertions it runs

The scripts print their own counts, and a count in prose goes stale at the next assertion. A count that records one measured result, such as how many assertions a mutation failed, may stay.

## Code comments

**A comment states the CURRENT rule and its reason, once, as short as it stays true.** Keep every invariant, every "never X, because Y" guard, and anything a doc points at (a "see `fn()`'s PHPDoc" citation makes that docblock load-bearing). Cut what only explains how the code got here: what it replaced, what a draft did, which release fixed what. `git log -S` finds that. The test: would the sentence be true had the instance never happened? Cite `FW-n` or `#n` only where it points to live work or a decision, never as provenance. An id may close a `@since` line, or label a test that guards against a regression, as a lookup key after one clause of what changed; the story behind it stays in the commit and the CHANGELOG. One reason gets stated once; other sites point to it.

**A comment that states a rule another site owns may MOVE to the owner** (an invariant migrates to PHPDoc on the enforcing class, or to a named `docs/architecture.md` anchor), leaving a pointer. Relocation, never duplication. Trim only a comment the diff already touches; whole-file passes only when asked.

## Judgment checks no harness runs

### A change to a shared helper is checked at every function that uses it

Follow a changed helper, constant, or config key into each function that reads it, not only the call site the issue names. A caller the change reaches by a path the issue never mentions is where the regression shows up. Grep `tools/` too: the fixtures and probes call the environment seam directly, and CI does not run them.

### A change to how a disable setting is read is checked on every route it arrives by

Name each route the input takes to the changed code and check them all: the post metabox, the Layout Element, and hook state, each on singular and off it. The usual miss is the off-singular case.

### A claim about runtime behavior rests on a measurement or an assertion

Each sentence the diff adds about what the code does at runtime (in the CHANGELOG, a doc, a PHPDoc, or a test) traces to a run in the change's own record or to a harness assertion. A consequence that only follows from reading the code is flagged: say it was not measured, measure it, or drop it. A known false proof here: under `wp eval-file` with no main query, both arms of a `show_data()` comparison return false (`CONTEXT.md`).

### A `require` or `include` of a path the release ZIP omits is `file_exists`-guarded

The build copies an allowlist (`.github/workflows/release.yml`), so a path outside it is present in the dev checkout and absent from the released ZIP: an unguarded `require` of it works locally and fatals on every install. The guard carries a comment saying the build omits the path. To sweep: `grep -rnE "'[^']*(tools|tests|vendor|docs)/" --include=*.php includes bws-generate-layout-conditions.php`. Each hit that reaches a `require` or `include`, directly or through a variable, needs its guard; a hit in a comment does not. A double-quoted path needs its own pattern.

### A hand-vendored library lives in `libs/`

A library dropped in by hand, such as Plugin Update Checker, goes in `libs/<lib>/`, never the root `vendor/`, which means Composer-managed. It is runtime-required, so it is never excluded from the build.

## Do not flag

A reviewer has flagged each of these wrongly. A new entry needs the same history, one line, and its owner.

- "config-replay" in a comment about the Layout Element layer: the term means reading what was configured. Owner: `CONTEXT.md`, Detector.
