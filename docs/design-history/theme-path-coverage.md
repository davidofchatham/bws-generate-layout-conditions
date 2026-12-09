# FW-7: render coverage for the theme featured-image path

Source: grilled from FW-1 / #8 on 2026-12-09. All decisions below are confirmed. Built in PR #20; the decisions and their outcomes live in `docs/architecture.md` (V34 part 5) and `tools/fixtures/layout-conditions/README.md`.

## Problem Statement

`featured_image_slot_active` reads two render paths (`includes/class-detector.php`, `is_featured_image_slot_active()`). The Blog-module path is covered at render level by `render-surface.sh` §9. The theme path, the branch at `class-detector.php:344-346` that reads `generate_featured_page_header` and `generate_featured_page_header_inside_single`, has had no render coverage since blueprint v6 pinned `generate_package_blog` ON for B8. It is exercised against the in-memory fake only.

The repo is public and the plugin self-updates from GitHub releases through PUC, so installs we have not catalogued can run with the Blog module off, which is GP's default. A live path that nothing reads is B8's shape.

#8 asked for something else, and the grilling found its premise does not hold:

- V34 part 5(b) is unreachable. #8 said both theme callbacks bail on an attachment singular. WP_Query sets `is_single` (or `is_page`, via a parent page) on every attachment request: `wp-includes/class-wp-query.php` lines 891-893, 2219-2223 and 3491-3494. A probe on `layout-conditions` printed `singular=1 single=1 page=0 attachment=1` for `lc-fixture-image`. Custom post types are `is_single()` too, so no singular request reaches neither callback. An attachment with no thumbnail reporting active is V7's general "attached, not rendered" contract, not a V34 residue.
- V34 part 5(a) is accepted and not pinned. It needs GP Premium's Page Header module, which the GPP 2.5.6 dashboard labels deprecated, on a Blog-module-off site. `generate_page_header()` is defined only when `generate_package_page_header` is active (`gp-premium.php:103`).

## Solution

A second render pass with the Blog module off, in a sibling script, run by `run.sh` on every run, plus one post fixture so both theme callbacks are read. Close #8 and retire FW-1; track this work as FW-7 with a new issue.

## Implementation Decisions

### Tracking

1. Close #8 with a comment carrying the 5(b) evidence above and the 5(a) acceptance.
2. Retire FW-1 to the `FW` ledger in `docs/future-work.md`. Outcome: 5(b) unreachable, 5(a) accepted unpinned, superseded by FW-7.
3. Open a new GitHub issue for the theme-path coverage, recording the decisions in this spec, and add FW-7 under Test coverage pointing at it. Blocked by: `—`.
4. Branch `feat/fw-7-theme-path-coverage`, PR to `main`.

### Script

5. New sibling script `tools/fixtures/layout-conditions/render-theme-path.sh`, not a `--blog-off` mode of `render-surface.sh`. Copy the boilerplate it needs (arg parsing, vhost resolution, lsphp recycle, `fetch` through `bin/fetch.sh`, `ok`/`bad`/`err`); no shared library.
6. It deactivates `generate_package_blog` in place on the same site and restores it with a `trap` on EXIT. Verify at build time whether GPP reads deactivation as a non-`'activated'` value or a deleted option, and restore the exact prior value.
7. Backstop for a failed restore (SIGKILL): `seed.php` hard-errors when a `requires_modules` entry is not `'activated'`, so the next `run.sh` stops at seed. The guarantee is "cannot pass while left in that state", not "cannot be left in it".
8. Its §0 is the inverse of `render-surface.sh` §0: hard-abort unless the baseline page's `page-header-image` wrapper renders OUTSIDE `#content` (the theme page-header path on `generate_after_header`). Same class-token matching (`IMG_CLASS`) and same hard-abort discipline for vacuous-pass risks.
9. `run.sh` runs it as the last step, after `render-surface.sh`, on every run. Update the step count in its success line.

### Rows

All read through the conditioned marker blocks (`lc-marker-control`, `lc-marker-slot-active`), with the §9 control discipline: the unconditioned marker hard-aborts when missing, the baseline rows are the presence controls, and thumbnails are proven from the response (`has-post-thumbnail`).

| Fixture | Slot marker | GP-side observation |
|---|---|---|
| `lc-page-baseline` | present | image renders, outside `#content` (`generate_featured_page_header`) |
| `lc-post-baseline` (new) | present | `page-header-image-single` renders (`generate_featured_page_header_inside_single`) |
| `lc-page-featured-kill` | absent | no image |
| `lc-page-hero` | absent | no theme image |
| `lc-page-metabox-featured` | absent | no image (the plugin's wp:60 removal covers the theme pair) |

Verify at build time, before writing the three absent rows, that a kill-switch Layout Element and the Page Hero element really remove the theme pair on a Blog-module-off site (GPP's Layout Element code, not the Blog module). If either does not, the row's expected answer changes and the reason goes in the row's comment and in V34.

### Fixture

10. Blueprint v11 adds one post, `lc-post-baseline`: featured image (the shared fixture attachment), the three marker blocks in post_content, nothing disabled. Bump `manifest.php` `version`, and the preconditions comment at the top of `render-surface.sh`.
11. `lc-post-baseline` gets the baseline rows in BOTH passes: in `render-surface.sh` §9 (Blog path, slot marker present, image inside `#content`) and in the new script.

### Docs

12. `docs/architecture.md`, V34 part 5 and the "CLOSED: the signal for GP's own featured-image slot" section: strike (b) as unreachable with the WP_Query evidence; record (a) as accepted and not pinned, and why; state the theme path is now covered at render level by `render-theme-path.sh`.
13. `docs/future-work.md`: the Trackers-section line that names 5(a)/(b) observability as #8; FW-1 retired; FW-7 added.
14. `tools/fixtures/layout-conditions/README.md`: the new script, blueprint v11, the toggle and its backstop.
15. No version bump and no `readme.txt` changelog entry: test and doc only.

## Testing Decisions

- The new script's assertions are the test. Mutation-check each absent row once by hand (e.g. skip the wp:60 removal; drop the kill-switch element) and confirm the row goes red; record nothing about counts in docs.
- Run the full `run.sh --site layout-conditions` after reseeding v11; both passes green, and `generate_package_blog` is `'activated'` again afterwards.
- `vendor/bin/phpunit` unchanged and green.

## Out of Scope

- V34 part 5(a), per above.
- V34 part 5c (#7), which occurs with the Blog module ON.
- Any change to the rule itself.
