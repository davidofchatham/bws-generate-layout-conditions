<?php
/**
 * layout-conditions — environment seam fidelity test (T9 / V28).
 *
 * This file tests BWS_GP_WP_Environment, the PRODUCTION adapter, against a real
 * WordPress + GP Premium. It does NOT test the Detector.
 *
 * Why it exists: the unit suite runs the Detector against BWS_GP_Fake_Environment.
 * That fake ENCODES ASSUMPTIONS about what real WP/GP return — which Elements
 * GP records as applied, the generate_get_layout() enum. If an assumption is
 * wrong, or upstream changes it, every unit test still passes and the plugin
 * still breaks. This file is the only thing that pins the fake to reality.
 *
 * Run:
 *   bin/wp.sh <site> eval-file /plugins/bws-generate-layout-conditions/tools/fixtures/layout-conditions/seam-fidelity.php
 *
 * Preconditions: layout-conditions seeded. Takes no --url — bootstraps its own
 * query per assertion, same as verify.php. See that file's header for why --url is
 * insufficient.
 *
 * Contrast with verify.php: verify asserts the FIXTURES are real and
 * discriminating. This asserts the ADAPTER reads them correctly.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run via wp-cli eval-file.\n";
	exit( 1 );
}

// The seam is not loaded by the plugin bootstrap in isolation; require directly.
require_once dirname( dirname( dirname( __DIR__ ) ) ) . '/includes/class-environment.php';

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
		'post_name__in'  => array( $name ),
		'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'posts_per_page' => 1,
		'fields'         => 'ids',
	) );

	return $ids ? (int) $ids[0] : 0;
};

/** Run $fn with the main query bootstrapped to $args, then restore. */
$with_query = function ( $args, callable $fn ) {
	global $wp_query, $wp_the_query;
	$saved_query = $wp_query;
	$saved_the   = $wp_the_query;

	// GP only ever adds to its record, so clear what an earlier query left.
	$GLOBALS['generate_elements'] = array();
	wp( $args );
	$result = $fn();

	$wp_query     = $saved_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$wp_the_query = $saved_the;   // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	wp_reset_postdata();

	return $result;
};

$env = new BWS_GP_WP_Environment();

WP_CLI::log( '' );
WP_CLI::log( 'layout-conditions seam fidelity (BWS_GP_WP_Environment)' );
WP_CLI::log( '' );

// ---------------------------------------------------------------------------
// 1. layout_element_ids() — GP's own record of the applied Elements.
//
// The fake hands back a flat list. That is only faithful if GP still records
// every Layout Element that passes its display conditions, and no other, in the
// global the adapter reads. The global is not a public API, so this is also the
// canary for a rename: renamed, the list is empty and every Layout Element
// disable silently reads as active.
// ---------------------------------------------------------------------------
WP_CLI::log( '1. layout_element_ids() — the Elements GP applies' );

$el_header_footer = $by_name( 'gp_elements', 'lc-el-layout-header-footer' );
$el_excluded      = $by_name( 'gp_elements', 'lc-el-layout-excluded' );
$el_block         = $by_name( 'gp_elements', 'lc-el-header-block' );
$page_disabled    = $by_name( 'page', 'lc-page-layout-disabled' );
$page_excluded    = $by_name( 'page', 'lc-page-excluded' );
$page_poisoned    = $by_name( 'page', 'lc-page-poisoned' );

foreach ( array( $el_header_footer, $el_excluded, $el_block, $page_disabled, $page_excluded, $page_poisoned ) as $fixture ) {
	if ( ! $fixture ) {
		WP_CLI::error( 'a section 1 fixture is MISSING — seed layout-conditions first' );
	}
}

$applied = function ( $page_id ) use ( $env, $with_query ) {
	return $with_query( 'page_id=' . $page_id, function () use ( $env ) {
		return $env->layout_element_ids();
	} );
};

$on_target = $applied( $page_disabled );

in_array( $el_header_footer, $on_target, true )
	? $ok( "header/footer element #{$el_header_footer} listed on its target page" )
	: $bad( "header/footer element #{$el_header_footer} NOT listed on its target — GP renamed or reshaped \$generate_elements" );

// lc-el-layout-excluded displays and excludes the same page, so GP must drop it.
$excluded_page = $applied( $page_excluded );

! in_array( $el_excluded, $excluded_page, true )
	? $ok( "excluded element #{$el_excluded} not listed on the page it excludes (V4)" )
	: $bad( "excluded element #{$el_excluded} listed on the page it excludes" );

! in_array( $el_header_footer, $excluded_page, true )
	? $ok( 'header/footer element not listed off-target' )
	: $bad( 'header/footer element listed off-target — the record is not per request' );

// A page where GP applies Block Elements too, so the type filter has work to do.
! in_array( $el_block, $applied( $page_poisoned ), true )
	? $ok( "applied Block Element #{$el_block} not listed" )
	: $bad( "Block Element #{$el_block} listed — the type filter is not filtering" );

// ---------------------------------------------------------------------------
// 2. sidebar_layout() — the real enum.
//
// V26 does membership math against a fixed set of layout strings. If GP ever
// returns a value outside it, that math dies silently. The fake just hands back
// whatever string a test set. Assert the real function returns exactly the
// documented enum for each seeded per-post layout.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '2. sidebar_layout() — generate_get_layout() enum' );

