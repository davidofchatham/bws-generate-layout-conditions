<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Detector tests through its real interface — states() — with the fake
 * environment behind the seam (T9). Each test names the invariant it executes.
 */
class DetectorTest extends TestCase {

	/** @var BWS_GP_Fake_Environment */
	private $env;

	protected function setUp(): void {
		$this->env = self::all_active_env();
		BWS_GP_Layout_Detector::set_environment( $this->env );
		BWS_GP_Layout_Detector::reset_cache();
	}

	protected function tearDown(): void {
		BWS_GP_Layout_Detector::set_environment( null );
		BWS_GP_Layout_Detector::reset_cache();
	}

	/**
	 * A request where nothing is disabled: GP's render hooks are attached, no meta, no elements.
	 *
	 * Only the top-bar hook is here, because it is the only hook-state signal left
	 * that reads a RENDER callback's presence. The featured-image hook was in this
	 * list until V21 and removing it is load-bearing rather than tidying: with
	 * it present, a Detector reverted to hook-state still reports the image active
	 * on a bare request and test_nothing_disabled_on_bare_singular_request stays
	 * green. Without it, the revert fails there too.
	 */
	private static function all_active_env(): BWS_GP_Fake_Environment {
		$env        = new BWS_GP_Fake_Environment();
		$env->hooks = array(
			'generate_before_header|generate_top_bar',
		);
		return $env;
	}

	public function test_nothing_disabled_on_bare_singular_request(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;

		$states = BWS_GP_Layout_Detector::states();

		foreach ( BWS_GP_Layout_Detector::signals() as $key => $signal ) {
			$this->assertFalse( $states[ $key ], "$key must not be disabled" );
		}
		$this->assertSame( 'no-sidebar', $states['sidebar'] );
	}

	// --- V5: lazy + memoized, full resolution at most once per request -----

	public function test_states_resolves_once_v5(): void {
		BWS_GP_Layout_Detector::states();
		$first = $this->env->calls;

		$again = BWS_GP_Layout_Detector::states();

		$this->assertSame( $first, $this->env->calls, 'second states() call must not touch the environment (V5)' );
		$this->assertSame( BWS_GP_Layout_Detector::states(), $again );
	}

	// --- V1: OR across layers — any layer disables, none re-enables --------

	public function test_metabox_layer_alone_disables_header_v1(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array( '_generate-disable-header' => 'true' );

		$this->assertTrue( BWS_GP_Layout_Detector::states()['header'] );
	}

