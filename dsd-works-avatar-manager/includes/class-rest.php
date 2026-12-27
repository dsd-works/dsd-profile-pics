<?php
/**
 * REST route used by the avatar editor.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Saves and resets avatars. Cookie requests need the wp_rest nonce, and every request
 * needs permission to edit the user it names.
 */
final class Rest {

	const SPACE = 'dsdw-avatar/v1';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		$fraction = array(
			'type'    => 'number',
			'minimum' => 0,
			'maximum' => 1,
			'default' => 0,
		);

		register_rest_route(
			self::SPACE,
			'/users/(?P<id>\d+)',
			array(
				'args' => array(
					'id' => array(
						'description' => __( 'User whose avatar is changed.', 'dsd-works-avatar-manager' ),
						'type'        => 'integer',
						'minimum'     => 1,
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'save' ),
					'permission_callback' => array( self::class, 'can_edit' ),
					'args'                => array(
						'type'       => array(
							'type'     => 'string',
							'enum'     => Settings::CHOICES,
							'required' => true,
						),
						'portrait'   => array( 'type' => 'string' ),
						'initials'   => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
						'background' => array( 'type' => 'string' ),
						'color'      => array( 'type' => 'string' ),
						'style'      => array( 'type' => 'string' ),
						'crop_x'     => $fraction,
						'crop_y'     => $fraction,
						'crop_size'  => array( 'default' => 1 ) + $fraction,
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'reset' ),
					'permission_callback' => array( self::class, 'can_edit' ),
				),
			)
		);
	}

	/**
	 * Whether the current user can change this user's avatar.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public static function can_edit( WP_REST_Request $request ) {
		$user_id = (int) $request['id'];

		if ( is_user_logged_in() && current_user_can( 'edit_user', $user_id ) && get_userdata( $user_id ) && ( ! is_multisite() || is_user_member_of_blog( $user_id ) || get_current_user_id() === $user_id || current_user_can( 'manage_network_users' ) ) ) {
			return true;
		}

		return new WP_Error( 'dsdw_forbidden', __( 'You are not allowed to change this avatar.', 'dsd-works-avatar-manager' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Saves a choice.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( WP_REST_Request $request ) {
		$user_id = (int) $request['id'];
		$type    = (string) $request['type'];

		if ( ! Settings::allows( $type ) ) {
			return new WP_Error( 'dsdw_choice_off', __( 'This kind of avatar is turned off on this site.', 'dsd-works-avatar-manager' ), array( 'status' => 403 ) );
		}

		if ( 'portrait' === $type ) {
			$data = self::portrait( (string) $request['portrait'] );
		} elseif ( 'monogram' === $type ) {
			$data = self::monogram( $request );
		} else {
			$files = $request->get_file_params();
			$photo = $files['photo'] ?? array();
			$data  = Photo::store(
				$photo,
				array(
					'x'    => (float) $request['crop_x'],
					'y'    => (float) $request['crop_y'],
					'size' => (float) $request['crop_size'],
				),
				$user_id
			);
		}

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		Store::save( $user_id, array( 'type' => $type ) + $data );

		return self::state( $user_id );
	}

	/**
	 * Goes back to the site default.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function reset( WP_REST_Request $request ): WP_REST_Response {
		Store::reset( (int) $request['id'] );

		return self::state( (int) $request['id'] );
	}

	/**
	 * Validates a portrait ID.
	 *
	 * @param string $id Portrait ID.
	 * @return array{portrait: string}|WP_Error
	 */
	private static function portrait( string $id ) {
		if ( ! Portraits::exists( $id ) ) {
			return new WP_Error( 'dsdw_portrait', __( 'Choose one of the listed portraits.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		return array( 'portrait' => $id );
	}

	/**
	 * Validates and draws a monogram.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private static function monogram( WP_REST_Request $request ) {
		$data = Monogram::validate( (string) $request['initials'], (string) $request['background'], (string) $request['color'], (string) $request['style'] );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$files = Monogram::render( $data );

		return is_wp_error( $files ) ? $files : $data + array( 'files' => $files );
	}

	/**
	 * Describes a user's current avatar.
	 *
	 * @param int $user_id User ID.
	 */
	private static function state( int $user_id ): WP_REST_Response {
		$choice = Store::get( $user_id );

		return new WP_REST_Response(
			array(
				'type'  => $choice['type'] ?? 'default',
				'label' => describe_choice( $choice ),
				'url'   => Resolver::user_url( $user_id, 512 ),
				'small' => Resolver::user_url( $user_id, 192 ),
			)
		);
	}
}
