#!/usr/bin/env bash
#
# layout-conditions — render-level coverage of the THEME featured-image path (FW-7).
#
# is_featured_image_slot_active() reads two render paths: the GP Premium Blog
# module's, and the theme's page-header pair (generate_featured_page_header on
# a page, generate_featured_page_header_inside_single on a post). The blueprint
# pins the Blog module ON (B8), so render-surface.sh only ever sees the first.
# This script turns the module OFF and reads the second. Off is the state a
# fresh GP Premium install is in: modules are on only when their option is
# 'activated' (generatepress_is_module_active(), gp-premium.php:47, read from
# source), so installs we have not catalogued can run this way.
#
# It deactivates generate_package_blog IN PLACE on the same site and restores
# the exact prior value on exit. A failed restore (SIGKILL) leaves the site
# with the module off, and the next run.sh stops at seed.php, which hard-errors
# on a requires_modules entry that is not 'activated'. The guarantee is "cannot
# pass while left in that state", not "cannot be left in it".
#
# GP Premium stores a deactivated module as the string 'deactivated' through
# update_option() (class-rest.php update_module(), GP Premium 2.5.6), and reads
# 'activated' === get_option() everywhere (generatepress_is_module_active()). So
# any other value, including a deleted option, is off. This script writes the
# string GP's own dashboard writes.
#
# Every row reads the conditioned marker blocks (lc-marker-control,
# lc-marker-slot-active), with render-surface.sh section 9's discipline: the
# unconditioned marker hard-aborts when missing, the baseline rows are the
# presence controls, and each thumbnail is proven from the response.
#
# Usage:
#   tools/fixtures/layout-conditions/render-theme-path.sh --site layout-conditions
#
# Preconditions: layout-conditions seeded at blueprint v11 (v10 has no
# lc-post-baseline). run.sh runs this last, after render-surface.sh.
#
set -euo pipefail

# Git Bash (MSYS2) rewrites POSIX-looking args into Windows paths before exec,
# mangling container paths. Disable for this script. Same reason as smoke.sh.
export MSYS_NO_PATHCONV=1
export MSYS2_ARG_CONV_EXCL='*'

SITE=''
ENV_ROOT="${WP_LITESPEED_ROOT:-${HOME}/wp-litespeed}"
PASS=0
FAIL=0

ok(){  echo -e "  \033[32mPASS\033[0m ${*}"; PASS=$((PASS+1)); }
bad(){ echo -e "  \033[31mFAIL\033[0m ${*}"; FAIL=$((FAIL+1)); }
err(){ echo -e "\033[31m[X]\033[0m ${*}" >&2; exit 1; }

while [ ${#} -gt 0 ]; do
    case "${1}" in
        -s|--site)  shift; SITE="${1:-}" ;;
        --env-root) shift; ENV_ROOT="${1:-}" ;;
        -h|--help)  echo "Usage: render-theme-path.sh --site <site> [--env-root <path>]"; exit 0 ;;
        *) err "Unknown option: ${1}" ;;
    esac
    shift
done

[ -n "${SITE}" ]     || err "--site is required"
[ -d "${ENV_ROOT}" ] || err "env root not found: ${ENV_ROOT} (pass --env-root or set WP_LITESPEED_ROOT)"

cd "${ENV_ROOT}"

DOMAINS=$(docker compose exec -T litespeed \
    bash -c "sed -n '/^  member ${SITE} {/,/^  }/p' /usr/local/lsws/conf/httpd_config.conf | grep vhDomain | awk '{print \$2}'" \
    2>/dev/null | tr -d '\r' || true)
[ -n "${DOMAINS}" ] || err "no vhost for site '${SITE}'"
# shellcheck disable=SC2206
DOMAIN_ARR=(${DOMAINS//,/ })
MAIN="${DOMAIN_ARR[0]}"

# opcache can serve pre-edit bytecode to a web request for about two minutes while
# wp-cli reads fresh source, so recycle the workers before asserting. See
# render-surface.sh for the full account.
echo ""
echo "recycling lsphp workers (defeats opcache.revalidate_freq=120)"
bash ./bin/recycle-lsphp.sh || err "could not recycle lsphp workers — renders may be from pre-edit bytecode"
sleep 2

# ALL http goes through the env's bin/fetch.sh. See render-surface.sh.
fetch(){
    bash ./bin/fetch.sh "${MAIN}/${1}/" || err "no usable response for /${1}/ — see the fetch: line above"
}

# The featured-image wrapper as a CLASS TOKEN (preceded by `"` or a space), never a
# bare substring: head CSS carries the same words. Unquoted at every use, so it is
# a glob pattern. It also matches page-header-image-single, the post wrapper.
IMG_CLASS='[" ]page-header-image'
IMG_CLASS_SINGLE='[" ]page-header-image-single'

MODULE=generate_package_blog

# One wp-cli call, last non-empty line of its output. wp.sh reads stdin and prints
# docker status lines beside the value, so stdin is closed and the tail is taken.
wp_last(){
    bash ./bin/wp.sh "${SITE}" "$@" </dev/null | tr -d '\r' | grep -v '^[[:space:]]*$' | tail -n 1
}

# The stored value read straight from the options table, so a deleted option and an
# empty string cannot be mistaken for one another. get_option() would fold both.
read_module(){
    wp_last eval 'global $wpdb; $v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", "'"${MODULE}"'" ) ); echo null === $v ? "ABSENT" : "VALUE:" . $v;'
}

PRIOR=$(read_module)
case "${PRIOR}" in
    'VALUE:activated') : ;;
    *) err "${MODULE} reads '${PRIOR}', not 'activated'. Either an earlier run of this script died before it restored the module, or the site was never seeded. Run: bash bin/wp.sh ${SITE} option update ${MODULE} activated, then reseed layout-conditions." ;;
