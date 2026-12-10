# Releasing

Pushing a `vX.Y.Z` tag publishes to sites: `.github/workflows/release.yml` builds the ZIP, and the update checker offers it. Get the user's go-ahead before the push. The version rules are V16 and V18 in `docs/architecture.md`.

1. In `CHANGELOG.md`, rename `## [Unreleased]` to `## [X.Y.Z] - YYYY-MM-DD` and add a new empty `## [Unreleased]` above it. Done when its entries satisfy the changelog rule below.
2. Set `Version` in the plugin header and `Stable tag` in `readme.txt` to `X.Y.Z`, and replace each `@since Unreleased` with `X.Y.Z`. Done when `bash scripts/check-release.sh vX.Y.Z <notes-file>` passes.
3. Read the WordPress version on the test site and set `Tested up to` in `readme.txt` to its major and minor.
4. Run the fixture suite (`tools/fixtures/layout-conditions/README.md`) against that site. Done when all steps pass on the tree you will tag and on the versions installed now.
5. Commit as `release: X.Y.Z`, push `main`, and wait for CI to pass on that commit.
6. Tag that commit `vX.Y.Z` and push the tag. Done when the release workflow passes and the GitHub release has the ZIP attached, with that version's `CHANGELOG.md` section as its body. To rebuild a failed release without moving the tag, run the workflow by hand with the tag as input.
7. Clear every `ship:X.Y.Z` gate in `docs/future-work.md`.

Optional, because the suite does not cover them: add a condition to a block in the block editor, and dry-run on a clone with real content (`tools/inspect/README.md`).

## Changelog

`CHANGELOG.md` is the only changelog, in Keep a Changelog 1.1.0 form; `readme.txt` has no `== Changelog ==` section. A version heading is `## [X.Y.Z] - YYYY-MM-DD`. Section names are `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, and `Security`, plus an optional `Highlights`. Old entries stay as they are.

`[Unreleased]` is the difference from the last release, not a work log. A change a user would notice has an entry. A fix to unreleased work edits that work's entry or adds nothing, and work added then removed leaves nothing. Tests, fixtures, tooling, and developer docs add nothing.

## `@since`

New code says `@since Unreleased`. The release commit replaces it with the version, and the tag build refuses a tag that still has one.
