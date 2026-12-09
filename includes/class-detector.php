<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single source of truth for GP disable states + sidebar layout.
 *
 * Hybrid detection. Config-replay for header, footer and content title (whose hook
 * signals are poisoned by elements that take over the hook for their own reasons —
 * V2, V21) and for secondary nav (which has no readable hook signal at
 * all — V32). The featured image reads the per-post metabox alone (V21).
 * Hook-state survives for primary nav and top bar only — the replay list has only
 * ever grown, so treat those two as provisional (V32, V33).
 *
 * Lazy + memoized: full resolution runs ≤1× per request (V5). First call is always
 * after `wp` (body-class consumer at wp:110; condition consumer at render_block).
 *
 * OR semantics: any layer can disable, none can re-enable (V1).
 */
class BWS_GP_Layout_Detector {

	/** @var array|null Cached result — null until first call to states(). */
	private static $cache = null;

	/** @var BWS_GP_Environment|null Injected environment — WP adapter unless a test sets a fake (T9). */
	private static $environment = null;

	/**
	 * The environment adapter behind the seam (T9). Lazy default: production WP adapter.
	 *
	 * @return BWS_GP_Environment
	 */
	private static function env() {
		if ( null === self::$environment ) {
			self::$environment = new BWS_GP_WP_Environment();
		}

		return self::$environment;
	}

	/**
	 * Swap the environment adapter — test seam (T9). Pass null to restore the WP adapter.
	 * Callers should also reset_cache(); states() memoizes across swaps otherwise (V5).
	 *
	 * @param BWS_GP_Environment|null $environment
	 */
	public static function set_environment( $environment ) {
		self::$environment = $environment;
	}

