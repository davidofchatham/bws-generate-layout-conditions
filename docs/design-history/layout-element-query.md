# FW-6: read Layout Elements from GeneratePress's own result

Source: ponytail repo audit, 2026-12-09, finding 5, then a grilling session the same day. All decisions below are confirmed.

## Problem

`layout_element_disables()` runs one `gp_elements` query for each of four signals (header, footer, content title, and secondary nav) on every uncached front-end request, then calls `show_data()` on the matches. GP Premium has already done that work: at `wp` it queries every published Element, runs `show_data()` on each, and records the ones that pass.

The replay also differs from GP. GP applies Polylang language handling and the `generate_elements_custom_args`, `generate_element_post_id`, `generate_layout_element_display`, and `generate_element_display` filters. The replay applies none of them, so on such sites it can report a part as disabled while GP renders it, or the reverse. This is read from source and not reproduced.

## Decision

The adapter reads GP's `global $generate_elements` and returns the IDs of entries with `type` `layout`. The Detector keeps its per-element disable-meta check. The plugin no longer queries or replays conditions.

Upstream facts, GP Premium 2.5.6:

- `generate_premium_do_elements()` (`elements/elements.php`) runs on `wp` and `current_screen`.
- `GeneratePress_Site_Layout::__construct()` (`elements/class-layout.php`) writes the global only when the display filters pass.
- GP reads the global itself, for the admin bar and asset enqueue.
- `class-layout.php` writes the same shape in 2.5.0 and 2.5.5. The admin bar list that reads it dates to 2.0.0 by the changelog.
- GP has read each element's meta by then, so the per-element check costs no queries.

**Rejected:** one memoized query of our own for all Layout Elements, filtered per key in PHP. It goes from four queries to one, but keeps a copy of GP's logic and the differences above.

## Build

- `BWS_GP_Environment`: `layout_element_ids()` takes no argument and returns the passed IDs, or an empty array when the global is unset. Delete `can_replay_conditions()` and `conditions_pass()`.
- `layout_element_disables()`: loop over those IDs and return true on the first with a non-empty `$disable_meta_key`. The condition meta reads go.
- Rewrite the comments that say "config-replay" where they now describe the Layout Element branch.

## Accepted behavior

- Where `wp` never fires (REST, custom AJAX, or cron), Layout Element disables read as "active". No fallback replay. The post metabox layer already contributes nothing there.
- Detection now matches GP on multilingual and filtered sites.

## Tests

- `DetectorTest`: the fake's `layout_elements` becomes a flat ID list. Remove the cases that test condition replay (`test_replay_normalizes_unset_condition_meta_v23`, `test_replay_skips_elements_whose_conditions_fail`, and `test_replay_unavailable_contributes_nothing`) and any V4 argument assertion. `test_secondary_nav_replay_uses_the_element_key_not_the_metabox_key_v32` must still fail on a key swap.
- `seam-fidelity.php`: replace sections 1 and 2 with one check on real GP. After `wp()`, a matching Layout Element is in the list and an excluded one is not. This is also the canary for a renamed global.
- Render harness: unchanged and green (`run.sh --site layout-conditions`).
- No Polylang or filter fixture.

Also touched by the removed methods:

- `poisoned-signal.php` calls `can_replay_conditions()`. It and `state-map.php` already call `wp()`.
- `verify.php` section 3 copies the adapter's old query. Delete it. Its direct `show_data()` fixture checks stay.
- `tools/probes/upstream-surface.php` section 5 and `tools/probes/README.md` check the `show_data()` signature, which the plugin no longer calls. Remove that check and keep the `generate_get_layout()` one.

## Docs

- `docs/architecture.md`: V2, V4, V23, and V28, and the signal map.
- `tools/fixtures/layout-conditions/README.md`: the `layout_element_ids()` and `conditions_pass()` rows.
- `docs/future-work.md`: retire FW-6.
- `readme.txt` changelog: Layout Element detection now follows GeneratePress's own result.

## Landing

Branch and PR. No version bump until release.
