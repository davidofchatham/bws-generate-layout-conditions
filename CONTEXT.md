# GP Layout Conditions Plugin

Standalone WordPress plugin that makes GeneratePress disable states (header/footer/nav/etc.) usable by GeneratePress Block Elements — so a Block Element that replaces a theme section respects the same disable settings the native section would.

This file is the **ubiquitous language** — what each term means, what to call it, what to avoid. The permanent *contract* (invariants, bug ledger, signal map) lives in `docs/architecture.md`; *decisions and rationale* on the invariant that owns them, in its **Rejected** list (there is no `docs/adr/` to read); *bugs* as GitHub issues, and *non-bug work* with its ledger of what has landed in `docs/future-work.md`.

## Language

**Disable state**:
A boolean reflecting whether a given GeneratePress section (header, footer, primary nav, secondary nav, top bar, featured image, content title) is suppressed for the current request. Sourced from per-post metabox meta and/or Layout Element hook changes.
_Avoid_: "hidden", "off" (ambiguous about mechanism)

**Enabled and Active are a pair.** **Enabled** is the word for the seven rules that mirror a GP "Disable X" toggle (header, footer, primary nav, secondary nav, top bar, featured image, content title): "Header Enabled" means GP configuration has not disabled the header, *not* that it actually renders. It is the plain antonym of the checkbox the author saw, and it tracks the setting, which is what the Detector reliably knows. **Active** is reserved for live state, what GP resolved or wired up for this request: the featured-image slot rule and the three sidebar rules. The word to use for a config toggle is never "Active", and for live state it is never "Enabled".

**Featured Image Enabled (post setting)** is the worked example, and since V21 it is narrower than the name alone suggests: it reports **one thing**, the per-post Disable Elements toggle, on every page type. True on a post with no thumbnail. True under a Content Template or Page Hero that draws the image itself. True on every archive. The **fallback-image** pattern is why: an author's template drawing the image through a dynamic tag with a fallback renders something precisely when there is no thumbnail, so a render-based semantic (`has_post_thumbnail()`) would condition away the block doing the drawing. GP's native `featured-image-active` class differs — it requires a thumbnail — and the plugin's condition intentionally does not. (Contract: V7, V20. Rationale: V21, V8.)

