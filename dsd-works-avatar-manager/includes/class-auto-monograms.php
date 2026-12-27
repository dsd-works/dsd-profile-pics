<?php
/**
 * Monograms for the site default.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

defined( 'ABSPATH' ) || exit;

/**
 * Draws a monogram for every user ahead of time while the site default is "monogram".
 * Pages that show avatars only ever read the finished files.
 */
final class Auto_Monograms {

	const CRON  = 'dsdw_avatar_draw_monograms';
	const BATCH = 25;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( self::CRON, array( self::class, 'run' ) );
		add_action( 'admin_init', array( self::class, 'maybe_schedule' ) );
		add_action( 'user_register', array( self::class, 'user_changed' ) );
		add_action( 'add_user_to_blog', array( self::class, 'user_changed' ) );
		add_action( 'profile_update', array( self::class, 'user_changed' ) );
		add_action( 'add_option_' . Settings::OPTION, array( self::class, 'schedule' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'schedule' ) );
	}

	/**
	 * Whether monograms are needed and possible.
	 */
	private static function active(): bool {
		return 'monogram' === Settings::all()['default'] && Monogram::available();
	}

	/**
	 * Starts drawing for users who have no monogram yet.
	 */
	public static function schedule(): void {
		delete_option( 'dsdw_avatar_drawn' );

		if ( self::active() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time(), self::CRON );
		}
	}

	/**
	 * Covers sites that the activation hook does not reach, such as those of a network.
	 */
	public static function maybe_schedule(): void {
		if ( ! get_option( 'dsdw_avatar_drawn' ) && self::active() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time(), self::CRON );
		}
	}

	/**
	 * Stops drawing. Runs on deactivation.
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated for a network.
	 */
	public static function unschedule( $network_wide = false ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			wp_clear_scheduled_hook( self::CRON );
			return;
		}

		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( $site_id );
			wp_clear_scheduled_hook( self::CRON );
			restore_current_blog();
		}
	}

	/**
	 * Draws one batch and books the next.
	 */
	public static function run(): void {
		global $wpdb;

		if ( ! self::active() ) {
			return;
		}

		$ids = get_users(
			array(
				'fields'       => 'ID',
				'number'       => self::BATCH,
				'orderby'      => 'ID',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Background job, one small batch at a time.
				'meta_key'     => $wpdb->get_blog_prefix() . Store::AUTO_OPTION,
				'meta_compare' => 'NOT EXISTS',
			)
		);

		foreach ( $ids as $id ) {
			if ( ! self::refresh( (int) $id ) ) {
				// The uploads folder is not writable. Try again later instead of in a loop.
				wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::CRON );
				return;
			}
		}

		if ( count( $ids ) === self::BATCH ) {
			wp_schedule_single_event( time() + 10, self::CRON );
		} else {
			update_option( 'dsdw_avatar_drawn', 1 );
		}
	}

	/**
	 * Keeps the monogram of a new or renamed user current.
	 *
	 * @param int $user_id User ID.
	 */
	public static function user_changed( $user_id ): void {
		self::refresh( (int) $user_id );
	}

	/**
	 * Draws a user's monogram if their initials changed. Returns false when it could not be written.
	 *
	 * @param int $user_id User ID.
	 */
	public static function refresh( int $user_id ): bool {
		$user = get_userdata( $user_id );

		if ( ! $user || ! self::active() ) {
			return true;
		}

		$initials = Monogram::from_user( $user );
		$old      = get_user_option( Store::AUTO_OPTION, $user_id );
		$old      = is_array( $old ) ? $old : null;

		if ( $old && $old['initials'] === $initials ) {
			return true;
		}

		$files = array();

		if ( '' !== $initials ) {
			$files = Monogram::render( array( 'initials' => $initials ) + Monogram::look( $user_id ) );

			if ( is_wp_error( $files ) ) {
				return false;
			}
		}

		// Names without drawable initials are recorded too, so that they are not tried again.
		update_user_option(
			$user_id,
			Store::AUTO_OPTION,
			array(
				'initials' => $initials,
				'files'    => $files,
			)
		);
		Resolver::flush();

		if ( $old ) {
			Store::delete_files( (array) $old['files'] );
		}

		return true;
	}
}
