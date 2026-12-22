<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * One-time upgrade: the seven disable-toggle rules were renamed from "<x>_active"
 * to "<x>_enabled", and the old slugs are persisted inside saved GB Pro conditions.
 * This rewrites them in place the first time the plugin loads after the update.
 *
 * shortcut: a one-time routine, delete it (this file, its require in the plugin
 * bootstrap, and the `bws_glc_enabled_slugs_migrated` option) in the release after
 * the one that introduced it. docs/future-work.md tracks the removal.
 */

add_action( 'init', 'bws_glc_upgrade_enabled_slugs', 99 );

/**
 * Old rule slug => new rule slug, for the seven disable-toggle rules.
 *
 * The slot rule and the three sidebar rules keep "_active" and are not listed.
 *
 * @since Unreleased
 * @return array
 */
function bws_glc_enabled_slug_map() {
	return array(
		'header_active'         => 'header_enabled',
		'footer_active'         => 'footer_enabled',
		'primary_nav_active'    => 'primary_nav_enabled',
		'secondary_nav_active'  => 'secondary_nav_enabled',
		'top_bar_active'        => 'top_bar_enabled',
		'featured_image_active' => 'featured_image_enabled',
		'content_title_active'  => 'content_title_enabled',
	);
}

/**
 * Rewrite the old rule slugs inside one decoded GB Pro conditions structure.
 *
 * Pure: touches only entries of type `gp_theme_element`, changes only `rule`,
 * and returns anything else (including a non-array) as it came in. Applying it
 * to its own output changes nothing.
 *
 * @param mixed $conditions Decoded `_gb_conditions` value (logic + groups of conditions).
 * @since Unreleased
 * @return mixed The same structure with old slugs replaced.
 */
function bws_glc_migrate_enabled_slugs( $conditions ) {
	if ( ! is_array( $conditions ) || ! isset( $conditions['groups'] ) || ! is_array( $conditions['groups'] ) ) {
		return $conditions;
	}

	$map = bws_glc_enabled_slug_map();

	foreach ( $conditions['groups'] as $g => $group ) {
		if ( ! is_array( $group ) || ! isset( $group['conditions'] ) || ! is_array( $group['conditions'] ) ) {
			continue;
		}

		foreach ( $group['conditions'] as $c => $entry ) {
			if (
				is_array( $entry )
				&& isset( $entry['type'], $entry['rule'] )
				&& 'gp_theme_element' === $entry['type']
				&& isset( $map[ $entry['rule'] ] )
			) {
				$conditions['groups'][ $g ]['conditions'][ $c ]['rule'] = $map[ $entry['rule'] ];
			}
		}
	}

	return $conditions;
}

/**
 * Run the rewrite over every saved GB Pro condition, once per site.
 *
 * Waits (flag unset) while GB Pro's condition post type is absent, so a site that
 * adds GB Pro later is still migrated. Writes only the posts it changed, through
 * the registered meta path so GB Pro's own sanitizer runs. A failed write leaves the
 * flag unset, so the next request retries.
 *
 * @since Unreleased
 * @return void
 */
function bws_glc_upgrade_enabled_slugs() {
	$flag = 'bws_glc_enabled_slugs_migrated';

	if ( get_option( $flag ) || ! post_type_exists( 'gblocks_condition' ) ) {
		return;
	}

	$rewritten = 0;
	$failed    = 0;
	$ids       = get_posts(
		array(
			'post_type'              => 'gblocks_condition',
			'post_status'            => array_values( get_post_stati() ),
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);

	foreach ( $ids as $id ) {
		$old = get_post_meta( $id, '_gb_conditions', true );
		$new = bws_glc_migrate_enabled_slugs( $old );

		if ( $new !== $old ) {
			// False means the write failed: leave the flag unset so the next request retries.
			if ( update_post_meta( $id, '_gb_conditions', wp_slash( $new ) ) ) {
				++$rewritten;
			} else {
				++$failed;
			}
		}
	}

	if ( ! $failed ) {
		update_option( $flag, 1 );
	}

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( sprintf( 'GP Layout Conditions: rewrote %d saved condition(s) to the Enabled rule slugs; %d write(s) failed.', $rewritten, $failed ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
