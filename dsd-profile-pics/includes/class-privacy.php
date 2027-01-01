<?php
/**
 * Privacy tools.
 *
 * @package DSDWorks\ProfilePics
 */

namespace DSDWorks\ProfilePics;

defined( 'ABSPATH' ) || exit;

/**
 * Adds avatars to WordPress's personal data export and erasure, and to its policy guide.
 */
final class Privacy {

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $exporters ) {
		$exporters['dsd-profile-pics'] = array(
			'exporter_friendly_name' => __( 'Profile Pics by DSD Works', 'dsd-profile-pics' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $erasers ) {
		$erasers['dsd-profile-pics'] = array(
			'eraser_friendly_name' => __( 'Profile Pics by DSD Works', 'dsd-profile-pics' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports a user's avatar choice.
	 *
	 * @param string $email Email address.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( $email ): array {
		$user   = get_user_by( 'email', $email );
		$choice = $user ? Store::get( $user->ID ) : null;
		$data   = array();

		if ( $user && $choice ) {
			$items = array(
				array(
					'name'  => __( 'Avatar', 'dsd-profile-pics' ),
					'value' => describe_choice( $choice ),
				),
				array(
					'name'  => __( 'Avatar image', 'dsd-profile-pics' ),
					'value' => Resolver::user_url( $user->ID, 512 ),
				),
			);

			$data[] = array(
				'group_id'    => 'dsdw-avatar',
				'group_label' => __( 'Avatar', 'dsd-profile-pics' ),
				'item_id'     => 'dsdw-avatar-' . $user->ID,
				'data'        => $items,
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erases a user's avatar choice and images.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email ): array {
		$user    = get_user_by( 'email', $email );
		$removed = $user && null !== Store::get( $user->ID );

		if ( $user && $removed ) {
			Store::reset( $user->ID );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggests text for the site's privacy policy.
	 */
	public static function policy(): void {
		wp_add_privacy_policy_content(
			__( 'Profile Pics by DSD Works', 'dsd-profile-pics' ),
			'<p>' . esc_html__( 'Users can upload a photo, create a monogram or choose a portrait as their avatar. The images are stored on this site and can be seen by anyone who can see the user’s comments, posts or profile. Photos are cropped and saved again, which removes details such as the location where they were taken. No information is sent to an outside avatar service.', 'dsd-profile-pics' ) . '</p>'
		);
	}
}