**Featured image slot (the theme's)**:
The place GeneratePress itself draws the featured image. **Featured Image Slot Active (theme)** reports whether that slot is live on this request — a different question from the post-setting rule above, about a different subject: the theme's wiring rather than the author's checkbox. The two stems differ on purpose: "Enabled" is the checkbox, "Active" is the wiring. False under a Page Hero relocation, under a Layout Element kill switch, and on every non-singular request (the native singular slot does not exist there). **A Content Template is the exception, and it used to be listed here as if it were not:** that element type has no featured-image toggle at all (only `page-hero` reads the key), so it removes GP's *call site* rather than GP's callback and the rule keeps reporting active. Sites that relocate into a Content Template pair it with a Layout Element for exactly that reason, and it is the Layout Element the rule is reading. See V34 part 5c. Also false when the Customizer's global image toggle is off — but only where GP Premium's **Blog** module is active, which is both where that toggle lives and where the module's own gating makes hook state carry it. Without that module the theme's pair is registered at file scope, so the rule is coarser: true on any singular page nothing has explicitly switched off. See V34 part 5 for the two false-active directions that leaves. Used with `is_not` to avoid drawing a duplicate image from a block, or with `is` inverted to supply a fallback banner where nothing native is being drawn.

It reads hook state, which the disable signals no longer do, and that is not a relapse — the question *is* about hook state, so relocation removing the callback is the true answer rather than a poisoned one. It still says nothing about pixels: it never consults `has_post_thumbnail()`, which is why the name is "slot active" and not "rendered". **Nested inside the post-setting rule**: this plugin removes GP's five image callbacks when the per-post toggle is set, so the slot rule is false whenever that rule is false, and "post setting disabled, slot active" cannot occur — a claim the render harness now asserts on the one page where it could appear, rather than leaving its absence to be read as an oversight. No body class. Both featured-image rules have since been read on **real authored content** rather than fixtures (issue #6, T21) — including the one case fixtures could not supply, a page nothing relocates, where the slot rule answers true and GP's own image is in the response. (Contract: V7, V11, V34. Rationale: architecture.md, GitHub issues #4, #5 and #6.)

**Block Element**:
A GeneratePress Premium `gp_elements` entry that renders block content onto a theme hook (e.g. `generate_header`), replacing the native section. Distinct from a **Layout Element**.
_Avoid_: "header element" / "footer element" used loosely

**Layout Element**:
A GeneratePress Premium `gp_elements` entry that applies layout settings (including disables) via display-rule conditions. Sets disable state through hook changes at `wp` priority 100. GP evaluates its conditions at `wp` and records the ones that apply in `$generate_elements`, which is what the **Detector** reads. Distinct from a **Block Element**.

**Disabling display:none** (a.k.a. CSS-neutralize):
Pre-defining `generate_disable_elements()` to return `''`, suppressing the `display:none` GP Premium emits for the **per-post Disable Elements metabox** (`.site-header`/`.site-footer`/etc.). A Layout Element disables by hook-removal, not CSS, so it is not the target. Not a standalone fix — it only stops GP's over-broad blanket hide (which would catch the top bar inside a header Block Element, the legal section inside a footer Block Element, etc.); the conditions then do the precise hiding. Without it the CSS hides any Block Element inside a suppressed wrapper. (Scope detail: architecture.md "Neutralize scope".)
_Avoid_: "the fix" (fixes nothing alone), "the override".

**Load order is part of the definition, not an implementation detail.** Both this plugin's and GP Premium's definitions are `function_exists`-guarded, so ownership is a race, and GP requires its module at *file scope* — earlier than any hook. The neutralize must therefore be defined at file scope too, and this plugin must load before `gp-premium`. Defining it on a hook loses silently and completely: it shipped that way through 0.2.0 and never once ran (B5, V12).

**Detector**:
The plugin's single source of truth for current disable state. Both the body-class consumer and the condition consumer read from it. Config-replay (reading what was configured, not what the hooks say: the post metabox, and the disable meta on the Layout Elements GP applies to the request) for header, footer, content title and secondary nav; per-post metabox alone for the featured image (V21); hook-state only for primary nav and top bar. It also resolves one state that is *not* a disable signal and is stored positive — the theme's featured-image slot (V34) — which is why the condition layer inverts per rule rather than as a rule. The hook-state list has only ever shrunk and the replay list has only ever grown — treat both remaining hook reads as provisional (V32, V33). Lazy + memoized — full resolution runs at most once per request (V5). (Mechanism: V2, V21, V5.)

**Disable layer**:
One of three independent sources that can suppress a section. (1) **Customizer** — global defaults (granular only for sidebar config by page/archive/post; not relevant to the 7 disable states). (2) **Layout Element** — by location condition; the common case here. (3) **Post metabox** — per individual post; least common but must work. A layer can only *disable*, never re-enable — so combined disable state is a pure OR across layers (V1).

**Poisoned signal**:
A hook-state check that can't distinguish "GP disabled this section" from "an element took over this hook for its own reasons." Header/footer: a header/footer Block Element unconditionally `remove_action`s the native construct to claim the hook, so `! has_action(...)` reads "disabled" on every page that has the Block Element (V2). Content title: three of the six writers to `generate_show_title` are elements that **relocate** the title into themselves and suppress the native one to avoid a duplicate, so the filter's presence reads "disabled" on a page that visibly has a title (V21). Featured image: a Content Template or Page Hero that draws the image removes GP's own callback to avoid a duplicate, so the hook's absence reads "disabled" on a page that visibly shows one — and that read was additionally wrong on a stock install for an unrelated reason (V33). All four signals stopped reading their hook. **The fix is always to stop reading the hook, never to compensate for the writers — but what replaces it is a separate question.** Header, footer and content title replay configuration including their Layout Element key; the featured image reads only the per-post metabox, because its element key is itself a relocation mechanism (V21).

**Content title (= the page title)**:
The one title at the top of a page — the entry title on singular, the `<h1 class="page-title">` heading on an archive. What "Content Title Enabled" reports, on every page type. **Item titles** inside archive loop cards are a *different page-structure element* and are explicitly out of remit: they are item-level, one per card, and per V6 this plugin reports page-level state only (`evaluate()` discards `post_id`), so it could answer at most "are loop titles globally suppressed", never a per-item question. GP reuses one filter (`generate_show_title`) across both roles, which is why the two are easy to conflate and why the axis is page-structure **role**, not hook (V30, V31).
_Avoid_: "the title" unqualified — say **page title** or **item title**. Also avoid reading GP Premium's help text ("the content title of the current post/taxonomy") as a definition; that toggle does not reach the archive heading.

**Relocation ≠ disable (Meaning A)**:
An element that renders the title itself has *moved* the title, not removed it. "Content Title Enabled" asks only "has the author's configuration disabled the page title?" — the per-post metabox and the Layout Element setting, the two places an author can genuinely say "no title here." A Page Hero that takes over the title reports **enabled**, so blocks inside it still render. The discarded alternative ("does the native theme slot render the title?") is Meaning B; it is precise but fails **silently**, which is why it lost. (V21; the accepted gap it leaves is in architecture.md.)

**Condition** (`gp_theme_element`, `gp_theme_sidebar`):
The custom GenerateBlocks Pro condition types. "Theme Element Status" (`gp_theme_element`) gates a block on element disable state; "Theme Sidebar" (`gp_theme_sidebar`) on the resolved sidebar layout. Split into separate registry slugs because the slug is persisted in saved condition data (V27). Reserved future slug: `gp_theme_container`. Requires GB Pro. (Rules + counts: architecture.md V10/V11/V26.)

**Page-level (not loop-aware)**:
All disable states and the sidebar layout are properties of the current *page*, not of any post in a query loop. GB Pro hands `evaluate()` a loop-item `post_id` in `$context`, but both conditions **discard** it and report page-level state via the Detector (which reads `get_queried_object_id()`). A theme-layout condition inside a Query Loop answers about the page, not the item — correct, since loop items have no header/footer/sidebar of their own (V6).

**Sidebar layout**:
The resolved sidebar enum for the current page — `left-sidebar` | `right-sidebar` | `no-sidebar` | `both-sidebars`. Resolved by GP's own `generate_get_layout()`, which already folds all three disable layers in GP's precedence — so the Detector reads it with one guarded call (no replay, no poisoning; it's a value filter, not a hook-removal). GP emits native body classes for this, so the plugin adds **no** sidebar body class — sidebar gets the *condition only* (V8).

## Naming rationale

The two surfaces (body classes, conditions) use opposite polarity **on purpose**. The decision and class-name list are in V8, V9 and V27; the language reasons are here:

- **Conditions are named by the positive state** so the common use case — "show this element when the component is showing" — is a positive `Is`, never a double-negative. The seven disable-toggle rules read **Enabled** ("Header Enabled"), the plain antonym of GP's "Disable header" checkbox. **Active** ("Left Sidebar Active", "Featured Image Slot Active (theme)") is kept for live state, because "Active" is GP's own word for it: the native `featured-image-active` class and the editor's "Active Elements" panel both use it to mean "renders on this page." Using "Active" for a config toggle collided with that meaning and invited "not disabled" naming, so the toggles were renamed.
- **Body classes are negative** (`gp-no-{component}`) because they mark the *exception* (the disabled state) — the useful CSS hook, since GP emits nothing positive there.
- **They are not meant to match.** This is the standing answer to "why don't the condition labels and body classes line up?" — they answer different questions (positive render-intent vs negative CSS-exception).
- **Sidebar rules read as membership, not exclusive** ("Left Sidebar Active" is true on a both-sidebars page too) so "show when the left sidebar is present" works regardless of whether the right one is also present. "Both" is composed via AND; "No Sidebars" (plural) avoids the "No Sidebar Active" negation misread (V26).

*Rejected:* a sidebar or container body class (GP emits them natively); `disable-` rather than `no-` (a command, not a state); a `bws-` prefix in place of `gp-`; one vocabulary for both surfaces (a double-negative condition); reusing GP's `featured-image-active` (render-based, V7).

**GB constraint (language-adjacent):** the operator selector cannot be preselected for custom condition types — the user always picks the operator after the rule. Device-style `is`/`is_not` on a named-state rule keeps that pick trivial.

## Test surfaces — what each one can and cannot see

Four suites, and they are not interchangeable. Choosing the wrong one produces a **green test that asserts nothing**, which is how B5 shipped through two releases.

| Surface | Runs against | Blind to |
|---|---|---|
| PHPUnit (`tests/`) | The Detector against `BWS_GP_Fake_Environment` | Whether the fake's assumptions about GP/GB are true at all |
| `verify.php` / `seam-fidelity.php` | Real WP/GP under wp-cli | Anything that only differs on a *rendered request* (see below) |
| `poisoned-signal.php` | Real hook mutation, own process | — (narrow by design; order is load-bearing) |
| `render-surface.sh` | Real HTTP response bodies | Nothing about internals — it only sees output |
| `tools/probes/upstream-surface.php` | The upstream API shape itself | Behaviour; it pins signatures, not semantics |

**wp-cli is structurally blind to two whole classes of bug**, and both have bitten:

1. **No main query.** Under `wp eval` nothing is queried: `is_singular()` is false and `get_queried_object_id()` is `0`, so `show_data()` returns false for *both* arms of any comparison and a condition test passes vacuously. `--url` does not fix it — bootstrap with `wp( 'page_id=N' )`.
2. **Non-singular early returns collapse distinct implementations.** `generate_disable_elements()` returns `''` on any non-singular request, so with no `$post` GP's implementation and this plugin's neutralize are **indistinguishable from the CLI** — both return `''`. Every CLI check reported success for two releases while the neutralize had never run. Only a rendered response can tell two such functions apart.

The rule: if a claim is about *what the page emits*, or about *which of two competing definitions won*, it needs `render-surface.sh`. A wp-cli test of either will be green and meaningless.

**Add a third: whether a CONDITION actually hides a block.** Every rule here exists to gate a block, and until blueprint v8 no suite watched that happen — the unit suite stops at `evaluate()`'s return value, and wp-cli cannot see `render_block` run. `render-surface.sh` §9 seeds real GB Pro conditions on real blocks and asserts on their presence in the response body, which is the only place the chain from checkbox to hidden block is observable end to end.

**Before trusting any new suite, prove it can fail.** Every suite here has been mutation-checked — break the thing it guards, confirm it fails, and confirm it fails *by name*. Two of them passed against a broken plugin before that check was applied (`render-surface.sh` at 18/18 against stale opcache bytecode; the earlier fixture set against surfaces that rendered no markup at all). Green means nothing until it has been seen red.

**The env caches will lie to you**, and both fail green rather than loudly — LiteSpeed page cache and, worse, opcache (`revalidate_freq=120`, `enable_cli=Off`, so wp-cli reads fresh source while the render does not). See the layout-conditions README and the wp-litespeed env README.

## Pointers

- **Invariants, bug ledger, signal map, neutralize scope** → `docs/architecture.md`
- **Decisions + rationale** → the invariant that owns it, in `docs/architecture.md` (hybrid detection V1/V2, post-meta reads V3, dependency gating V13, naming V8/V9/V27). Content-title meaning and featured-image intent → V21, with its **Rejected** list. Older `ADR-NNNN` citations resolve through `docs/adr/README.md`.
- **Accepted detection gaps** (the Customizer layer, and — since V21 — Meaning B for the title having no signal at all) → architecture.md V20–V22, V24, V33 + "Accepted gap: Meaning B" + signal map. Secondary nav left this list at V32/T17, and the featured image's three entries left it at V21 — its relocation ambiguity, its narrow hook read, and its unmodeled metabox path are all closed. Note what closed each: the nav gap was recorded as "no clean hook signal", a statement about one *mechanism* that survived the arrival of another; the image gaps were all consequences of reading a hook at all, and went together the moment it stopped. Re-read what is left with that in mind — the Customizer layer is now the only gap shared by three signals, and it is one theme-mod read, not three
- **Deploy-together constraint** (v1 fix without v2 condition is a regression on GB Pro sites) → V14, V13
- **Bugs** → GitHub issues (conventions in `docs/agents/issue-tracker.md`). **Non-bug work, and landed work one line each** → `docs/future-work.md`
- **Fixture blueprint + the four suites in detail**, and the one command that runs them all against the `layout-conditions` site → `tools/fixtures/layout-conditions/README.md`
- **Upstream drift guard** (what breaks silently when GB/GP move) → `tools/probes/README.md`
- **"Why is this block hiding on this page?"** on a real site, as opposed to a fixture → `tools/inspect/state-map.php`. Prints the resolved state map, every rule as GB Pro evaluates it, and the body classes, for one bootstrapped request. Asserts nothing — it is a microscope, and the four surfaces above remain the things that can fail. One page per process (hook state is process-global; see its README)