esac

TOGGLED=0
restore(){
    local rc=$?
    set +e
    if [ "${TOGGLED}" -eq 1 ]; then
        bash ./bin/wp.sh "${SITE}" option update "${MODULE}" "${PRIOR#VALUE:}" </dev/null >/dev/null 2>&1
        if [ "$(read_module)" = "${PRIOR}" ]; then
            echo "restored ${MODULE} to its prior value"
        else
            echo -e "\033[31m[X]\033[0m ${MODULE} was NOT restored (reads '$(read_module)', was '${PRIOR}'). Run: bash bin/wp.sh ${SITE} option update ${MODULE} activated" >&2
            rc=1
        fi
    fi
    exit "${rc}"
}
trap restore EXIT

echo ""
echo "deactivating ${MODULE} in place (restored on exit)"
TOGGLED=1
bash ./bin/wp.sh "${SITE}" option update "${MODULE}" deactivated </dev/null >/dev/null 2>&1 || err "could not deactivate ${MODULE}"
[ "$(read_module)" = 'VALUE:deactivated' ] || err "${MODULE} did not take the value 'deactivated'"

# ---------------------------------------------------------------------------
# 0. Preconditions. The inverse of render-surface.sh section 0.
#
# The Blog module CHOOSES the path: active, it removes the theme pair at wp:50
# and draws its own image inside #content. Off, the theme pair draws. The theme's
# page wrapper fires on generate_after_header, before <div id="page">, so it
# lands OUTSIDE #content. Position is the discriminator because both wrappers
# carry page-header-image. If the baseline page's image is inside #content here,
# the module is still live (a stale option cache, a constant that forces it on),
# every row below would read the Blog path again, and this script would add
# nothing. Hard-abort rather than FAIL for the same reason as there.
# ---------------------------------------------------------------------------
echo ""
echo "0. preconditions (site: ${SITE}, domain: ${MAIN}, ${MODULE}: deactivated)"

PAGE=$(fetch 'lc-page-baseline')

case "${PAGE}" in
    *'lc-fixture-image'*) ok 'baseline carries a featured image' ;;
    *) err 'baseline has no featured image — reseed layout-conditions.' ;;
esac

case "${PAGE}" in
    *${IMG_CLASS}*) : ;;
    *) err 'baseline renders no page-header-image wrapper with the Blog module off — the position check below would read the whole body and pass for the wrong reason. Either the theme path is not drawing or the module is still live.' ;;
esac

case "${PAGE%%${IMG_CLASS}*}" in
    *'id="content"'*) err 'baseline featured image renders INSIDE #content with the Blog module off — that is the Blog-module path, so the module is still live. This script would read the same path as render-surface.sh and add nothing.' ;;
    *) ok 'baseline featured image renders OUTSIDE #content, on the theme page-header path (generate_featured_page_header)' ;;
esac

# ---------------------------------------------------------------------------
# 1. The rows. Fixture, slot marker, GP-side observation:
#
#   lc-page-baseline            present   image outside #content (section 0)
#   lc-post-baseline            present   page-header-image-single renders
#   lc-page-featured-kill       absent    no image
#   lc-page-hero                absent    no theme image
#   lc-page-metabox-featured    absent    no image (the wp:60 removal covers the theme pair)
#
# Each absence is only evidence if the page's content rendered and the page has a
# thumbnail GP would otherwise draw, so both are proven first and hard-abort.
# ---------------------------------------------------------------------------
echo ""
echo "1. theme path (FW-7) — slot marker vs the theme's own image"

POST=$(fetch 'lc-post-baseline')
KILL=$(fetch 'lc-page-featured-kill')
HERO=$(fetch 'lc-page-hero')
FEATURED=$(fetch 'lc-page-metabox-featured')

