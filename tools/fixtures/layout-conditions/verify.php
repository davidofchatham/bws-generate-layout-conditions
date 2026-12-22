<?php
/**
 * layout-conditions blueprint — post-seed smoke test.
 *
 * Asserts the fixtures LANDED and DISCRIMINATE. Not a replacement for the
 * env test-suite: it checks that the ground truth those tests stand on is
 * real, so a suite failure means "the Detector regressed" rather than "the
 * fixture silently seeded nothing".
 *
 * Run:
 *   bin/wp.sh <site> eval-file /plugins/bws-generate-layout-conditions/tools/fixtures/layout-conditions/verify.php
 *
 * NOTE ON QUERY STATE — the thing that makes this file necessary.
 * GeneratePress_Conditions::show_data() evaluates against the CURRENT REQUEST.
 * Under `wp eval-file` no main query has run: is_singular() is false and
 * get_queried_object_id() is 0, so every location rule misses and show_data()
 * returns false for BOTH arms of the V4 check — a vacuous pass that looks
 * green. `--url` does not fix this; it sets site context without running the
 * query. The fix is to bootstrap the query explicitly with wp( 'page_id=N' ),
 * which is what with_page() below does.
 *
 * THIS FILE TAKES NO --url, DELIBERATELY. It resolves its own fixture IDs and
 * bootstraps a different query per assertion (V4 wants lc-page-excluded; the
 * sidebar and archive checks will want other targets), restoring $wp_query
 * afterwards. One external --url cannot serve many targets, so none is passed.
 *
 * WHAT THIS FILE CANNOT COVER: rendered output. Whether GP actually emits
 * `#mobile-header`, or whether CSS-neutralize re-exposes it (V24/V25), is not
 * observable from wp-cli at any query state — those need a real HTTP request
 * (render-surface.sh, through the env's bin/fetch.sh).
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run via wp-cli eval-file.\n";
	exit( 1 );
}

$manifest = require __DIR__ . '/manifest.php';

$pass = 0;
$fail = 0;

$ok  = function ( $msg ) use ( &$pass ) {
	$pass++;
	WP_CLI::log( '  PASS  ' . $msg );
};
$bad = function ( $msg ) use ( &$fail ) {
	$fail++;
	WP_CLI::log( '  FAIL  ' . $msg );
};

$by_name = function ( $post_type, $name ) {
	$ids = get_posts( array(
		'post_type'      => $post_type,
		'name'           => $name,
		'post_status'    => 'any',
		'posts_per_page' => 1,
		'fields'         => 'ids',
	) );

	return $ids ? (int) $ids[0] : 0;
};

/**
 * Run $fn with the main query bootstrapped to $page_id, then restore.
 *
 * Without this, every conditional below silently evaluates against an empty
 * query — see the file header.
 */
$with_page = function ( $page_id, callable $fn ) {
	global $wp_query, $wp_the_query;
	$saved_query = $wp_query;
	$saved_the   = $wp_the_query;

	wp( 'page_id=' . (int) $page_id );
	$result = $fn();

	$wp_query     = $saved_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$wp_the_query = $saved_the;   // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	wp_reset_postdata();

	return $result;
};

WP_CLI::log( '' );
WP_CLI::log( 'layout-conditions verify' );
WP_CLI::log( '' );

// ---------------------------------------------------------------------------
// 1. Every fixture exists.
// ---------------------------------------------------------------------------
WP_CLI::log( '1. Fixtures present' );

$page_ids    = array();
$element_ids = array();

foreach ( $manifest['pages'] as $slug => $page ) {
	$id = $by_name( 'page', $page['post_name'] );
	$page_ids[ $slug ] = $id;
	$id ? $ok( "page {$slug} (#{$id})" ) : $bad( "page {$slug} MISSING" );
}

$post_ids = array();

foreach ( $manifest['posts'] as $slug => $post ) {
	$id = $by_name( 'post', $post['post_name'] );
	$post_ids[ $slug ] = $id;
	$id ? $ok( "post {$slug} (#{$id})" ) : $bad( "post {$slug} MISSING" );
}

// GB Pro conditions (v8). Publish status is not cosmetic here either, and it
// fails in the DANGEROUS direction: check_block_conditions() returns the block
// content UNTOUCHED for any status other than publish
// (GB Pro 2.5.0 and 2.8.0), so a draft condition is not a failed condition —
// it is no condition, and every conditioned marker renders unconditionally.
$condition_ids = array();

foreach ( $manifest['conditions'] as $slug => $condition ) {
	$id = $by_name( 'gblocks_condition', $condition['post_name'] );
	$condition_ids[ $slug ] = $id;

	if ( ! $id ) {
		$bad( "condition {$slug} MISSING" );
		continue;
	}

	if ( 'publish' !== get_post_status( $id ) ) {
		$bad( "condition {$slug} (#{$id}) is not published — GB Pro treats a non-published condition as NO condition and renders the block unconditionally" );
		continue;
	}

	$ok( "condition {$slug} (#{$id})" );
}