$expected_enum = array( 'left-sidebar', 'right-sidebar', 'no-sidebar', 'both-sidebars' );

function_exists( 'generate_get_layout' )
	? $ok( 'generate_get_layout() exists (adapter will not fall back)' )
	: $bad( 'generate_get_layout() MISSING — adapter silently returns no-sidebar for every request' );

$sidebar_cases = array(
	'lc-page-sidebar-left'  => 'left-sidebar',
	'lc-page-sidebar-right' => 'right-sidebar',
	'lc-page-sidebar-both'  => 'both-sidebars',
	'lc-page-sidebar-none'  => 'no-sidebar',
);

foreach ( $sidebar_cases as $slug => $expected ) {
	$pid = $by_name( 'page', $slug );

	if ( ! $pid ) {
		$bad( "{$slug} MISSING — cannot check sidebar enum" );
		continue;
	}

	$actual = $with_query( 'page_id=' . $pid, function () use ( $env ) {
		return $env->sidebar_layout();
	} );

	if ( $actual === $expected ) {
		$ok( "{$slug} → '{$actual}'" );
		continue;
	}

	in_array( $actual, $expected_enum, true )
		? $bad( "{$slug} → '{$actual}', expected '{$expected}' — per-post metabox not honored" )
		: $bad( "{$slug} → '{$actual}' — OUTSIDE the documented enum; V26 membership math is unsafe" );
}

// ---------------------------------------------------------------------------
// 3. The remaining seam methods, on a real request.
// ---------------------------------------------------------------------------
WP_CLI::log( '' );
WP_CLI::log( '3. Request-state methods' );

$page_baseline = $by_name( 'page', 'lc-page-baseline' );

$state = $with_query( 'page_id=' . $page_baseline, function () use ( $env ) {
	return array(
		'singular' => $env->is_singular(),
		'queried'  => $env->queried_object_id(),
	);
} );

true === $state['singular']
	? $ok( 'is_singular() true under a page query' )
	: $bad( 'is_singular() returned ' . var_export( $state['singular'], true ) . ' under a page query' );

$state['queried'] === $page_baseline
	? $ok( "queried_object_id() === #{$page_baseline}" )
	: $bad( "queried_object_id() returned {$state['queried']}, expected {$page_baseline}" );

// Non-singular control: the V22/T8 branch depends on is_singular() actually
// going false on an archive. Uses this blueprint's own `category:lc-archive`.
$archive_term = get_term_by( 'slug', 'lc-archive', 'category' );

if ( $archive_term && $archive_term->count ) {
	$arch = $with_query( 'category_name=lc-archive', function () use ( $env ) {
		return array(
			'singular' => $env->is_singular(),
			'queried'  => $env->queried_object_id(),
		);
	} );

	false === $arch['singular']
		? $ok( 'is_singular() false on the category:lc-archive archive' )
		: $bad( 'is_singular() TRUE on an archive — non-singular branch is unreachable' );

	$arch['queried'] === (int) $archive_term->term_id
		? $ok( 'queried_object_id() returns the term id on an archive' )
		: $bad( "queried_object_id() returned {$arch['queried']} on archive, expected term {$archive_term->term_id}" );
} else {
	$bad( 'category:lc-archive MISSING or empty — seed layout-conditions first' );
}

// post_meta(): '' for unset is the contract the fake implements.
'' === $env->post_meta( $page_baseline, '_generate_disable_nonexistent_key_xyz' )
	? $ok( "post_meta() returns '' for an unset key" )
	: $bad( 'post_meta() returned something other than \'\' for an unset key' );

// has_hook(): assert against a hook WP itself always has, so a false here means
// the adapter is broken rather than the fixture being wrong.
$env->has_hook( 'wp_head', 'wp_enqueue_scripts' )
	? $ok( 'has_hook() finds a known core callback' )
	: $bad( 'has_hook() missed a known core callback — has_filter() wrapper is broken' );

! $env->has_hook( 'wp_head', 'bws_gp_definitely_not_attached' )
	? $ok( 'has_hook() false for an unattached callback' )
	: $bad( 'has_hook() true for a callback that is not attached' );

// disable_elements_module_active() (V35): the fake defaults to true and the
// unit tests flip it, so only this pins the real constant to the module. The
// module is on in this blueprint, so the off direction is not observable in the
// same run. Cross-check against the module's own setup function: both are
// defined by the module file alone, so disagreement means GP renamed one.
$de_module = $env->disable_elements_module_active();
$de_setup  = function_exists( 'generate_disable_elements_setup' );

true === $de_module
	? $ok( 'disable_elements_module_active() true with the module on' )
	: $bad( 'disable_elements_module_active() returned ' . var_export( $de_module, true ) . ' with the module on — GENERATE_DE_VERSION missing; V35 gates every module toggle off' );

$de_module === $de_setup
	? $ok( 'disable_elements_module_active() agrees with generate_disable_elements_setup() existing' )
	: $bad( 'disable_elements_module_active() disagrees with generate_disable_elements_setup() existing — GP Premium changed how it marks the module loaded' );

// ---------------------------------------------------------------------------
WP_CLI::log( '' );

if ( $fail ) {
	WP_CLI::error( "{$pass} passed, {$fail} FAILED" );
}

WP_CLI::success( "{$pass} passed, 0 failed" );
