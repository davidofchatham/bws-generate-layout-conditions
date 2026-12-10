# Releasing

Pushing a `vX.Y.Z` tag publishes to sites: `.github/workflows/release.yml` builds the ZIP, and the update checker offers it. Get the user's go-ahead before the push. The version rules are V16 and V18 in `docs/architecture.md`.

1. In `readme.txt`, rename `= Unreleased =` to `= X.Y.Z =`. Done when its entries satisfy the changelog rule in `CODING_STANDARDS.md`.
2. Set `Version` in the plugin header and `Stable tag` in `readme.txt` to `X.Y.Z`.
3. Read the WordPress version on the test site and set `Tested up to` in `readme.txt` to its major and minor.
4. Run the fixture suite (`tools/fixtures/layout-conditions/README.md`) against that site. Done when all steps pass on the tree you will tag and on the versions installed now.
5. Commit as `release: X.Y.Z`, push `main`, and wait for CI to pass on that commit.
6. Tag that commit `vX.Y.Z` and push the tag. Done when the release workflow passes and the GitHub release has the ZIP attached.
7. Clear every `ship:X.Y.Z` gate in `docs/future-work.md`.

Optional, because the suite does not cover them: add a condition to a block in the block editor, and dry-run on a clone with real content (`tools/inspect/README.md`).