foreach ( $manifest['elements'] as $slug => $element ) {
	$id = $by_name( 'gp_elements', $element['post_name'] );
	$element_ids[ $slug ] = $id;

	if ( ! $id ) {
		$bad( "element {$slug} MISSING" );
		continue;
	}

	// publish is not cosmetic: GP's element loader queries publish-only
	// (GP Premium 2.5.6, `generate_premium_do_elements()`), so a draft fixture
	// is invisible to the whole system.
	if ( 'publish' !== get_post_status( $id ) ) {
		$bad( "element {$slug} (#{$id}) is not published — GP will never load it" );
		continue;
	}

	$ok( "element {$slug} (#{$id})" );
}

// ---------------------------------------------------------------------------
// 2. Meta shapes — the layer most likely to drift silently.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '2. Meta shapes' );

// Layout disables are the literal string 'true'. A bool or 1 here would still
// be truthy at runtime but would not match what the admin metabox writes.
$layout_id = $element_ids['lc-el-layout-header-footer'];
if ( $layout_id ) {
	$v = get_post_meta( $layout_id, '_generate_disable_site_header', true );
	'true' === $v
		? $ok( "layout disable meta is string 'true'" )
		: $bad( sprintf( "layout disable meta is %s (%s) — expected string 'true'", var_export( $v, true ), gettype( $v ) ) );
}

// Unset means ROW ABSENT, never ''. GP's metabox deletes rather than storing
// a falsy value, so an empty-string row is a state the UI cannot produce.
if ( $layout_id ) {
	$absent = get_post_meta( $layout_id, '_generate_disable_top_bar', true );
	'' === $absent && ! metadata_exists( 'post', $layout_id, '_generate_disable_top_bar' )
		? $ok( 'unset disable meta has NO row (matches GP delete-on-unset)' )
		: $bad( 'unset disable meta wrote a row — fixture diverges from admin UI' );
}

// Conditions must be arrays of array( rule, object ), object a STRING.
$exc_id = $element_ids['lc-el-layout-excluded'];
if ( $exc_id ) {
	$disp = get_post_meta( $exc_id, '_generate_element_display_conditions', true );

	if ( is_array( $disp ) && isset( $disp[0]['rule'], $disp[0]['object'] ) ) {
		$ok( 'display conditions shaped array( rule, object )' );
		is_string( $disp[0]['object'] )
			? $ok( 'condition object is a string (matches sanitize_key output)' )
			: $bad( 'condition object is ' . gettype( $disp[0]['object'] ) . ' — admin UI writes a string' );
	} else {
		$bad( 'display conditions malformed: ' . wp_json_encode( $disp ) );
	}

	$users = get_post_meta( $exc_id, '_generate_element_user_conditions', true );
	is_array( $users ) && isset( $users[0] ) && is_string( $users[0] )
		? $ok( 'user conditions are a flat string list' )
		: $bad( 'user conditions malformed: ' . wp_json_encode( $users ) );
}

// Block elements whose type GP's switch does not name need _generate_hook.
// `page-hero` and `hook` are both in that set (GP Premium 2.5.6, the hook
// `switch` in `GeneratePress_Block_Element::__construct()`), so with
// the key absent the loader returns at `if ( ! $hook )` — before registering
// either the render callback or the wp:100 remove_elements that performs the
// relocation. lc-el-page-hero was in exactly that state from v1 to v6 and was
// invisible: it existed, was published, and carried both toggle keys. Third of
// the B6/B7 family. The archive marker element (v8) is checked by the same rule
// because it fails the same silent way, and its failure would take the whole
// archive row of the combination table down with it.
foreach ( array( 'lc-el-page-hero', 'lc-el-block-archive-markers' ) as $block_slug ) {
	$block_id = isset( $element_ids[ $block_slug ] ) ? $element_ids[ $block_slug ] : 0;

	if ( ! $block_id ) {
		continue;
	}

	$block_hook = get_post_meta( $block_id, '_generate_hook', true );
	'' !== $block_hook
		? $ok( "{$block_slug} carries _generate_hook ({$block_hook}) — GP will load it" )
		: $bad( "{$block_slug} has NO _generate_hook — GP returns before registering it, so the element renders nothing and removes nothing. It is inert, silently. Reseed layout-conditions." );
}

// ---------------------------------------------------------------------------
// 4. V4 — exclude conditions actually discriminate.
//
// seam-fidelity.php asserts GP does not list this element on the page it
// excludes. That means nothing unless display alone matches there: if both arms
// agree, the fixture proves nothing.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '4. V4 — exclude discriminates' );

