# Rename the seven disable-toggle rules from "Active" to "Enabled", with an upgrade routine for saved conditions

Source: grilled on the `enabled-vocabulary` branch. All decisions below are confirmed and built there; the decisions and their outcomes live in `docs/architecture.md`, `CONTEXT.md`, and `CHANGELOG.md`. The upgrade routine is removed in the release after this one (FW-8).

## Problem Statement

The condition rules for the seven GeneratePress disable toggles (header, footer, primary navigation, secondary navigation, top bar, featured image, content title) are labeled "Active", for example "Header Active" and "Featured Image Active (post setting)". GeneratePress's own metabox and Layout Element UI label the same toggles "Disable header", "Disable featured image", and so on. So I translate twice: from the GP checkbox I saw, to the positive "Active" word, and back again when I name a saved condition. The result is that I keep naming conditions with "not disabled" wording, which is the double negative the naming decision (V9) was meant to prevent.

"Active" also collides with GeneratePress's own meaning. GP's native `featured-image-active` class and its "Active Elements" panel use "active" to mean "renders on this page". The plugin defines "Active" as "not disabled by configuration, not actual render". For the featured image the two meanings diverge on purpose, because the rule is true on a post with no thumbnail so that fallback-image templates keep working. A reader who sees "Featured Image Active" therefore expects "there is an image", and the rule does not say that.

The slugs are persisted in saved GB Pro conditions, so a rename has to carry that data with it. All known deployments are mine and the plugin is pre-1.0, so a one-time rename is affordable, but I do not want to open and resave every saved condition by hand on every site.

## Solution

The seven rules that mirror a "Disable X" toggle are renamed to **Enabled**: "Header Enabled", "Footer Enabled", "Primary Nav Enabled", "Secondary Nav Enabled", "Top Bar Enabled", "Featured Image Enabled (post setting)", and "Content Title Enabled". The word is the plain antonym of what the GP UI shows, it stays positive so the common case is still a plain `Is`, and it claims only configuration, which is all V7 allows these rules to claim.

The rule slugs are renamed to match (`header_enabled`, `featured_image_enabled`, and so on), so label, slug, and concept agree.

The slot rule ("Featured Image Slot Active (theme)") and the three sidebar rules ("Left Sidebar Active", "Right Sidebar Active", "No Sidebars Active") keep "Active", because they report live state (what GP resolved or wired up for this request), not a config toggle. The vocabulary then has a clean split: **Enabled** means a config toggle has not switched this off, and **Active** means it is live on this page now.

A one-time upgrade routine rewrites the old slugs inside saved GB Pro conditions on every site the first time it loads after the plugin update, so nothing needs resaving. The routine is deleted in the release after this one.

The featured-image case "the image will actually show" gets no new rule. It is composed from GB Pro's native "Has Featured Image" condition and "Featured Image Enabled", and the README shows the composition and a suggested name for the saved condition.

## User Stories