# Core's has-post-thumbnail post class follows post meta whether or not the image
# renders. Matched as a class token so a CSS selector in the head cannot satisfy it.
for pair in 'PAGE:lc-page-baseline' 'POST:lc-post-baseline' 'KILL:lc-page-featured-kill' 'HERO:lc-page-hero' 'FEATURED:lc-page-metabox-featured'; do
    var="${pair%%:*}"
    label="${pair#*:}"
    body="${!var}"

    case "${body}" in
        *[\"\ ]has-post-thumbnail[\"\ ]*) ok "${label} has a featured image in its post meta (has-post-thumbnail post class)" ;;
        *) err "${label} carries no featured image — reseed layout-conditions. A \"GP draws nothing here\" assertion on it would pass against a page that renders no image under any configuration." ;;
    esac

    case "${body}" in
        *'lc-marker-control'*) ok "${label}: unconditioned marker renders (the row's content reached the response)" ;;
        *) err "${label} does not render lc-marker-control, so every absence check on it would pass vacuously. Reseed layout-conditions." ;;
    esac
done

# The hero's liveness, as in render-surface.sh section 8: its own block content
# renders only when the element is applying, and without it nothing relocates the
# image, so the absence below would not be about the Hero.
case "${HERO}" in
    *'lc-page-hero-element'*) ok 'Page Hero element is live on lc-page-hero (its block content renders)' ;;
    *) err 'lc-el-page-hero is not applying to lc-page-hero — the absence below would pass vacuously. Check its _generate_hook (B9) and reseed layout-conditions.' ;;
esac

# --- Presence controls: nothing is switched off, GP draws the image. --------
case "${PAGE}" in
    *'lc-marker-slot-active'*) ok 'page baseline: featured_image_slot_active block RENDERS (the theme page-header callback is attached)' ;;
    *) bad 'page baseline: the featured_image_slot_active block is MISSING while the theme draws the image. The slot rule reads false on a page where generate_featured_page_header is attached — check the theme branch of is_featured_image_slot_active().' ;;
esac

case "${POST}" in
    *'lc-marker-slot-active'*) ok 'post baseline: featured_image_slot_active block RENDERS (the slot is active on a post)' ;;
    *) bad 'post baseline: the featured_image_slot_active block is MISSING while the theme draws the image on a post. The slot rule reads false on a post where the theme pair is attached. The pair is observable only together here, so this does not say which callback.' ;;
esac

case "${POST}" in
    *${IMG_CLASS_SINGLE}*) ok 'post baseline: page-header-image-single renders (GP draws the theme image on a post)' ;;
    *) bad 'post baseline: no page-header-image-single wrapper on a post with a thumbnail and the Blog module off — the theme is drawing nothing, so the marker above was read against nothing.' ;;
esac

# --- Absences: the slot is empty, and GP-side nothing draws. ----------------
case "${KILL}" in
    *'lc-marker-slot-active'*) bad 'kill-switch page: the featured_image_slot_active block renders while a Layout Element has removed the theme pair. The theme branch of the slot rule is answering wrong.' ;;
    *) ok 'kill-switch page: featured_image_slot_active block is HIDDEN' ;;
esac

case "${KILL}" in
    *${IMG_CLASS}*) bad 'kill-switch page renders a page-header-image wrapper with the Blog module off — the Layout Element did not remove the theme pair, so the slot answer above was read against a drawn image.' ;;
    *) ok 'kill-switch page: no page-header-image wrapper — a Layout Element removes the theme pair with the Blog module off' ;;
esac

case "${HERO}" in
    *'lc-marker-slot-active'*) bad 'hero page: the featured_image_slot_active block renders while the Page Hero has removed the theme pair. The slot rule reports a slot that is not there.' ;;
    *) ok 'hero page: featured_image_slot_active block is HIDDEN' ;;
esac

case "${HERO}" in
    *${IMG_CLASS}*) bad 'hero page renders a page-header-image wrapper with the Blog module off — the Page Hero did not remove the theme pair.' ;;
    *) ok 'hero page: no page-header-image wrapper — the Page Hero removes the theme pair with the Blog module off' ;;
esac

case "${FEATURED}" in
    *'lc-marker-slot-active'*) bad 'metabox page: the featured_image_slot_active block renders while the per-post toggle is ON. The wp:60 removal of the theme pair did not run, which is the V34 unreachable combination reached on the theme path.' ;;
    *) ok 'metabox page: featured_image_slot_active block is HIDDEN (post setting disabled => slot not active, on the theme path)' ;;
esac

case "${FEATURED}" in
    *${IMG_CLASS}*) bad 'metabox page renders a page-header-image wrapper with the toggle ON and the Blog module off — this plugin'"'"'s suppression covers the Blog path and misses the theme pair (B8, the other half).' ;;
    *) ok 'metabox page: no page-header-image wrapper — the suppression covers the theme pair' ;;
esac

# ---------------------------------------------------------------------------
echo ""
if [ "${FAIL}" -gt 0 ]; then
    echo -e "\033[31mError: ${PASS} passed, ${FAIL} FAILED.\033[0m" >&2
    exit 1
fi

echo -e "\033[32mSuccess: ${PASS} passed, 0 failed.\033[0m"