if ( ! class_exists( 'GeneratePress_Conditions' ) ) {
	$bad( 'GeneratePress_Conditions ABSENT — GP Premium Elements module inactive; config-replay cannot be verified' );
} elseif ( $exc_id && $page_ids['lc-page-excluded'] ) {
	$display = get_post_meta( $exc_id, '_generate_element_display_conditions', true ) ?: array();
	$exclude = get_post_meta( $exc_id, '_generate_element_exclude_conditions', true ) ?: array();
	$users   = get_post_meta( $exc_id, '_generate_element_user_conditions', true ) ?: array();

	$result = $with_page( $page_ids['lc-page-excluded'], function () use ( $display, $exclude, $users ) {
		return array(
			'display_only' => (bool) GeneratePress_Conditions::show_data( $display, array(), array() ),
			'all_three'    => (bool) GeneratePress_Conditions::show_data( $display, $exclude, $users ),
		);
	} );

	if ( true === $result['display_only'] && false === $result['all_three'] ) {
		$ok( 'exclude flips the verdict (display-only=true, all-three=false)' );
	} else {
		$bad( sprintf(
			'exclude does NOT discriminate (display-only=%s, all-three=%s) — V4 test would pass vacuously. Did the main query bootstrap?',
			var_export( $result['display_only'], true ),
			var_export( $result['all_three'], true )
		) );
	}
}

// ---------------------------------------------------------------------------
// 5. Own archive — V22 needs a POPULATED archive.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '5. Own archive (category:lc-archive)' );

$archive_term = get_term_by( 'slug', 'lc-archive', 'category' );
if ( ! $archive_term ) {
	$bad( 'category:lc-archive missing — reseed layout-conditions' );
} elseif ( 0 === (int) $archive_term->count ) {
	$bad( 'category:lc-archive has 0 posts — the archive checks would pass vacuously' );
} else {
	$ok( sprintf( 'category:lc-archive carries %d post(s)', $archive_term->count ) );
}

// ---------------------------------------------------------------------------
// 6. Archive elements actually APPLY on the archive (added v4).
//
// The gap this closes bit for three blueprint versions. Both archive elements
// stored their display-condition `object` as the term SLUG. GP resolves a
// taxonomy archive to rule `taxonomy:{taxonomy}` with object = the term **ID**
// (GP Premium 2.5.6, `GeneratePress_Conditions::get_current_location()`)
// and compares with a non-strict in_array(), so
// under PHP 8 `7 == 'slug'` is false and neither element ever applied to
// /category/lc-archive/. Every existing check still passed: the elements existed,
// were published, carried the right meta, and answered the right meta_query.
// Nothing evaluated their conditions against a real archive query — the exact
// "fixture that verifies itself and proves nothing" shape the README warns of.
//
// Requires a bootstrapped ARCHIVE query, not a page one: show_data() reads the
// current request, and with_page() cannot produce is_category().
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '6. Archive elements apply on the archive' );

if ( ! class_exists( 'GeneratePress_Conditions' ) ) {
	$bad( 'GeneratePress_Conditions ABSENT — cannot verify archive element conditions' );
} elseif ( ! $archive_term ) {
	$bad( 'category:lc-archive missing — archive element conditions unverifiable' );
} else {
	global $wp_query, $wp_the_query;
	$saved_query = $wp_query;
	$saved_the   = $wp_the_query;

	wp( 'category_name=lc-archive' );

	$on_archive = is_category( 'lc-archive' );

	$archive_results = array();
	// lc-el-layout-secondary-nav added v5. It carries TWO display conditions
	// (a page and this archive) where the other two carry one, so it is also the
	// only fixture proving a multi-condition element still matches the archive
	// arm — show_data() ORs the display list, but a fixture written as one
	// condition would never catch a regression to AND.
	// lc-el-block-archive-markers added v8. It is the ONLY carrier of the
	// combination table's archive row — an archive has no post_content, so if
	// this element misses the request, all three markers are absent there and
	// the two absence assertions in render-surface.sh §9 pass vacuously. The
	// render harness has its own control for that (the unconditioned marker),
	// but this is the check that names the CAUSE rather than the symptom.
	foreach ( array( 'lc-el-layout-featured-archive', 'lc-el-layout-title-archive', 'lc-el-layout-secondary-nav', 'lc-el-block-archive-markers' ) as $slug ) {
		$eid = isset( $element_ids[ $slug ] ) ? $element_ids[ $slug ] : 0;

		if ( ! $eid ) {
			$archive_results[ $slug ] = null;
			continue;
		}

		$archive_results[ $slug ] = (bool) GeneratePress_Conditions::show_data(
			get_post_meta( $eid, '_generate_element_display_conditions', true ) ?: array(),
			get_post_meta( $eid, '_generate_element_exclude_conditions', true ) ?: array(),
			get_post_meta( $eid, '_generate_element_user_conditions', true ) ?: array()
		);
	}

	$wp_query     = $saved_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$wp_the_query = $saved_the;   // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	wp_reset_postdata();

	// Without this the two checks below would pass vacuously on a query that
	// never became an archive.
	$on_archive
		? $ok( 'archive query bootstrapped (is_category lc-archive)' )
		: $bad( 'wp( "category_name=lc-archive" ) did not produce a category archive — the checks below prove nothing' );

	foreach ( $archive_results as $slug => $applies ) {
		if ( null === $applies ) {
			$bad( "{$slug} MISSING — cannot check whether it applies on the archive" );
			continue;
		}

		$applies
			? $ok( "{$slug} applies on /category/lc-archive/" )
			: $bad( "{$slug} does NOT apply on /category/lc-archive/ — its display-condition object must be the term ID, not the slug (GP compares term_id; PHP 8 makes 7 == 'slug' false). Reseed layout-conditions." );
	}
}

