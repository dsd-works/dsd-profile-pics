<?php
/**
 * Avatar lookups.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

use WP_Comment;
use WP_Post;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Answers WordPress's avatar API with local images.
 */
final class Resolver {

	/**
	 * Images found during this request, by site and user.
	 *
	 * @var array<string, array{found: bool, portrait: string, files: array<int, string>}>
	 */
	private static array $cache = array();

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'pre_get_avatar_data', array( self::class, 'filter' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'flush' ) );
	}

	/**
	 * Forgets lookups made earlier in this request.
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * Supplies the avatar URL, so that WordPress never builds a Gravatar one.
	 *
	 * @param array<string, mixed> $args        Arguments of get_avatar_data().
	 * @param mixed                $id_or_email User, post, comment, user ID or email address.
	 * @return array<string, mixed>
	 */
	public static function filter( $args, $id_or_email ) {
		// Leave an answer from another provider alone, and let WordPress refuse pingbacks and the like.
		if ( isset( $args['url'] ) || ( $id_or_email instanceof WP_Comment && ! is_avatar_comment_type( get_comment_type( $id_or_email ) ) ) ) {
			return $args;
		}

		$size    = max( 1, (int) $args['size'] );
		$user_id = self::user_id( $id_or_email );
		$image   = self::image( $user_id, ! empty( $args['force_default'] ) );

		$args['url']          = self::url( $image, $size );
		$args['found_avatar'] = $image['found'];

		return $args;
	}

	/**
	 * Finds the user an avatar was requested for. Returns 0 for guests and unknown people.
	 *
	 * @param mixed $id_or_email User, post, comment, user ID or email address.
	 */
	public static function user_id( $id_or_email ): int {
		if ( $id_or_email instanceof WP_User ) {
			return $id_or_email->ID;
		}

		if ( $id_or_email instanceof WP_Post ) {
			return (int) $id_or_email->post_author;
		}

		if ( $id_or_email instanceof WP_Comment ) {
			// Only the account that wrote the comment counts. The email of a guest is unverified.
			return (int) $id_or_email->user_id;
		}

		if ( is_numeric( $id_or_email ) ) {
			return absint( $id_or_email );
		}

		if ( ! is_string( $id_or_email ) || ! is_email( $id_or_email ) || self::is_guest_email( $id_or_email ) ) {
			return 0;
		}

		$user = get_user_by( 'email', $id_or_email );

		return $user ? $user->ID : 0;
	}

	/**
	 * Image URL for a user, whatever the site's Show Avatars setting is.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Size in pixels.
	 */
	public static function user_url( int $user_id, int $size ): string {
		return self::url( self::image( $user_id, false ), $size );
	}

	/**
	 * Whether an email address was typed by the guest whose comment is being shown.
	 * Themes can pass that address straight to get_avatar().
	 *
	 * @param string $email Email address.
	 */
	private static function is_guest_email( string $email ): bool {
		$comment = $GLOBALS['comment'] ?? null;

		return $comment instanceof WP_Comment && ! (int) $comment->user_id && 0 === strcasecmp( $comment->comment_author_email, $email );
	}

	/**
	 * Finds the image for a user: their own choice, then the site default, then the neutral icon.
	 *
	 * @param int  $user_id       User ID, or 0.
	 * @param bool $force_default Skip what belongs to the user.
	 * @return array{found: bool, portrait: string, files: array<int, string>}
	 */
	private static function image( int $user_id, bool $force_default ): array {
		$key = get_current_blog_id() . ':' . $user_id . ( $force_default ? ':default' : '' );

		if ( ! isset( self::$cache[ $key ] ) ) {
			self::$cache[ $key ] = self::find( $user_id, $force_default );
		}

		return self::$cache[ $key ];
	}

	/**
	 * Uncached part of image().
	 *
	 * @param int  $user_id       User ID, or 0.
	 * @param bool $force_default Skip what belongs to the user.
	 * @return array{found: bool, portrait: string, files: array<int, string>}
	 */
	private static function find( int $user_id, bool $force_default ): array {
		$none = array(
			'found'    => false,
			'portrait' => '',
			'files'    => array(),
		);

		if ( ! $force_default && ( ! $user_id || ! get_userdata( $user_id ) ) ) {
			return $none;
		}

		if ( ! $force_default ) {
			$choice = Store::get( $user_id );

			if ( $choice && 'portrait' === $choice['type'] && Portraits::exists( (string) ( $choice['portrait'] ?? '' ) ) ) {
				return array(
					'found'    => true,
					'portrait' => $choice['portrait'],
				) + $none;
			}

			$files = self::existing( $choice['files'] ?? null );

			if ( $files ) {
				return array(
					'found' => true,
					'files' => $files,
				) + $none;
			}
		}

		$settings = Settings::all();

		if ( 'portrait' === $settings['default'] ) {
			return array( 'portrait' => $settings['default_portrait'] ) + $none;
		}

		if ( ! $force_default && 'assigned' === $settings['default'] ) {
			return array( 'portrait' => Portraits::assigned( $user_id ) ) + $none;
		}

		if ( ! $force_default && 'monogram' === $settings['default'] ) {
			$auto = get_user_option( Store::AUTO_OPTION, $user_id );

			return array( 'files' => self::existing( is_array( $auto ) ? $auto['files'] ?? null : null ) ) + $none;
		}

		return $none;
	}

	/**
	 * Keeps the stored files that are still on disk.
	 *
	 * @param mixed $files Stored paths by size.
	 * @return array<int, string>
	 */
	private static function existing( $files ): array {
		$files = Store::valid_files( $files );

		/**
		 * Whether to check that avatar files are on this server's disk. Return false when a
		 * plugin moves uploads to other storage.
		 *
		 * @param bool $check Default true.
		 */
		if ( ! $files || ! apply_filters( 'dsdw_avatar_check_files', true ) ) {
			return $files;
		}

		$base = wp_get_upload_dir()['basedir'];

		return array_filter( $files, static fn( string $file ): bool => is_file( $base . '/' . $file ) );
	}

	/**
	 * URL of the best size of an image.
	 *
	 * @param array{found: bool, portrait: string, files: array<int, string>} $image Image.
	 * @param int                                                             $size  Size in pixels.
	 */
	private static function url( array $image, int $size ): string {
		if ( $image['files'] ) {
			$file = $image['files'][ pick_size( array_keys( $image['files'] ), $size ) ];

			return set_url_scheme( wp_get_upload_dir()['baseurl'] . '/' . $file );
		}

		return $image['portrait'] ? Portraits::url( $image['portrait'], $size ) : Portraits::neutral_url( $size );
	}
}
