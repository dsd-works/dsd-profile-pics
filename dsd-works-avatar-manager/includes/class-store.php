<?php
/**
 * Saved avatar choices.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, saves and removes each user's choice and the files that belong to it.
 *
 * A choice is a per-site user option, so on multisite a user has one avatar per site,
 * beside the site's own media.
 */
final class Store {

	/**
	 * User option (stored with the site's table prefix) that holds the choice.
	 */
	const OPTION = 'dsdw_avatar';

	/**
	 * User option that holds the monogram drawn for the site default.
	 */
	const AUTO_OPTION = 'dsdw_avatar_auto';

	/**
	 * Marks an attachment as created by this plugin. The value is the user ID.
	 */
	const OWNER_META = '_dsdw_avatar_owner';

	/**
	 * Folder inside the uploads folder.
	 */
	const FOLDER = 'dsd-works-avatars';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'delete_attachment', array( self::class, 'attachment_deleted' ) );
		add_action( 'delete_user', array( self::class, 'forget_user' ) );
		add_action( 'remove_user_from_blog', array( self::class, 'forget_user' ) );
	}

	/**
	 * A user's saved choice on this site, or null.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $user_id ): ?array {
		$choice = get_user_option( self::OPTION, $user_id );

		return is_array( $choice ) && in_array( $choice['type'] ?? '', Settings::CHOICES, true ) ? $choice : null;
	}

	/**
	 * Saves a choice and then removes the files of the one it replaces.
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $choice  Validated choice.
	 */
	public static function save( int $user_id, array $choice ): void {
		$old = self::get( $user_id );

		update_user_option( $user_id, self::OPTION, $choice );
		Resolver::flush();

		if ( $old ) {
			self::remove_assets( $old, $user_id );
		}

		/**
		 * Fires after a user's avatar choice was saved or reset.
		 *
		 * @param int                       $user_id User ID.
		 * @param array<string, mixed>|null $choice  New choice, or null after a reset.
		 */
		do_action( 'dsdw_avatar_changed', $user_id, $choice );
	}

	/**
	 * Removes a user's choice and its files.
	 *
	 * @param int $user_id User ID.
	 */
	public static function reset( int $user_id ): void {
		$old = self::get( $user_id );

		delete_user_option( $user_id, self::OPTION );
		Resolver::flush();

		if ( $old ) {
			self::remove_assets( $old, $user_id );
			/** This action is documented in includes/class-store.php */
			do_action( 'dsdw_avatar_changed', $user_id, null );
		}
	}

	/**
	 * Removes everything stored for a user on this site.
	 *
	 * @param int $user_id User ID.
	 */
	public static function forget_user( $user_id ): void {
		$user_id = (int) $user_id;

		self::reset( $user_id );

		$auto = get_user_option( self::AUTO_OPTION, $user_id );
		delete_user_option( $user_id, self::AUTO_OPTION );

		if ( is_array( $auto ) ) {
			self::delete_files( (array) ( $auto['files'] ?? array() ) );
		}
	}

	/**
	 * Clears the choice that used an attachment deleted elsewhere, such as in the Media Library.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function attachment_deleted( $attachment_id ): void {
		$user_id = (int) get_post_meta( $attachment_id, self::OWNER_META, true );
		$choice  = $user_id ? self::get( $user_id ) : null;

		if ( $choice && (int) ( $choice['attachment'] ?? 0 ) === (int) $attachment_id ) {
			delete_user_option( $user_id, self::OPTION );
			Resolver::flush();
		}
	}

	/**
	 * Absolute path of the plugin's upload folder, created when needed.
	 *
	 * @return string|WP_Error
	 */
	public static function directory() {
		$uploads = wp_upload_dir( null, false );
		$dir     = $uploads['basedir'] . '/' . self::FOLDER;

		if ( ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) ) {
			return new WP_Error( 'dsdw_uploads', __( 'Avatar images cannot be saved because the uploads folder is not writable.', 'dsd-works-avatar-manager' ), array( 'status' => 500 ) );
		}

		return $dir;
	}

	/**
	 * Keeps only paths that this plugin could have written.
	 *
	 * @param mixed $files Stored paths by size.
	 * @return array<int, string>
	 */
	public static function valid_files( $files ): array {
		return array_filter(
			is_array( $files ) ? $files : array(),
			static fn( $file, $size ): bool => is_int( $size ) && is_string( $file ) && 1 === preg_match( '#^' . self::FOLDER . '/(photo|monogram)-[a-z0-9]+(-\d+x\d+)?\.(jpe?g|png|webp|avif)$#D', $file ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Deletes generated files.
	 *
	 * @param array<int, string> $files Paths relative to the uploads folder.
	 */
	public static function delete_files( array $files ): void {
		$base = wp_get_upload_dir()['basedir'];

		foreach ( self::valid_files( $files ) as $file ) {
			if ( is_file( $base . '/' . $file ) ) {
				wp_delete_file( $base . '/' . $file );
			}
		}
	}

	/**
	 * Removes the attachment and files behind a choice, if this plugin made them for this user.
	 *
	 * @param array<string, mixed> $choice  Choice.
	 * @param int                  $user_id User ID.
	 */
	private static function remove_assets( array $choice, int $user_id ): void {
		$attachment = (int) ( $choice['attachment'] ?? 0 );

		if ( $attachment && (int) get_post_meta( $attachment, self::OWNER_META, true ) === $user_id ) {
			wp_delete_attachment( $attachment, true );
		}

		self::delete_files( (array) ( $choice['files'] ?? array() ) );
	}
}