// ---------------------------------------------------------------------------
// 7. Featured-image render path is PINNED, not inherited (added v6, B8).
//
// The featured image has two render paths. The GP Premium Blog module picks:
// active, it removes the theme's page-header actions unconditionally at wp:50
// (GP Premium 2.5.6, `generate_blog_setup()`) and renders its own callback
// instead. The module state was never pinned here, and the earlier shared site
// had it OFF — so every
// featured-image assertion in this blueprint ran against the theme path alone,
// and a suppression covering only that path passed green while doing nothing on
// a Blog-module-active site. That is B8, and it was live on Site H.
//
// Checked here rather than only in the render harness because the harness reads
// the CONSEQUENCE (where the image lands in the body) and this reads the CAUSE.
// A failure here names the setting; a failure there names the symptom.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '7. Featured-image path pinned (B8)' );

'activated' === get_option( 'generate_package_blog' )
	? $ok( 'GP Premium Blog module ACTIVE — the blog render path is the live one' )
	: $bad( 'GP Premium Blog module inactive — the theme page-header path is live instead, and every featured-image assertion here and in render-surface.sh tests only half the surface (B8). wp option update generate_package_blog activated' );

$blog_settings = wp_parse_args(
	get_option( 'generate_blog_settings', array() ),
	function_exists( 'generate_blog_get_defaults' ) ? generate_blog_get_defaults() : array()
);

// Every fixture page here is a `page`, so page_* is the live pair. Both halves
// matter: with the flag off the module renders nothing, which is indistinguishable
// from a working suppression.
! empty( $blog_settings['page_post_image'] )
	? $ok( 'blog setting page_post_image ON — the image actually renders on fixture pages' )
	: $bad( 'blog setting page_post_image is OFF — the module renders no image at all, so the suppression assertions cannot fail. Reseed layout-conditions.' );

'inside-content' === ( $blog_settings['page_post_image_position'] ?? '' )
	? $ok( 'blog setting page_post_image_position = inside-content — renders inside #content, where the theme path never does' )
	: $bad( sprintf(
		'blog setting page_post_image_position = %s, expected inside-content. The render harness tells the two paths apart by POSITION (both wrappers carry page-header-image on a page), and at above-content the blog path lands on generate_after_header — the same hook as the theme path. Reseed layout-conditions.',
		var_export( $blog_settings['page_post_image_position'] ?? null, true )
	) );

// ---------------------------------------------------------------------------
// 8. The v8 fixtures — GB Pro conditions, the blocks that reference them, and
//    the kill-switch element (issue #5).
//
// RUNS LAST, and that is load-bearing. The last block bootstraps a query on
// lc-page-featured-kill, which fires `wp` — so GP's element loader applies the
// kill-switch Layout Element and its five remove_action() calls take effect
// process-globally for everything after it. Nothing below reads featured-image
// hook state, and nothing must be added below that does. (§6 already mutates
// hook state the same way via the archive elements; poisoned-signal.php exists
// as a separate process because ITS mutations are the point rather than a side
// effect.)
//
// What this section is for: the ticket's bar is that a fixture is proven to
// APPLY TO THE REQUEST IT TARGETS, never merely to exist. B6 was a fixture that
// matched no request; B9 was one nothing looked at. The new surfaces here have a
// third failure shape available to them — a condition post that GB Pro finds but
// this plugin's registry cannot answer — so all three are checked: the value is
// stored in the shape the consumer reads (sanitizer round-trip), the type and
// rule slugs resolve against the LIVE registry, and the block attribute holds a
// real post ID rather than an unresolved placeholder.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '8. GB Pro conditions + the kill switch (v8, issue #5)' );

// The feature flag, not just the plugin. GB Pro gates the entire render_block
// filter on it (GB Pro 2.5.0 and 2.8.0,
// `GenerateBlocks_Pro_Block_Conditions::init()`): off, the conditions are
// stored, readable, and never consulted — so every marker renders and every
// presence
// assertion in render-surface.sh §9 goes green while no rule is evaluated.
if ( ! function_exists( 'generateblocks_pro_block_conditions_enabled' ) ) {
	$bad( 'generateblocks_pro_block_conditions_enabled() ABSENT — GB Pro is not loaded, so no marker block is conditioned on anything.' );
} else {
	generateblocks_pro_block_conditions_enabled()
		? $ok( 'GB Pro block conditions ENABLED — the render_block filter that reads gbBlockCondition is live' )
		: $bad( 'GB Pro block conditions are DISABLED — every conditioned marker block renders unconditionally, so the combination table would pass without evaluating a rule.' );
}

