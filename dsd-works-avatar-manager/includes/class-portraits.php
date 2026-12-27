<?php
/**
 * Bundled portraits.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

defined( 'ABSPATH' ) || exit;

/**
 * The portrait catalog. IDs are stored with users' choices, so they never change;
 * the artwork behind an ID can.
 */
final class Portraits {

	const SIZES = array( 48, 96, 192, 256, 512 );

	/**
	 * Number of bundled portraits, named portrait-01 upward.
	 */
	const COUNT = 12;

	/**
	 * Descriptions by portrait ID. They double as search text and accessible names.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'portrait-01' => __( 'Rounded curly black hair, gold earrings, teal top', 'dsd-works-avatar-manager' ),
			'portrait-02' => __( 'Swept brown hair, light stubble, cream collared shirt', 'dsd-works-avatar-manager' ),
			'portrait-03' => __( 'Straight black bob, round glasses, blue turtleneck', 'dsd-works-avatar-manager' ),
			'portrait-04' => __( 'Short curly black hair, goatee, orange top', 'dsd-works-avatar-manager' ),
			'portrait-05' => __( 'Gray hair in a bun, square glasses, purple jacket', 'dsd-works-avatar-manager' ),
			'portrait-06' => __( 'Short black hair, full beard, navy jacket', 'dsd-works-avatar-manager' ),
			'portrait-07' => __( 'Teal headscarf, dark teal top', 'dsd-works-avatar-manager' ),
			'portrait-08' => __( 'Bald with gray sides, mustache, green collared shirt', 'dsd-works-avatar-manager' ),
			'portrait-09' => __( 'Long red hair, green V-neck top', 'dsd-works-avatar-manager' ),
			'portrait-10' => __( 'Short black hair, square glasses, burgundy top', 'dsd-works-avatar-manager' ),
			'portrait-11' => __( 'Short white hair, gold earrings, amber turtleneck', 'dsd-works-avatar-manager' ),
			'portrait-12' => __( 'Wavy dark brown hair, cream collared shirt', 'dsd-works-avatar-manager' ),
		);
	}

	/**
	 * Whether an ID names a bundled portrait. Does not load translations.
	 *
	 * @param string $id Portrait ID.
	 */
	public static function exists( string $id ): bool {
		return 1 === preg_match( '/^portrait-(\d{2})$/D', $id, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= self::COUNT;
	}

	/**
	 * The portrait a user is given when the site assigns them. It depends only on the
	 * user ID, so it stays the same and says nothing about the person.
	 *
	 * @param int $user_id User ID.
	 */
	public static function assigned( int $user_id ): string {
		return sprintf( 'portrait-%02d', ( $user_id % self::COUNT ) + 1 );
	}

	/**
	 * Image URL for a portrait.
	 *
	 * @param string $id   Valid portrait ID.
	 * @param int    $size Requested size in pixels.
	 */
	public static function url( string $id, int $size ): string {
		return plugins_url( 'assets/portraits/' . $id . '-' . pick_size( self::SIZES, $size ) . '.png', FILE );
	}

	/**
	 * Image URL for the neutral icon.
	 *
	 * @param int $size Requested size in pixels.
	 */
	public static function neutral_url( int $size ): string {
		return plugins_url( 'assets/neutral/neutral-' . pick_size( self::SIZES, $size ) . '.png', FILE );
	}
}