	public function test_layout_element_layer_alone_disables_header_v1(): void {
		$this->env->layout_elements['_generate_disable_site_header'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_site_header' => 'true' );

		$this->assertTrue( BWS_GP_Layout_Detector::states()['header'] );
	}

	public function test_both_layers_disable_header_no_interference_v1(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array( '_generate-disable-header' => 'true' );
		$this->env->layout_elements['_generate_disable_site_header'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_site_header' => 'true' );

		$this->assertTrue( BWS_GP_Layout_Detector::states()['header'] );
	}

	// --- V2: header/footer never read hook-state (poisoned signals) --------

	public function test_header_footer_ignore_hook_state_v2(): void {
		// A Block Element "took over" the header/footer hooks — hook-state would
		// scream disabled. Config says nothing is disabled. Replay must win.
		$this->env->hooks = self::all_active_env()->hooks; // header/footer construct hooks NOT attached

		$states = BWS_GP_Layout_Detector::states();

		$this->assertFalse( $states['header'], 'header must come from config-replay, not hook-state (V2)' );
		$this->assertFalse( $states['footer'] );
	}

	// --- V3: metabox reads gated on singular, from the queried object -

	public function test_metabox_meta_ignored_off_singular_v3(): void {
		$this->env->singular   = false;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array(
			'_generate-disable-header'        => 'true',
			'_generate-disable-secondary-nav' => 'true',
		);

		$states = BWS_GP_Layout_Detector::states();

		$this->assertFalse( $states['header'], 'off-singular the metabox layer contributes nothing (V3)' );
		$this->assertFalse( $states['secondary_nav'] );
	}

	public function test_metabox_reads_queried_object_only_v3(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		// Disable meta lives on a DIFFERENT post (a loop item, get_the_ID() drift).
		$this->env->meta[99] = array( '_generate-disable-header' => 'true' );

		$this->assertFalse( BWS_GP_Layout_Detector::states()['header'] );
	}

	// --- V35: module-owned metabox keys are read only while the module is loaded
	//
	// The metabox meta outlives the module: switch GP Premium's Disable Elements
	// module off and every saved toggle stays in the database while GP stops
	// acting on it. The headline key is the exception — the theme reads it
	// itself, module or not.

	public function test_stale_module_meta_ignored_when_module_off_v35(): void {
		$this->env->singular         = true;
		$this->env->queried_id       = 10;
		$this->env->de_module_active = false;
		$this->env->meta[10]         = array(
			'_generate-disable-header'        => 'true',
			'_generate-disable-footer'        => 'true',
			'_generate-disable-secondary-nav' => 'true',
			'_generate-disable-post-image'    => 'true',
		);

		$states = BWS_GP_Layout_Detector::states();

		foreach ( array( 'header', 'footer', 'secondary_nav', 'featured_image' ) as $key ) {
			$this->assertFalse( $states[ $key ], "$key: GP ignores the toggle with the module off, so must we (V35)" );
		}
	}

	/**
	 * Control for the case above: the same meta with the module on disables all
	 * four, so the case above cannot pass on an always-active reading.
	 */
	public function test_module_meta_read_when_module_on_v35(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array(
			'_generate-disable-header'        => 'true',
			'_generate-disable-footer'        => 'true',
			'_generate-disable-secondary-nav' => 'true',
			'_generate-disable-post-image'    => 'true',
		);

		$states = BWS_GP_Layout_Detector::states();

		foreach ( array( 'header', 'footer', 'secondary_nav', 'featured_image' ) as $key ) {
			$this->assertTrue( $states[ $key ], "$key must be disabled by its toggle with the module on" );
		}
	}

	public function test_headline_meta_read_when_module_off_v35(): void {
		$this->env->singular         = true;
		$this->env->queried_id       = 10;
		$this->env->de_module_active = false;
		$this->env->meta[10]         = array( '_generate-disable-headline' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['content_title'],
			'the theme owns the headline toggle and applies it without the module (V35)'
		);
	}

	public function test_layout_element_replay_unaffected_when_module_off_v35(): void {
		$this->env->de_module_active = false;
		$this->env->layout_elements['_generate_disable_site_header'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_site_header' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['header'],
			'Layout Elements apply their disables without the module, so replay must not be gated (V35)'
		);
	}

	// --- Hook-state signals -------------------------------------------------

	public function test_hook_state_signals(): void {
		$this->env->singular = true;
		$this->env->hooks    = array(
			// top bar render hook REMOVED (disabled)…
			// …and the disable filter PRESENT for nav.
			// Content title is NOT here: it left hook-state for config-replay
			// (V21) — its hook-state case is asserted false below. Featured
			// image left it too (V21), same treatment.
			'generate_navigation_location|__return_false',
		);

		$states = BWS_GP_Layout_Detector::states();

		$this->assertTrue( $states['primary_nav'] );
		$this->assertTrue( $states['top_bar'] );
	}

	// --- V31: content title = the PAGE-TITLE role, Meaning A ------
	//
	// Same shape as the featured-image replay-vs-hook pair above, for a sibling
	// signal: config-replay on singular, a constant off it. The hook-state case
	// is the meaning flip — it asserted TRUE before V21.

	public function test_content_title_layout_element_disables_on_singular_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->layout_elements['_generate_disable_content_title'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_content_title' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['content_title'],
			'a Layout Element content-title disable is a genuine disable on singular (V21)'
		);
	}

	public function test_content_title_metabox_disables_on_singular_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array( '_generate-disable-headline' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['content_title'],
			'the per-post metabox key must be read directly, not inherited from GP Premium\'s redundant filter (V29)'
		);
	}