if ( ! class_exists( 'GenerateBlocks_Pro_Conditions' ) ) {
	$bad( 'GenerateBlocks_Pro_Conditions ABSENT — condition shape and registry cannot be verified' );
} else {
	$gb_types = GenerateBlocks_Pro_Conditions::get_condition_types();

	foreach ( $manifest['conditions'] as $slug => $condition ) {
		$cid = $condition_ids[ $slug ];

		if ( ! $cid ) {
			$bad( "condition {$slug} MISSING — cannot verify its shape" );
			continue;
		}

		$stored = get_post_meta( $cid, '_gb_conditions', true );

		// Sanitizer round-trip. `_gb_conditions` is registered meta carrying GB
		// Pro's own sanitize_callback, so re-running it must be a no-op on a
		// correctly stored value. A difference means the fixture holds something
		// the REST path would have rewritten — i.e. a shape the admin UI cannot
		// produce, which is the standing disqualifier here.
		$resanitized = GenerateBlocks_Pro_Conditions::get_instance()->sanitize_conditions( $stored );

		$stored === $resanitized
			? $ok( "{$slug}: _gb_conditions is in GB Pro's own sanitized shape (REST-identical)" )
			: $bad( sprintf(
				'%s: _gb_conditions is NOT what GB Pro would store. stored=%s sanitized=%s',
				$slug,
				wp_json_encode( $stored ),
				wp_json_encode( $resanitized )
			) );

		$rule_row = $stored['groups'][0]['conditions'][0] ?? array();

		if ( empty( $rule_row['type'] ) || empty( $rule_row['rule'] ) || empty( $rule_row['operator'] ) ) {
			$bad( "{$slug}: condition row is missing type/rule/operator — evaluate_single_condition() returns false for any of these, so the block would never render" );
			continue;
		}

		// B6's shape on a new consumer. Both slugs are plain strings GB Pro looks
		// up and silently no-ops on: an unregistered type makes
		// evaluate_single_condition() return false, and an unknown rule makes
		// BWS_GP_Theme_Element_Condition::evaluate() fall through to
		// $match = false. Neither is an error — the fixture simply inverts into
		// "always hidden" and every absence assertion in §9 passes for the wrong
		// reason. Checked against the LIVE registry, not against a literal.
		if ( ! isset( $gb_types[ $rule_row['type'] ] ) ) {
			$bad( sprintf(
				'%s: condition type "%s" is NOT registered — GB Pro evaluates it to false, so the block is hidden everywhere. Registered: %s',
				$slug,
				$rule_row['type'],
				implode( ', ', array_keys( $gb_types ) )
			) );
			continue;
		}

		$ok( "{$slug}: condition type {$rule_row['type']} is registered with GB Pro" );

		$type_rules = GenerateBlocks_Pro_Conditions::get_condition_rules( $rule_row['type'] );

		isset( $type_rules[ $rule_row['rule'] ] )
			? $ok( "{$slug}: rule {$rule_row['rule']} is answerable by {$rule_row['type']}" )
			: $bad( sprintf(
				'%s: rule "%s" is not one of %s\'s rules — evaluate() falls through to false, so the block never renders. Available: %s',
				$slug,
				$rule_row['rule'],
				$rule_row['type'],
				implode( ', ', array_keys( $type_rules ) )
			) );

		in_array( $rule_row['operator'], (array) ( $gb_types[ $rule_row['type'] ]['operators'] ?? array() ), true )
			? $ok( "{$slug}: operator {$rule_row['operator']} is offered by {$rule_row['type']}" )
			: $bad( sprintf( '%s: operator "%s" is not one this condition type registers', $slug, $rule_row['operator'] ) );
	}
}