	/**
	 * Canonical signal registry — the single enumeration of the 7 element signals (T7).
	 *
	 * Every consumer derives its per-signal surface from this table:
	 * - `states()` (detection)         → 'method'
	 * - condition `evaluate()`/`get_rules()` → 'rule' + 'label'
	 * - body-class emitter             → 'class'
	 *
	 * 'rule' slugs are persisted in saved condition data (V27) and 'class' names are
	 * public CSS surface (V8) — both must stay byte-identical across releases.
	 * Positive labels vs negative classes diverge on purpose (V9): both vocabularies
	 * are stored here side by side, never derived from one another.
	 *
	 * Sidebar is NOT a row — different shape (enum not bool), no body class (V8),
	 * membership semantics live in the sidebar condition (V26).
	 *
	 * @return array key => { method: detector method, rule: condition rule slug,
	 *                        label: translated rule label, class: gp-no-* body class }
	 */
	public static function signals() {
		return array(
			'header'         => array(
				'method' => 'is_header_disabled',
				'rule'   => 'header_active',
				'label'  => __( 'Header Active', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-header',
			),
			'footer'         => array(
				'method' => 'is_footer_disabled',
				'rule'   => 'footer_active',
				'label'  => __( 'Footer Active', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-footer',
			),
			'primary_nav'    => array(
				'method' => 'is_primary_nav_disabled',
				'rule'   => 'primary_nav_active',
				'label'  => __( 'Primary Nav Active', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-primary-nav',
			),
			'secondary_nav'  => array(
				'method' => 'is_secondary_nav_disabled',
				'rule'   => 'secondary_nav_active',
				'label'  => __( 'Secondary Nav Active', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-secondary-nav',
			),
			'top_bar'        => array(
				'method' => 'is_top_bar_disabled',
				'rule'   => 'top_bar_active',
				'label'  => __( 'Top Bar Active', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-top-bar',
			),
			'featured_image' => array(
				// The per-post metabox layer only, on every page type (V21).
				// Config-based NOT render-based (V7) — see is_featured_image_disabled().
				'method' => 'is_featured_image_disabled',
				'rule'   => 'featured_image_active',
				// Qualified because the slug is frozen (V27) while the label is not,
				// and the rule needs telling apart from the theme-slot sibling.
				'label'  => __( 'Featured Image Active (post setting)', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-featured-image',
			),
			'content_title'  => array(
				// The PAGE-TITLE role, not the item titles in loop cards (V30/V31).
				'method' => 'is_content_title_disabled',
				'rule'   => 'content_title_active',
				'label'  => __( 'Content Title Active', 'bws-generate-layout-conditions' ),
				'class'  => 'gp-no-content-title',
			),
		);
	}

	/**
	 * Returns the resolved disable states for the current request.
	 *
	 * @return array {
	 *     @type bool   $header         Header disabled.
	 *     @type bool   $footer         Footer disabled.
	 *     @type bool   $primary_nav    Primary nav disabled.
	 *     @type bool   $secondary_nav  Secondary nav disabled.
	 *     @type bool   $top_bar        Top bar disabled.
	 *     @type bool   $featured_image Featured image disabled.
	 *     @type bool   $content_title  Content title disabled.
	 *     @type string $sidebar        'left-sidebar'|'right-sidebar'|'no-sidebar'|'both-sidebars'
	 *     @type bool   $featured_image_slot_active  GP's own featured-image slot is
	 *                                  live. POSITIVE polarity, unlike every key
	 *                                  above it — see is_featured_image_slot_active().
	 * }
	 */
	public static function states() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$states = array();
		foreach ( self::signals() as $key => $signal ) {
			$states[ $key ] = self::{$signal['method']}();
		}
		$states['sidebar'] = self::get_sidebar_layout();

		// Not a signal row: positive polarity, no body class, keyed to match its
		// own rule slug rather than a registry key (issue #4).
		$states['featured_image_slot_active'] = self::is_featured_image_slot_active();

		self::$cache = $states;

		return self::$cache;
	}

	// -----------------------------------------------------------------------
	// Header — config-replay (hook signal poisoned by Block Element, V2)
	// -----------------------------------------------------------------------

	private static function is_header_disabled() {
		// Post-meta branch (singular only, V3).
		if ( self::module_metabox_disables( '_generate-disable-header' ) ) {
			return true;
		}

		// Layout-Element branch: query layout posts; replay conditions + disable meta.
		return self::layout_element_disables( '_generate_disable_site_header' );
	}

	// -----------------------------------------------------------------------
	// Footer — config-replay (same poisoning reason as header)
	// -----------------------------------------------------------------------

	private static function is_footer_disabled() {
		if ( self::module_metabox_disables( '_generate-disable-footer' ) ) {
			return true;
		}

		return self::layout_element_disables( '_generate_disable_footer' );
	}

	// -----------------------------------------------------------------------
	// Content title — config-replay of the PAGE-TITLE role (V30, V31, V21)
	//
	// Same poisoning as header/footer, same fix: `generate_show_title` carries a
	// __return_false from any element that RELOCATES the title (Page Hero Block,
	// legacy Page Hero, the deprecated Page Header module), so hook-state cannot
	// tell "moved" from "removed". Those writers are not detected, not
	// compensated for, and not read — the signal is derived from the only two
	// genuine-disable sources instead (V21 Meaning A).
	// -----------------------------------------------------------------------

	private static function is_content_title_disabled() {
		// Off singular NO writer targets the page-title role (V31): the archive
		// heading is a different hook (generate_archive_title), the Layout Element
		// toggle reaches only the item titles inside loop cards, and the metabox
		// layer cannot apply to an archive (V3). Uniformly correct for
		// archives, search, 404 and the blog posts page — not an archive special
		// case. Explicit because layout_element_disables() has no singular gate of
		// its own (post_metabox_disables() does).
		if ( ! self::env()->is_singular() ) {
			return false;
		}

		// Writers 1+2 collapse to one key: the theme's own named callback and GP
		// Premium's redundant __return_false read the same metabox meta. Reading it
		// directly is what closes V29.
		if ( self::post_metabox_disables( '_generate-disable-headline' ) ) {
			return true;
		}

		// Layout Element key — NOT the Page Hero Block key (_generate_disable_title).
		// The two element types differ by more than a prefix, and probing the wrong
		// one reports the opposite of the truth (survey trap, docs/architecture.md).
		return self::layout_element_disables( '_generate_disable_content_title' );
	}

	// -----------------------------------------------------------------------
	// Hook-state signals — metabox + Layout Element both set the same hook
	// -----------------------------------------------------------------------

	private static function is_primary_nav_disabled() {
		return self::env()->has_hook( 'generate_navigation_location', '__return_false' );
	}

	private static function is_top_bar_disabled() {
		return ! self::env()->has_hook( 'generate_before_header', 'generate_top_bar' );
	}

	// -----------------------------------------------------------------------
	// Featured image — the per-post metabox, and nothing else (V21)
	//
	// One source, one meaning on every page type. The rule answers "has the
	// editor switched the featured image off for this post?", which is the
	// question the checkbox in the post sidebar asks.
	//
	// Two things are deliberately NOT read, and both would be easy to re-add as
	// obvious omissions:
	//
	//   * NO HOOK, on any page type. GP registers its render callback on one of
	//     three hooks chosen by a Customizer position setting, and neither
	//     shipped default is the one v1 probed — so the old read was wrong on a
	//     stock install, before any relocation was involved (V33). It also went
	//     absent whenever a Page Hero drew the image itself, which is a move,
	//     not a removal (V21).
	//   * NOT the Layout Element key. This is where the signal diverges from
	//     content title, which DOES replay its element key (V21), and the
	//     divergence is evidence-backed rather than habitual: the image is drawn
	//     from hooks outside the template part, so a template that renders its
	//     own must suppress GP's explicitly, and a Layout Element is the only
	//     per-page way to do that on an archive. The key is contaminated with
	//     relocation intent by construction. Reading it reports "disabled" on
	//     pages that visibly show an image.
	//
	// Off singular the metabox layer cannot apply (V3), so the signal is a
	// constant there — uniformly, not as an archive special case. That REMOVES
	// the non-singular replay shipped in 0.2.0 (V22, reversed).
	//
	// Config-based, NOT render-based (V7). Never consult has_post_thumbnail():
	// a template drawing the image through a dynamic tag with a fallback renders
	// something on a thumbnail-less post, and a render-aware rule would condition
	// that fallback away.
	// -----------------------------------------------------------------------

	private static function is_featured_image_disabled() {
		return self::module_metabox_disables( '_generate-disable-post-image' );
	}

	// -----------------------------------------------------------------------
	// Featured-image SLOT — is GeneratePress itself drawing one? (issue #4)
	//
	// A different question from is_featured_image_disabled() above, about a
	// different subject: the theme's slot, not the author's post setting. Hook
	// state is the right instrument here precisely because the question is about
	// what GP has wired up, and it is safe here in a way it was not for the
	// featured_image signal — a relocation removing the callback is exactly the
	// "not drawing one" this rule reports, rather than a disable it must not
	// mistake for one.
	//
	// STORED POSITIVE, unlike the seven signals. The state key matches the rule
	// slug (`featured_image_slot_active`), and the condition layer must NOT invert
	// it — that non-inversion lives in the condition's rule table and is asserted
	// at the condition boundary, which is the only place it can go wrong.
	//
	// BOTH render paths, five callbacks, and the both-ness is the decision:
	//   * The GP Premium Blog module's `generate_blog_single_featured_image`, on
	//     one of three hooks selected by a Customizer image position (set up in
	//     `generate_blog_setup()`, GP Premium 2.5.6). All three, because the position
	//     is a global setting this plugin does not read — and because neither
	//     shipped default is the position v1 probed (V33).
	//   * The theme's page-header pair (`featured-images.php:96` / `:114`), live
	//     only where the Blog module is off: when it is on it removes both of them
	//     itself, unconditionally, in `generate_blog_setup()` at wp:50 (GP Premium
	//     2.5.6).
	// Only one path is live per site and which one depends on module state, which
	// this plugin cannot see. Reading a single path is the failure B8 was written
	// for on the suppression side, one level over.
	//
	// Off singular the answer is a constant. GP's own singular slot does not exist
	// there — the Blog module adds its callback on `is_singular()` (B2/V20's
	// original observation) and the theme pair renders the page-header image for a
	// singular post — so hook presence off singular says nothing about a slot that
	// is not part of the page. Item images inside loop cards are a different,
	// item-level surface and out of remit (same cut as item titles, V30).
	//
	// NESTED INSIDE `featured_image`, by mechanism rather than by a guard. This
	// plugin removes all five callbacks at wp:60 when `_generate-disable-post-image`
	// is set (class-disable-elements.php, B8), and the Detector first resolves
	// later than that — so "post setting disabled, slot active" is unreachable on a
	// real request. Documented, not defended against: adding a guard here would
	// duplicate a relationship the suppression already enforces, and the fake
	// environment can construct the unreachable combination because it has no
	// suppression at all.
	//
	// Config-based, NOT render-based (V7), and the name says "slot active" rather
	// than "rendered" for that reason: it never consults has_post_thumbnail(). On a
	// thumbnail-less post GP's callbacks are still attached and the rule still
	// reports active, so a fallback image drawn by the author's own template is
	// not conditioned away.
	// -----------------------------------------------------------------------

	private static function is_featured_image_slot_active() {
		if ( ! self::env()->is_singular() ) {
			return false;
		}

		// Blog-module path first: when that module is active it is the only live
		// path, having removed the theme pair itself.
		foreach ( array(
			'generate_after_entry_header', // below-title
			'generate_before_content',     // inside-content
			'generate_after_header',       // above-content
		) as $hook ) {
			if ( self::env()->has_hook( $hook, 'generate_blog_single_featured_image' ) ) {
				return true;
			}
		}

		// Theme page-header path — the sites without the Blog module.
		return self::env()->has_hook( 'generate_after_header', 'generate_featured_page_header' )
			|| self::env()->has_hook( 'generate_before_content', 'generate_featured_page_header_inside_single' );
	}

	// -----------------------------------------------------------------------
	// Secondary nav — config-replay both layers (T17, closes the V32 gap)
	//
	// There is no readable hook signal at all here: GP's Layout Element disables
	// the location with an ARRAY callback on `has_nav_menu`
	// (`GeneratePress_Site_Layout::after_setup()`, GP Premium 2.5.6) and this
	// plugin's own suppression uses a named function on the same filter —
	// neither is what has_hook() would look for,
	// and a location-blind probe cannot tell "secondary unassigned" from
	// "secondary disabled" anyway. Config-replay sidesteps the question: it
	// reads what was configured, never what the filter stack looks like.
	//
	// Note the Layout Element key is *_navigation, not the *-nav of the metabox
	// key — they are not the same string with a different separator
	// (`GeneratePress_Site_Layout::__construct()` reads the former and
	// `generate_disable_elements()` reads the latter, GP Premium 2.5.6).
	//
	// No is_singular() gate on the replay branch: GP adds the filter without one
	// (`GeneratePress_Site_Layout::after_setup()`, GP Premium 2.5.6), so a
	// Layout Element disables the secondary nav on archives too. Same asymmetry
	// as featured image (V22). The metabox layer
	// stays singular-only through post_metabox_disables() (V3).
	// -----------------------------------------------------------------------

	private static function is_secondary_nav_disabled() {
		if ( self::module_metabox_disables( '_generate-disable-secondary-nav' ) ) {
			return true;
		}

		return self::layout_element_disables( '_generate_disable_secondary_navigation' );
	}

	// -----------------------------------------------------------------------
	// Sidebar — GP's own resolver folds all layers; one guarded call
	// -----------------------------------------------------------------------

	private static function get_sidebar_layout() {
		return self::env()->sidebar_layout();
	}

	// -----------------------------------------------------------------------
	// Post-metabox helper: singular-only read from the queried object (V3)
	// -----------------------------------------------------------------------

	/**
	 * Returns true if the queried post's Disable-Elements metabox sets $meta_key.
	 * Off-singular the metabox layer contributes nothing (V3).
	 *
	 * @param string $meta_key e.g. '_generate-disable-header'
	 * @return bool
	 */
	private static function post_metabox_disables( $meta_key ) {
		if ( ! self::env()->is_singular() ) {
			return false;
		}

		return (bool) self::env()->post_meta( self::env()->queried_object_id(), $meta_key );
	}

	/**
	 * post_metabox_disables() for a key GP Premium's Disable Elements module owns.
	 *
	 * The meta outlives the module, and GP acts on it only while the module is
	 * loaded, so a stale toggle on a site that switched the module off must read
	 * as nothing (V35). Not for `_generate-disable-headline`: the theme reads that
	 * one itself, module or not.
	 *
	 * @param string $meta_key e.g. '_generate-disable-header'
	 * @return bool
	 */
	private static function module_metabox_disables( $meta_key ) {
		return self::env()->disable_elements_module_active() && self::post_metabox_disables( $meta_key );
	}

	// -----------------------------------------------------------------------
	// Config-replay helper: query Layout Elements, test conditions, check meta
	// -----------------------------------------------------------------------

	/**
	 * Returns true if any active Layout Element sets $disable_meta_key to a truthy value.
	 *
	 * "Active" = its display conditions pass for the current page (V4: all three
	 * condition meta keys passed to show_data() to avoid false positives on excluded pages).
	 *
	 * @param string $disable_meta_key e.g. '_generate_disable_site_header'
	 * @return bool
	 */
	private static function layout_element_disables( $disable_meta_key ) {
		$env = self::env();

		if ( ! $env->can_replay_conditions() ) {
			return false;
		}

		$layout_posts = $env->layout_element_ids( $disable_meta_key );

		if ( empty( $layout_posts ) ) {
			return false;
		}

		foreach ( $layout_posts as $element_id ) {
			if ( ! $env->post_meta( $element_id, $disable_meta_key ) ) {
				continue;
			}

			// Pass all three condition meta to conditions_pass() (V4).
			// Normalize: post_meta returns '' when unset; show_data expects array-of-arrays (V23).
			$display  = $env->post_meta( $element_id, '_generate_element_display_conditions' ) ?: array();
			$exclude  = $env->post_meta( $element_id, '_generate_element_exclude_conditions' ) ?: array();
			$users    = $env->post_meta( $element_id, '_generate_element_user_conditions' ) ?: array();

			if ( $env->conditions_pass( $display, $exclude, $users ) ) {
				return true;
			}
		}

		return false;
	}

	/** Reset memoized states — test seam (pairs with set_environment), not for production use. */
	public static function reset_cache() {
		self::$cache = null;
	}
}