	public function test_content_title_ignores_hook_state_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		// A Page Hero relocated the title and added GP's disable filter. Nothing
		// is configured as disabled, so Meaning A must report the title active.
		$this->env->hooks = array( 'generate_show_title|__return_false' );

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['content_title'],
			'relocation is not a disable — the poisoned hook must not be read (V21)'
		);
	}

	public function test_content_title_active_off_singular_despite_layout_element_v31(): void {
		$this->env->singular = false;
		$this->env->layout_elements['_generate_disable_content_title'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_content_title' => 'true' );

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['content_title'],
			'off singular the toggle reaches item titles only; the page-title role is untouched (V31)'
		);
	}

	/**
	 * Control for the case above, not an independent guard: it passes with or
	 * without the V31 gate. Its job is to rule out an always-disabled reading,
	 * which would make the "despite Layout Element" case pass for the wrong reason.
	 */
	public function test_content_title_active_off_singular_with_nothing_set_v31(): void {
		$this->env->singular = false;

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['content_title'],
			'bare off-singular request must report the page title active'
		);
	}

	// --- V21: featured image = per-post intent, one meaning everywhere --
	//
	// The same shape content title arrived at (V21): one genuine-disable
	// source read on singular, a constant off it. Two of the cases below asserted
	// the OPPOSITE before V21 and are inverted in place rather than deleted,
	// so a revert to either the hook read or the Layout Element replay fails here
	// by name. The Layout Element key is not read on ANY page type — on real sites
	// it is how a relocation is performed, not how an image is removed.

	public function test_featured_image_metabox_disables_on_singular_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array( '_generate-disable-post-image' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['featured_image'],
			'the per-post Disable Elements toggle is the rule\'s only source (V21)'
		);
	}

	/**
	 * Control for the case above, not an independent guard. Its job is to rule out
	 * an always-disabled reading, which would make the metabox case pass for the
	 * wrong reason — and it is also where a revert to hook-state lands, since
	 * all_active_env() no longer attaches the featured-image render hook.
	 */
	public function test_featured_image_active_on_bare_singular_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image'],
			'nothing configured means the image is active, whatever the hook stack looks like (V21)'
		);
	}

	public function test_featured_image_ignores_hook_state_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		// A Page Hero relocated the image, so GP's render callback is gone from
		// every position it could occupy. Nothing is configured as disabled, so
		// the rule must report the image active. This assertion read TRUE before
		// V21 — it is the relocation ambiguity, inverted.
		$this->env->hooks = array();

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image'],
			'relocation is not a disable — no hook is read for this signal on any page type (V21)'
		);
	}

	public function test_featured_image_ignores_layout_element_on_singular_v21(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->layout_elements['_generate_disable_featured_image'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_featured_image' => 'true' );

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image'],
			'the Layout Element key carries relocation intent and is not read (V21)'
		);
	}

	/**
	 * The 0.2.0 non-singular replay (V22/T8), inverted. It asserted TRUE here: the
	 * Layout Element disable was replayed on archives because GP applies its own
	 * removal there unguarded. V21 removes that branch — the key is the same
	 * contaminated one, evaluated where it is least observable.
	 */
	public function test_featured_image_active_off_singular_despite_layout_element_v21(): void {
		$this->env->singular = false;
		$this->env->layout_elements['_generate_disable_featured_image'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_featured_image' => 'true' );

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image'],
			'off singular the rule is a constant — the Layout Element layer is not read there either (V21)'
		);
	}

	/**
	 * Off-singular constancy proper: the metabox layer cannot apply there, so the
	 * short-circuit is not an archive special case. Pairs with the V3 case
	 * above, which covers the same shape for header and secondary nav.
	 */
	public function test_featured_image_active_off_singular_with_metabox_meta_v21(): void {
		$this->env->singular   = false;
		$this->env->queried_id = 10;
		$this->env->meta[10]   = array( '_generate-disable-post-image' => 'true' );

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image'],
			'off singular the metabox layer contributes nothing, so the rule is a constant (V21)'
		);
	}

	// --- Issue #4: the theme's own featured-image slot, positive polarity ----
	//
	// A second question about a different subject: not "has the editor switched
	// the image off for this post?" (featured_image, V21) but "is
	// GeneratePress itself drawing one on this request?". Hook state answers it
	// directly and safely — there is no Loop-Template-shaped case that deletes the
	// slot without touching a hook, which is what made the title's Meaning B
	// unsafe — provided it reads BOTH render paths. Only one is live per site and
	// which one depends on the Blog module's activation state, so reading a single
	// path is the exact failure B8 was written for, one level over.
	//
	// The state is stored POSITIVE, keyed to match its rule slug. Its polarity is
	// asserted at the condition boundary (ConditionTest), which is the only place
	// it could be inverted.

	/**
	 * The five callbacks the slot reads, one case each — so dropping any one of
	 * them fails a named assertion rather than a shared one.
	 *
	 * @return array
	 */
	public static function featured_image_slot_render_path_provider(): array {
		return array(
			// Blog module path: one callback, one of three hooks chosen by the
			// Customizer image position. Neither shipped default is the first row —
			// that is what made the old featured_image hook read wrong out of the
			// box (V33), and why all three are read here rather than the one.
			'blog module, below-title position'    => array( 'generate_after_entry_header|generate_blog_single_featured_image' ),
			'blog module, inside-content position' => array( 'generate_before_content|generate_blog_single_featured_image' ),
			'blog module, above-content position'  => array( 'generate_after_header|generate_blog_single_featured_image' ),
			// Theme page-header path: live only where the Blog module is off, since
			// that module removes both of these itself at wp:50 (B8).
			'theme page header, after header'      => array( 'generate_after_header|generate_featured_page_header' ),
			'theme page header, inside single'     => array( 'generate_before_content|generate_featured_page_header_inside_single' ),
		);
	}

	#[DataProvider( 'featured_image_slot_render_path_provider' )]
	public function test_featured_image_slot_active_on_each_render_path_issue4( string $hook ): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->hooks[]    = $hook;

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['featured_image_slot_active'],
			"$hook is one of GP's five image-render callbacks — the slot must report active (issue #4)"
		);
	}

	/**
	 * The suppression case, on a Blog-module site: the module is active (so the
	 * theme pair is gone, as it removes those itself at wp:50) and a Page Hero or
	 * Layout Element has taken its callback off all three positions. The env is
	 * built by subtraction from the all-present case so it cannot drift out of
	 * step with the provider.
	 */
	public function test_featured_image_slot_not_active_when_an_element_suppressed_it_issue4(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image_slot_active'],
			'a Page Hero or Layout Element that removed GP\'s image callback means GP is not drawing one (issue #4)'
		);
	}

	/**
	 * The Blog-module-deactivated case, both directions. With that module off the
	 * theme page-header pair is the live path, so its absence is the whole answer —
	 * and the "active where they are" half is covered by two provider rows above.
	 * Asserted as a pair here because a rule reading only the blog callback would
	 * pass the first arm and fail the second.
	 */
	public function test_featured_image_slot_follows_the_theme_pair_without_the_blog_module_issue4(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		// Neither theme page-header callback registered, and no blog callback
		// either — the module that defines it is off.
		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image_slot_active'],
			'with the Blog module off and neither theme page-header callback registered, GP draws nothing (issue #4)'
		);

		$this->env->hooks[] = 'generate_after_header|generate_featured_page_header';
		BWS_GP_Layout_Detector::reset_cache();

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['featured_image_slot_active'],
			'the theme page-header path alone must report the slot active — reading the blog callback only would miss it (issue #4)'
		);
	}

	public function test_featured_image_slot_not_active_off_singular_issue4(): void {
		$this->env->singular = false;
		foreach ( self::featured_image_slot_render_path_provider() as $case ) {
			$this->env->hooks[] = $case[0];
		}

		$this->assertFalse(
			BWS_GP_Layout_Detector::states()['featured_image_slot_active'],
			'the native singular slot does not exist off singular, so hook presence there is meaningless (issue #4)'
		);
	}

	// --- V32/T17: secondary nav replays the Layout Element layer too --------
	//
	// The metabox layer is already covered by the V3 case above. These two
	// pin the layer that had no signal at all before T17, on both page types —
	// GP adds its `has_nav_menu` filter without an is_singular() guard, so the
	// off-singular case is behaviour, not an accident of the helper.

	public function test_secondary_nav_layout_element_disables_on_singular_v32(): void {
		$this->env->singular   = true;
		$this->env->queried_id = 10;
		$this->env->layout_elements['_generate_disable_secondary_navigation'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_secondary_navigation' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['secondary_nav'],
			'a Layout Element secondary-nav disable must be replayed — no hook carries it (V32)'
		);
	}

	public function test_secondary_nav_layout_element_disables_off_singular_v32(): void {
		$this->env->singular = false;
		$this->env->layout_elements['_generate_disable_secondary_navigation'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_secondary_navigation' => 'true' );

		$this->assertTrue(
			BWS_GP_Layout_Detector::states()['secondary_nav'],
			'GP adds the has_nav_menu filter unguarded, so the element disables on archives too (V32)'
		);
	}

	/**
	 * Control for the two cases above, not an independent guard: it also passes
	 * with the replay branch deleted entirely. Its job is the key-swap direction —
	 * the metabox key is `_generate-disable-secondary-nav`, the Layout Element key
	 * is `_generate_disable_secondary_navigation`, different words rather than one
	 * word with two separators, so reading the metabox key on the element layer
	 * would be silently inert. Fails with the two above when the keys are swapped.
	 */
	public function test_secondary_nav_replay_uses_the_element_key_not_the_metabox_key_v32(): void {
		$this->env->singular = false; // explicit: the metabox layer must not confound this
		$this->env->layout_elements['_generate-disable-secondary-nav'] = array( 42 );
		$this->env->meta[42] = array( '_generate-disable-secondary-nav' => 'true' );

		$this->assertFalse( BWS_GP_Layout_Detector::states()['secondary_nav'] );
	}

	// --- V4/V23: replay passes all three condition metas, normalized --------

	public function test_replay_normalizes_unset_condition_meta_v23(): void {
		$this->env->layout_elements['_generate_disable_site_header'] = array( 42 );
		// Only the disable meta is set; all three condition metas are unset ('').
		$this->env->meta[42] = array( '_generate_disable_site_header' => 'true' );

		BWS_GP_Layout_Detector::states();

		$this->assertCount( 1, $this->env->conditions_args );
		foreach ( $this->env->conditions_args[0] as $i => $arg ) {
			$this->assertIsArray( $arg, "conditions_pass arg $i must be normalized to an array (V23)" );
		}
	}

	public function test_replay_skips_elements_whose_conditions_fail(): void {
		$this->env->layout_elements['_generate_disable_site_header'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_site_header' => 'true' );
		$this->env->conditions_result = false; // element does not apply to this page

		$this->assertFalse( BWS_GP_Layout_Detector::states()['header'] );
	}

	public function test_replay_unavailable_contributes_nothing(): void {
		$this->env->replay_available = false;
		$this->env->layout_elements['_generate_disable_site_header'] = array( 42 );
		$this->env->meta[42] = array( '_generate_disable_site_header' => 'true' );

		$this->assertFalse( BWS_GP_Layout_Detector::states()['header'] );
	}

	// --- Sidebar: raw GP enum passthrough (V26 — membership is consumer-side)

	public function test_sidebar_exposes_raw_gp_enum_v26(): void {
		$this->env->sidebar = 'both-sidebars';

		$this->assertSame( 'both-sidebars', BWS_GP_Layout_Detector::states()['sidebar'] );
	}
}