1. As a site builder, I want the header rule labeled "Header Enabled", so that it reads as the antonym of GP's "Disable header" checkbox I just looked at.
2. As a site builder, I want every one of the seven disable-toggle rules labeled with "Enabled", so that I never have to remember which toggle uses which word.
3. As a site builder, I want "Is Header Enabled" to be a plain positive condition, so that the common case "show this block when the header shows" is not a double negative.
4. As a site builder, I want to name a saved condition for the featured image without writing "not disabled", so that my condition names read naturally.
5. As a site builder, I want the slot and sidebar rules to keep "Active", so that "Enabled" always means a config toggle and "Active" always means live state.
6. As a site builder, I want "Featured Image Enabled (post setting)" and "Featured Image Slot Active (theme)" to use different stems, so that I can tell the author's checkbox from the theme's wiring at a glance in the dropdown.
7. As a site builder, I want the label to keep its "(post setting)" qualifier, so that I still know this rule reads the per-post checkbox and nothing else.
8. As a site builder, I want the plugin to keep reporting "enabled" on a post that has no thumbnail, so that blocks drawing a fallback image keep rendering.
9. As a site builder, I want a README example that composes GB Pro's "Has Featured Image" with "Featured Image Enabled", so that I can express "the image will show" without a new rule.
10. As a site builder, I want the README example to suggest a name such as "Featured image shows" for that composed condition, so that I have a ready answer to the naming problem.
11. As a site owner with existing saved conditions, I want them migrated automatically when the plugin updates, so that I do not have to find and resave each one in the editor.
12. As a site owner, I want the migration to touch only the condition type this plugin registers, so that conditions of other types are never changed.
13. As a site owner, I want the migration to rewrite only the rule slug inside each condition, so that condition titles, block references, operators, and groups stay exactly as I made them.
14. As a site owner, I want the migration to run only once per site, so that an update does not keep re-scanning my condition posts.
15. As a site owner, I want the migration to be safe to run twice, so that a half-finished run or a re-run cannot corrupt data.
16. As a site owner, I want the migration to wait while GB Pro is inactive and run when it becomes active, so that a site that adds GB Pro later is still migrated.
17. As a site owner, I want the migration to write through the same sanitizer GB Pro uses, so that the stored shape is exactly what the editor would have produced.
18. As a site owner, I want a debug-log line with the number of conditions rewritten, so that I can confirm the migration did something.
19. As a site owner, I want the CHANGELOG to say that every site must pass through this release before the routine is removed, so that I do not skip a release and silently leave old slugs behind.
20. As a site owner, I want a CHANGELOG "Changed, please check" note that names the renamed rules, so that I know what to look for after updating.
21. As a maintainer, I want the removal of the routine tracked in the future-work index, so that it is deleted in the following release and does not become a permanent shim.
22. As a maintainer, I want a `shortcut:` comment on the routine saying when to delete it, so that the debt is visible in the code.
23. As a maintainer, I want the glossary to define Enabled and Active as a pair, so that the next contributor does not reintroduce "Active" for a config toggle.
24. As a maintainer, I want V9, V11, and V27 reworded to match, so that the contract and the code agree.
25. As a maintainer, I want the body-class names (`gp-no-*`) left untouched, so that public CSS hooks keep working.
26. As a maintainer, I want the existing render-surface and verify checks updated to the new slugs, so that the fixture suites keep proving a condition hides a block end to end.
27. As a maintainer, I want a migration check that seeds a legacy-slug condition, runs the routine, and asserts the rewrite and the flag, so that the routine is known to work against real GB Pro storage and not only against a fake.
28. As a maintainer, I want that migration check to be seen failing when the routine is broken, so that a green result means something (the project's mutation-check rule).
29. As a maintainer, I want the work to land on a branch with a PR, so that the fixture suites and the migration run are green before it merges.

## Implementation Decisions

- **Scope of the rename.** Only the seven rules that come from the Detector's signal registry change. Their `label` and `rule` fields are the single source: the condition class derives its rule table and its dropdown labels from that registry, so the rename is made there and flows through. The internal state keys (the registry keys such as `featured_image`) do not change, and neither do the body-class names.
- **Labels.** "Header Enabled", "Footer Enabled", "Primary Nav Enabled", "Secondary Nav Enabled", "Top Bar Enabled", "Featured Image Enabled (post setting)", "Content Title Enabled". The "(post setting)" qualifier stays, as V11 allows a parenthetical naming the layer. The Theme Element Status and Theme Sidebar registry slugs and their display names do not change.
- **Rule slugs.** `header_active` becomes `header_enabled`, and likewise for footer, primary nav, secondary nav, top bar, featured image, and content title. The slot rule slug `featured_image_slot_active` and the three sidebar slugs are unchanged.
- **Unchanged behavior.** Evaluation polarity, the `is`/`is_not` operator contract, the "no value" contract, the page-level (not loop-aware) rule, and the rule count are all unchanged. This is a rename; no rule starts answering a different question.
- **Featured image semantics are unchanged.** The renamed rule still reports the per-post Disable Elements toggle and nothing else, still never consults the thumbnail, and is still true on a post with no thumbnail, under a Content Template or Page Hero, and on archives. No new rule is added for "the image will show"; B4's precedent of composing instead of adding convenience rules applies.
- **Upgrade routine, trigger.** A single function hooked late on `init`, after GB Pro has registered the condition post type and this plugin's condition types have registered, so GB Pro's sanitizer accepts the new slugs when the routine writes. It is gated by a one-time flag option, not by a version comparison.
- **Upgrade routine, behavior.** While GB Pro (its condition post type) is absent it does nothing and leaves the flag unset, so a site that adds GB Pro later is still migrated. When it runs, it visits every saved condition post, decodes the stored conditions, and for each entry whose type is the Theme Element Status type replaces the seven old slugs with the new ones. It writes back only the entries it changed, through the registered meta path so GB Pro's sanitizer runs. It sets the flag after one full pass and logs the count of conditions rewritten to the debug log. It is idempotent, so a second run is a no-op.
- **Mapping as a pure function.** The old-to-new slug mapping over a decoded conditions structure is a separate pure function, so it can be tested without WordPress. The database loop is a thin wrapper around it.
- **What is not touched.** Condition post titles, block attributes (blocks reference a condition by post ID, never by slug), the operator and value of each entry, group and logic structure, and entries of any other condition type.
- **Retirement.** The routine carries a `shortcut:` comment stating it is to be deleted in the release after this one, and a row in the future-work index tracks the deletion. Deleting it later means removing the function, its hook, and the flag option, with no version logic to unpick.
- **Slug stability wording.** V27's statement that rule slugs are frozen, and the tests named after it, are reworded to say the slugs were stable through the 0.2 series and changed once, here, with a migration. The rule that registry slugs (the condition type slugs) are persisted and costly to change is unchanged.
- **Documentation.** The glossary entry that defines "Active" as not-disabled-by-config is rewritten to define **Enabled** for the seven toggles and **Active** for live state, with the featured-image worked example updated and the slot entry's comparison reworded. The Naming rationale section is updated. V7, V9, V11, V21, V27, and V34 mentions of the old rule names and slugs are updated. The README documents the new labels and gains the composition example. The CHANGELOG gets an entry under Unreleased with the "Changed, please check" note and the pass-through-this-release sentence. There is no version bump until release.
- **Landing.** A branch with a PR, because the change touches persisted data. The PR body carries the migration dry-run result from the fixture site.

## Testing Decisions

- **What makes a good test here.** It asserts external behavior: which rule slugs and labels the condition classes register, what `evaluate()` returns for each, and what a rendered page does with a conditioned block. It does not assert how the routine loops or which helper it calls.
- **Seam 1, the condition classes' public behavior.** The existing ConditionTest is the seam for slugs, labels, rule count, polarity, the "unknown rule never matches" case, and the is-not inversion. Its slug and label assertions move to the new names, and the tests named for frozen slugs are renamed. The existing fixture suites are the real-WP end to end for this seam: the verify checks against the live registry, the render-surface section that seeds real GB Pro conditions on real blocks and asserts presence in the response, and the upstream-surface probe's rule count. Their seeded condition posts and slug references move to the new slugs. The slot and sidebar rows do not change.
- **Seam 2, the upgrade routine.** The pure mapping function is tested in PHPUnit with decoded condition structures: all seven slugs map, entries of another type are left alone, the slot and sidebar slugs are left alone, nested groups are handled, an already-migrated structure is unchanged (idempotence), and an unknown slug is left untouched. The database loop is checked on the real-WP fixture site through the verify script: it seeds a temporary condition post with the old slugs, clears the flag, runs the routine, asserts the stored rules were rewritten and the flag is set, asserts a second run changes nothing, then removes the seeded post. The standing fixtures use only new slugs, because the existing verify check that every fixture rule is a key of the live registry must stay strict.
- **Mutation check.** Before trusting the new migration check, break the routine (skip the write, or map to a wrong slug) and confirm the check fails by name, per the project's rule that a green suite must have been seen red.
- **Prior art.** ConditionTest and DetectorTest for the PHPUnit style against the fake environment. The verify script's section on seeded GB Pro condition posts for the real-storage check. The render-surface condition section for the end to end.
- **Order of runs.** `vendor/bin/phpunit` first, then the fixture run against the test environment, since the change touches the fixtures. The fixture environment's opcache and page cache can show stale code, so recycle PHP before trusting a green render result.

## Out of Scope

- A new "Featured Image Shown" or any composite rule. The composition is documented, not built.
- Renaming the body classes, including whether `no-` is the best prefix. Parked as a non-decision; class names are permanent public surface.
- Changing the slot rule, the sidebar rules, the condition type slugs, or the "Theme Element Status" and "Theme Sidebar" names.
- Any change to what a rule detects, or to the Detector's resolution logic.
- A legacy alias that keeps old slugs working. The routine replaces it, and sites must pass through this release.
- A version bump. That happens at release.
- Customizer-layer detection and any other accepted detection gap.

## Further Notes

- **Failure mode if a site skips this release.** An unknown rule makes `evaluate()` return no match without an error, so a saved condition left on an old slug hides its block under `Is` and shows it under `Is Not`. The CHANGELOG sentence and the future-work removal row exist to keep that from happening.
- **Window during an update.** Between the plugin updating and the first `init` that runs the routine, a request could evaluate an old slug. Because the routine runs on the first request after the update, the window is one request; on a site with page caching, a cached page rendered earlier is unaffected.
- **Open check for the implementer.** Confirm on the fixture site, against the real GB Pro registry, that the sanitizer accepts the new slugs when the routine writes at the chosen hook point. If the registry is not ready at that point, move the hook later rather than skipping the sanitizer.
- **Why "Enabled" and not "Shown".** "Shown" would claim a render result, which V7 forbids for these rules. "Allowed" is vaguer, and "Active" is the source of the confusion.
- **Glossary terms to add or change.** Enabled (the seven toggle rules), Active (live state: the slot and sidebar rules), and the revised worked example for the featured-image rule.
