#!/usr/bin/env bash
#
# layout-conditions — run the whole suite against a site, in order, stopping at
# the first failing step. Adds no assertions of its own.
#
#   bash /mnt/d/Dev/Plugins/bws-generate-layout-conditions/tools/fixtures/layout-conditions/run.sh --site layout-conditions
#
# The upstream surface probe runs first so upstream drift is named before it
# shows up as local failures. The poisoned signal proof strips hooks, so it runs
# in its own process after the other eval-file suites. Each step also runs on its
# own; see README.md.
#
set -euo pipefail

SITE=''
ENV_ROOT="${WP_LITESPEED_ROOT:-${HOME}/wp-litespeed}"

err(){ echo -e "\033[31m[X]\033[0m ${*}" >&2; exit 1; }

while [ ${#} -gt 0 ]; do
    case "${1}" in
        -s|--site)  [ ${#} -ge 2 ] || err "--site needs a value"; shift; SITE="${1}" ;;
        --env-root) [ ${#} -ge 2 ] || err "--env-root needs a path"; shift; ENV_ROOT="${1}" ;;
        -h|--help)  echo "Usage: run.sh --site <site> [--env-root <path>]"; exit 0 ;;
        *) err "Unknown option: ${1}" ;;
    esac
    shift
done

[ -n "${SITE}" ]     || err "--site is required"
[ -d "${ENV_ROOT}" ] || err "env root not found: ${ENV_ROOT} (pass --env-root or set WP_LITESPEED_ROOT)"

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# eval-file runs inside the container, against the checkout the env mounts there.
# Run this script from that checkout so all seven steps test the same code.
TOOLS=/plugins/bws-generate-layout-conditions/tools

cd "${ENV_ROOT}"

step(){ echo -e "\n=== ${1} ==="; }
suite(){ step "${1}"; bash bin/wp.sh "${SITE}" eval-file "${TOOLS}/${1}"; }

# So a saved log records what the pass was measured against.
step versions
bash bin/wp.sh "${SITE}" core version
bash bin/wp.sh "${SITE}" theme list --status=active --fields=name,version
bash bin/wp.sh "${SITE}" plugin list --status=active --fields=name,version

suite probes/upstream-surface.php
# Through seed.sh, not eval-file: only it runs the env's manifest and `uses` checks.
step fixtures/layout-conditions/seed.php
bash bin/seed.sh "${SITE}" layout-conditions
suite fixtures/layout-conditions/verify.php
suite fixtures/layout-conditions/seam-fidelity.php
suite fixtures/layout-conditions/poisoned-signal.php

step fixtures/layout-conditions/render-surface.sh
bash "${HERE}/render-surface.sh" --site "${SITE}" --env-root "${ENV_ROOT}"

# Last, because it switches the Blog module off in place and restores it on exit.
step fixtures/layout-conditions/render-theme-path.sh
bash "${HERE}/render-theme-path.sh" --site "${SITE}" --env-root "${ENV_ROOT}"

echo -e "\n\033[32mSuccess: all seven steps passed on ${SITE}.\033[0m"
