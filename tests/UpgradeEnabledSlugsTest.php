<?php
use PHPUnit\Framework\TestCase;

/**
 * The one-time slug rewrite for the seven disable-toggle rules ("_active" to
 * "_enabled"), tested through its pure mapping function. The database loop is
 * checked against real GB Pro storage by tools/fixtures/layout-conditions/verify.php.
 */
class UpgradeEnabledSlugsTest extends TestCase {

	private static function condition( string $type, string $rule, string $operator = 'is' ): array {
		return array(
			'type'     => $type,
			'rule'     => $rule,
			'operator' => $operator,
			'value'    => '',
		);
	}

	private static function wrap( array ...$groups ): array {
		$out = array( 'logic' => 'OR', 'groups' => array() );
		foreach ( $groups as $conditions ) {
			$out['groups'][] = array( 'logic' => 'AND', 'conditions' => $conditions );
		}
		return $out;
	}

	public function test_all_seven_slugs_map(): void {
		$pairs = array(
			'header_active'         => 'header_enabled',
			'footer_active'         => 'footer_enabled',
			'primary_nav_active'    => 'primary_nav_enabled',
			'secondary_nav_active'  => 'secondary_nav_enabled',
			'top_bar_active'        => 'top_bar_enabled',
			'featured_image_active' => 'featured_image_enabled',
			'content_title_active'  => 'content_title_enabled',
		);

		foreach ( $pairs as $old => $new ) {
			$result = bws_glc_migrate_enabled_slugs( self::wrap( array( self::condition( 'gp_theme_element', $old, 'is_not' ) ) ) );

			$this->assertSame(
				self::wrap( array( self::condition( 'gp_theme_element', $new, 'is_not' ) ) ),
				$result,
				"$old maps to $new and nothing else in the entry changes"
			);
		}
	}

	public function test_every_new_slug_is_a_live_rule(): void {
		$rules = array_keys( ( new BWS_GP_Theme_Element_Condition() )->get_rules() );

		foreach ( bws_glc_enabled_slug_map() as $new ) {
			$this->assertContains( $new, $rules, "$new must be a rule the condition registers" );
		}
	}

	public function test_other_types_are_left_alone(): void {
		$input = self::wrap( array( self::condition( 'some_other_type', 'header_active' ), self::condition( 'gp_theme_sidebar', 'header_active' ) ) );

		$this->assertSame( $input, bws_glc_migrate_enabled_slugs( $input ) );
	}

	public function test_slot_sidebar_and_unknown_slugs_are_left_alone(): void {
		$input = self::wrap(
			array(
				self::condition( 'gp_theme_element', 'featured_image_slot_active' ),
				self::condition( 'gp_theme_element', 'left_sidebar_active' ),
				self::condition( 'gp_theme_element', 'something_unknown' ),
			)
		);

		$this->assertSame( $input, bws_glc_migrate_enabled_slugs( $input ) );
	}

	public function test_every_group_is_visited(): void {
		$input = self::wrap(
			array( self::condition( 'gp_theme_element', 'header_active' ), self::condition( 'gp_theme_element', 'footer_active' ) ),
			array( self::condition( 'gp_theme_element', 'top_bar_active' ) )
		);

		$this->assertSame(
			self::wrap(
				array( self::condition( 'gp_theme_element', 'header_enabled' ), self::condition( 'gp_theme_element', 'footer_enabled' ) ),
				array( self::condition( 'gp_theme_element', 'top_bar_enabled' ) )
			),
			bws_glc_migrate_enabled_slugs( $input )
		);
	}

	public function test_running_twice_changes_nothing(): void {
		$once = bws_glc_migrate_enabled_slugs( self::wrap( array( self::condition( 'gp_theme_element', 'content_title_active' ) ) ) );

		$this->assertSame( $once, bws_glc_migrate_enabled_slugs( $once ) );
	}

	public function test_malformed_input_is_returned_as_is(): void {
		$this->assertSame( '', bws_glc_migrate_enabled_slugs( '' ) );
		$this->assertSame( array(), bws_glc_migrate_enabled_slugs( array() ) );

		$odd = array( 'logic' => 'OR', 'groups' => array( 'not-a-group', array( 'conditions' => array( 'not-a-condition' ) ) ) );
		$this->assertSame( $odd, bws_glc_migrate_enabled_slugs( $odd ) );
	}
}