// The one-time slug upgrade (Enabled rename), against REAL GB Pro storage.
//
// Seeds a throwaway draft condition post holding the seven OLD slugs plus an
// entry of another type, clears the flag, runs the routine, and asserts: the old
// slugs were rewritten through the registered meta path, nothing else in the
// post moved, the flag is set, and a second run changes nothing. The standing
// fixtures hold only NEW slugs (the live-registry check above stays strict), so
// the legacy shape exists only for the lifetime of this block. It does not read
// hook state, so it is safe ahead of the kill-switch tail of this file.
if ( ! function_exists( 'bws_glc_upgrade_enabled_slugs' ) || ! post_type_exists( 'gblocks_condition' ) ) {
	$bad( 'upgrade routine or the gblocks_condition post type is ABSENT — cannot verify the Enabled slug migration' );
} else {
	// Calling the routine directly below runs long after init, so also pin the hook that runs it for real.
	99 === has_action( 'init', 'bws_glc_upgrade_enabled_slugs' )
		? $ok( 'upgrade: the routine is hooked on init at priority 99' )
		: $bad( 'upgrade: the routine is NOT hooked on init at priority 99, so it would never run on a real upgrade' );

	$flag_name  = 'bws_glc_enabled_slugs_migrated';
	$flag_prior = get_option( $flag_name, null );
	$old_rules  = array_keys( bws_glc_enabled_slug_map() );
	$legacy     = array( 'logic' => 'OR', 'groups' => array( array( 'logic' => 'AND', 'conditions' => array() ) ) );

	foreach ( $old_rules as $old_rule ) {
		$legacy['groups'][0]['conditions'][] = array( 'type' => 'gp_theme_element', 'rule' => $old_rule, 'operator' => 'is_not', 'value' => '' );
	}
	// Left alone on purpose: another type carrying an old-looking slug, and the slot rule.
	$legacy['groups'][0]['conditions'][] = array( 'type' => 'gp_theme_sidebar', 'rule' => 'header_active', 'operator' => 'is', 'value' => '' );
	$legacy['groups'][0]['conditions'][] = array( 'type' => 'gp_theme_element', 'rule' => 'featured_image_slot_active', 'operator' => 'is', 'value' => '' );

	$tmp_id = wp_insert_post( array( 'post_type' => 'gblocks_condition', 'post_status' => 'draft', 'post_title' => 'LC: legacy slug migration probe' ) );
	update_post_meta( $tmp_id, '_gb_conditions', $legacy );
	delete_option( $flag_name );

	bws_glc_upgrade_enabled_slugs();

	$after_first = get_post_meta( $tmp_id, '_gb_conditions', true );
	$rows        = $after_first['groups'][0]['conditions'] ?? array();
	$expected    = array_merge( array_values( bws_glc_enabled_slug_map() ), array( 'header_active', 'featured_image_slot_active' ) );

	$expected === wp_list_pluck( $rows, 'rule' )
		? $ok( 'upgrade: the seven old slugs were rewritten in stored GB Pro conditions; other-type and slot entries untouched' )
		: $bad( 'upgrade: stored rules after the routine were ' . wp_json_encode( wp_list_pluck( $rows, 'rule' ) ) . ', expected ' . wp_json_encode( $expected ) );

	$only_rules_changed = true;
	foreach ( $rows as $i => $row ) {
		unset( $row['rule'] );
		$orig = $legacy['groups'][0]['conditions'][ $i ];
		unset( $orig['rule'] );
		$only_rules_changed = $only_rules_changed && $row === $orig;
	}
	$only_rules_changed
		? $ok( 'upgrade: only the rule slug changed; type, operator, and value are as seeded' )
		: $bad( 'upgrade: something besides the rule slug changed in the stored condition' );

	get_option( $flag_name )
		? $ok( 'upgrade: the one-time flag is set after a full pass' )
		: $bad( 'upgrade: the one-time flag is NOT set after the routine ran' );

	delete_option( $flag_name );
	bws_glc_upgrade_enabled_slugs();
	get_post_meta( $tmp_id, '_gb_conditions', true ) === $after_first
		? $ok( 'upgrade: a second run changes nothing (idempotent)' )
		: $bad( 'upgrade: a second run changed the stored condition' );

	wp_delete_post( $tmp_id, true );
	null === $flag_prior ? delete_option( $flag_name ) : update_option( $flag_name, $flag_prior );
}

// The block attributes actually carry the condition IDs.
//
// The failure this catches is the one that fails GREEN in every direction: an
// unresolved {{condition:...}} placeholder makes absint() return 0, GB Pro reads
// 0 as "no condition set" and returns the block content untouched
// (GB Pro 2.5.0 and 2.8.0, `check_block_conditions()`), so the marker renders
// on every page and the combination table's presence assertions all pass while
// its absence assertions
// all fail — which reads like a Detector regression, not a seeding one.
//
// Checked on the STORED post_content of every fixture in the table, page and
// element alike, because a seeder that resolved one and not the other is exactly
// the sort of thing that has happened here before (B7).
$expected_condition_ids = array_values( array_filter( $condition_ids ) );

$marker_carriers = array(
	'page:lc-page-baseline'            => $page_ids['lc-page-baseline'] ?? 0,
	'page:lc-page-metabox-featured'    => $page_ids['lc-page-metabox-featured'] ?? 0,
	'page:lc-page-hero'                => $page_ids['lc-page-hero'] ?? 0,
	'page:lc-page-featured-kill'       => $page_ids['lc-page-featured-kill'] ?? 0,
	'post:lc-post-baseline'            => $post_ids['lc-post-baseline'] ?? 0,
	'element:lc-el-block-archive-markers' => $element_ids['lc-el-block-archive-markers'] ?? 0,
	'element:lc-el-content-template'      => $element_ids['lc-el-content-template'] ?? 0,
);

foreach ( $marker_carriers as $label => $carrier_id ) {
	if ( ! $carrier_id ) {
		$bad( "{$label} MISSING — cannot verify its conditioned marker blocks" );
		continue;
	}

	$content = get_post_field( 'post_content', $carrier_id );

	if ( false !== strpos( $content, '{{condition:' ) ) {
		$bad( "{$label} still holds an UNRESOLVED {{condition:...}} placeholder — absint() makes it 0, GB Pro reads 0 as 'no condition' and the marker renders unconditionally. Reseed layout-conditions." );
		continue;
	}

	$attached = array();
	foreach ( parse_blocks( $content ) as $block ) {
		if ( ! empty( $block['attrs']['gbBlockCondition'] ) ) {
			$attached[] = (int) $block['attrs']['gbBlockCondition'];
		}
	}

	sort( $attached );
	$wanted = $expected_condition_ids;
	sort( $wanted );

	$attached === $wanted
		? $ok( sprintf( '%s carries one block per condition (#%s)', $label, implode( ', #', $attached ) ) )
		: $bad( sprintf(
			'%s attaches conditions %s, expected %s — the marker blocks and the seeded condition posts have come apart.',
			$label,
			wp_json_encode( $attached ),
			wp_json_encode( $wanted )
		) );
}

