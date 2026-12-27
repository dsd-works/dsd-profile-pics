<?php
/**
 * Removes the plugin's data, only on sites that asked for it in the settings.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans the current site.
 */
function uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'dsdw_avatar_settings' );

	wp_clear_scheduled_hook( 'dsdw_avatar_draw_monograms' );

	if ( ! is_array( $settings ) || empty( $settings['cleanup'] ) ) {
		return;
	}

	$photos = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once, on uninstall.
			'meta_key'    => '_dsdw_avatar_owner',
		)
	);

	foreach ( $photos as $photo ) {
		wp_delete_attachment( $photo, true );
	}

	$folder = wp_upload_dir( null, false )['basedir'] . '/dsd-works-avatars';

	if ( is_dir( $folder ) ) {
		foreach ( (array) scandir( $folder ) as $file ) {
			if ( preg_match( '/^(photo|monogram)-[a-z0-9]+(-\d+x\d+)?\.(jpe?g|png|webp|avif)$/D', (string) $file ) ) {
				wp_delete_file( $folder . '/' . $file );
			}
		}

		// Leaves the folder in place if someone else put files in it.
		if ( 2 === count( (array) scandir( $folder ) ) ) {
			rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- An empty folder this plugin made.
		}
	}

	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'dsdw_avatar', '', true );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'dsdw_avatar_auto', '', true );
	delete_option( 'dsdw_avatar_drawn' );
	delete_option( 'dsdw_avatar_settings' );
}

/**
 * Cleans every site this plugin could have run on.
 */
function uninstall(): void {
	if ( ! is_multisite() ) {
		uninstall_site();
		return;
	}

	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $site_id ) {
		switch_to_blog( $site_id );
		uninstall_site();
		restore_current_blog();
	}
}

uninstall();