// BOTH "slot not active" singular pages need a real thumbnail. Without one GP
// renders no page-header-image there under ANY configuration, and §9's central
// observation — that the slot really is left empty — would be true of a page the
// element never touched. Same vacuous-pass shape as the v2 thumbnail bug on
// lc-page-metabox-featured, and it applies to the Hero exactly as it does to the
// kill switch: both assert the absence of a wrapper GP would otherwise draw.
$kill_page_id = $page_ids['lc-page-featured-kill'] ?? 0;

foreach ( array( 'lc-page-featured-kill', 'lc-page-hero', 'lc-page-content-template' ) as $thumb_slug ) {
	$thumb_id = $page_ids[ $thumb_slug ] ?? 0;

	if ( ! $thumb_id ) {
		$bad( "{$thumb_slug} MISSING — reseed layout-conditions" );
		continue;
	}

	has_post_thumbnail( $thumb_id )
		? $ok( "{$thumb_slug} carries a thumbnail — GP would draw an image here if nothing removed its callbacks" )
		: $bad( "{$thumb_slug} has NO thumbnail — the \"GP leaves the slot empty\" assertion in render-surface.sh §9 would pass against a page that renders no image under any configuration. Reseed layout-conditions." );
}

// The Content Template (v10, issue #7) is a real content template, and applies to
// its page and not to the baseline.
//
// Both fail silently. A wrong `_generate_block_type` loads the element as some
// other type, which registers no generate_do_template_part filter, so GP renders
// the part, draws the image, and the §9 row stops exhibiting V34 5c. A display
// condition that misses its page does the same. Applying to the baseline would
// swallow the image on the control every §9 absence check is read against.
//
// Before the kill switch, because show_data() under with_page() fires `wp`, and
// the kill switch's removals must stay the last thing this process inherits.
if ( ! class_exists( 'GeneratePress_Conditions' ) ) {
	$bad( 'GeneratePress_Conditions ABSENT — cannot verify the Content Template applies' );
} else {
	$ct_id      = $element_ids['lc-el-content-template'] ?? 0;
	$ct_page_id = $page_ids['lc-page-content-template'] ?? 0;

	if ( ! $ct_id || ! $ct_page_id ) {
		$bad( 'lc-el-content-template or lc-page-content-template MISSING — reseed layout-conditions' );
	} else {
		$ct_type = get_post_meta( $ct_id, '_generate_block_type', true );

		'content-template' === $ct_type
			? $ok( "lc-el-content-template is a content-template (GP registers its generate_do_template_part filter)" )
			: $bad( sprintf(
				'lc-el-content-template _generate_block_type is %s — expected \'content-template\'. Any other type registers no generate_do_template_part filter, so GP renders the part and draws the image, and §9\'s Content Template row exhibits nothing.',
				var_export( $ct_type, true )
			) );

		$ct_conditions = function () use ( $ct_id ) {
			return (bool) GeneratePress_Conditions::show_data(
				get_post_meta( $ct_id, '_generate_element_display_conditions', true ) ?: array(),
				get_post_meta( $ct_id, '_generate_element_exclude_conditions', true ) ?: array(),
				get_post_meta( $ct_id, '_generate_element_user_conditions', true ) ?: array()
			);
		};

		false === ( $page_ids['lc-page-baseline'] ? $with_page( $page_ids['lc-page-baseline'], $ct_conditions ) : null )
			? $ok( 'Content Template does NOT apply on lc-page-baseline (the §9 control)' )
			: $bad( 'Content Template applies on lc-page-baseline — it would skip the part the control page draws its image from.' );

		true === $with_page( $ct_page_id, $ct_conditions )
			? $ok( 'Content Template APPLIES on lc-page-content-template' )
			: $bad( 'Content Template does NOT apply on lc-page-content-template — its display condition misses the page, so GP renders the part and the §9 row exhibits nothing. Same shape as B6.' );
	}
}

// Does the kill switch apply to the request it targets — and only to it?
//
// One arm is not enough. An always-true show_data() (or a condition list GP
// treats as site-wide) would satisfy the on-target check while quietly disabling
// the featured image everywhere, including the baseline that every absence
// assertion in §9 is read against. So both arms, same discipline as §4.
//
// LAST, deliberately: bootstrapping lc-page-featured-kill fires `wp`, GP applies
// the element, and its five remove_action() calls persist for the rest of this
// process.
if ( ! class_exists( 'GeneratePress_Conditions' ) ) {
	$bad( 'GeneratePress_Conditions ABSENT — cannot verify the kill-switch element applies' );
} else {
	$kill_id = $element_ids['lc-el-layout-featured-kill'] ?? 0;

	if ( ! $kill_id ) {
		$bad( 'lc-el-layout-featured-kill MISSING — reseed layout-conditions' );
	} else {
		$kill_meta = get_post_meta( $kill_id, '_generate_disable_featured_image', true );

		'true' === $kill_meta
			? $ok( "kill switch carries _generate_disable_featured_image = 'true' (the LAYOUT element key)" )
			: $bad( sprintf(
				'kill switch _generate_disable_featured_image is %s — expected the string \'true\'. GP reads only this key here; the metabox key (_generate-disable-post-image) is a different layer and leaves all five callbacks attached.',
				var_export( $kill_meta, true )
			) );

		$kill_conditions = function () use ( $kill_id ) {
			return (bool) GeneratePress_Conditions::show_data(
				get_post_meta( $kill_id, '_generate_element_display_conditions', true ) ?: array(),
				get_post_meta( $kill_id, '_generate_element_exclude_conditions', true ) ?: array(),
				get_post_meta( $kill_id, '_generate_element_user_conditions', true ) ?: array()
			);
		};

		$off_target = $page_ids['lc-page-baseline']
			? $with_page( $page_ids['lc-page-baseline'], $kill_conditions )
			: null;

		$on_target = $kill_page_id
			? $with_page( $kill_page_id, $kill_conditions )
			: null;

		false === $off_target
			? $ok( 'kill switch does NOT apply on lc-page-baseline (the control every §9 absence check is read against)' )
			: $bad( 'kill switch applies on lc-page-baseline — it would disable the featured image on the control page, and §9 could not tell "the rule works" from "nothing draws an image anywhere".' );

		true === $on_target
			? $ok( 'kill switch APPLIES on lc-page-featured-kill (GP will remove all five image callbacks there)' )
			: $bad( 'kill switch does NOT apply on lc-page-featured-kill — its display condition misses the page it targets, so nothing is disabled and every §9 assertion about that row is vacuous. Same shape as B6.' );
	}
}

// Finally: the two conditions ANSWER, and answer DIFFERENTLY.
//
// Everything above about them is presence and shape — they exist, they are
// published, their stored value is what GB Pro would write, their slugs resolve
// against the live registry. None of that shows either one producing a verdict,
// and the standing rule here is that a fixture is only real once something
// asserts it CHANGED an outcome.
//
// ONE request answers it, which is what makes this safe to do from the CLI. On
// lc-page-featured-kill the two rules genuinely disagree — the post setting is
// untouched (image condition true) while GP's five callbacks are gone (slot
// condition false) — so a single bootstrap yields both verdicts. Neither an
// always-true nor an always-false evaluator can produce that pair, so no second
// page, and therefore no ordering hazard, is needed.
//
// This is the LAST thing in the file and must stay that way. It reads hook state
// through the Detector on a request where the kill switch has already stripped
// those hooks process-globally; anything added after it inherits that. The
// rendered-response half of the same claim is render-surface.sh §9, which gets a
// clean process per page and can therefore cover all five rows.
if ( ! class_exists( 'GenerateBlocks_Pro_Conditions' ) || ! class_exists( 'BWS_GP_Layout_Detector' ) ) {
	$bad( 'GB Pro conditions or the Detector are ABSENT — cannot verify the seeded conditions actually evaluate' );
} elseif ( ! $kill_page_id ) {
	$bad( 'lc-page-featured-kill MISSING — cannot verify the seeded conditions evaluate' );
} else {
	$verdicts = $with_page( $kill_page_id, function () use ( $condition_ids ) {
		// states() memoizes per request (V5) and this process has already
		// resolved it for other pages. Without the reset the verdicts below
		// would describe whichever page happened to be queried first.
		BWS_GP_Layout_Detector::reset_cache();

		$out = array();
		foreach ( $condition_ids as $slug => $cid ) {
			$out[ $slug ] = $cid
				? (bool) GenerateBlocks_Pro_Conditions::show( get_post_meta( $cid, '_gb_conditions', true ) )
				: null;
		}

		BWS_GP_Layout_Detector::reset_cache();

		return $out;
	} );

	true === ( $verdicts['lc-cond-image-active'] ?? null )
		? $ok( 'lc-cond-image-active EVALUATES TRUE on lc-page-featured-kill (the post setting is untouched there)' )
		: $bad( sprintf(
			'lc-cond-image-active evaluated %s on lc-page-featured-kill, expected true — nothing on that page sets the per-post toggle, so a block conditioned on it must render. If both conditions answer the same way, the fixtures prove nothing.',
			var_export( $verdicts['lc-cond-image-active'] ?? null, true )
		) );

	false === ( $verdicts['lc-cond-slot-active'] ?? null )
		? $ok( 'lc-cond-slot-active EVALUATES FALSE on the same request — the two rules genuinely disagree, which is what the slot rule exists for' )
		: $bad( sprintf(
			'lc-cond-slot-active evaluated %s on lc-page-featured-kill, expected false — the Layout Element has removed all five of GP\'s image callbacks there. If this matches the image condition\'s verdict, one of the two is not being evaluated at all.',
			var_export( $verdicts['lc-cond-slot-active'] ?? null, true )
		) );
}

WP_CLI::log( '' );
WP_CLI::log( sprintf( 'Result: %d passed, %d failed', $pass, $fail ) );
WP_CLI::log( '' );

if ( $fail > 0 ) {
	WP_CLI::error( sprintf( '%d verification(s) failed', $fail ) );
}
