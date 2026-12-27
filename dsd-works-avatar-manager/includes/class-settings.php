<?php
/**
 * Site settings.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the plugin's single option.
 */
final class Settings {

	const OPTION  = 'dsdw_avatar_settings';
	const CHOICES = array( 'photo', 'monogram', 'portrait' );

	/**
	 * Values used until a site saves its own.
	 *
	 * @return array{default: string, default_portrait: string, choices: string[], max_mb: int, max_px: int, cleanup: bool}
	 */
	public static function defaults(): array {
		return array(
			'default'          => 'monogram',
			'default_portrait' => 'portrait-01',
			'choices'          => self::CHOICES,
			'max_mb'           => 5,
			'max_px'           => 4096,
			'cleanup'          => false,
		);
	}

	/**
	 * All settings, with defaults filled in.
	 *
	 * @return array{default: string, default_portrait: string, choices: string[], max_mb: int, max_px: int, cleanup: bool}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION );

		return self::sanitize( is_array( $saved ) ? $saved + self::defaults() : self::defaults() );
	}

	/**
	 * Largest photo a user can send, in bytes.
	 */
	public static function max_bytes(): int {
		return (int) min( self::all()['max_mb'] * MB_IN_BYTES, wp_max_upload_size() );
	}

	/**
	 * Whether users can pick this kind of avatar.
	 *
	 * @param string $type photo, monogram or portrait.
	 */
	public static function allows( string $type ): bool {
		return in_array( $type, self::all()['choices'], true );
	}

	/**
	 * Cleans submitted or stored settings.
	 *
	 * @param mixed $input Raw settings.
	 * @return array{default: string, default_portrait: string, choices: string[], max_mb: int, max_px: int, cleanup: bool}
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$default  = $input['default'] ?? '';
		$portrait = $input['default_portrait'] ?? '';
		$choices  = isset( $input['choices'] ) && is_array( $input['choices'] ) ? $input['choices'] : array();

		return array(
			'default'          => in_array( $default, array( 'monogram', 'assigned', 'portrait', 'neutral' ), true ) ? $default : $defaults['default'],
			'default_portrait' => is_string( $portrait ) && Portraits::exists( $portrait ) ? $portrait : $defaults['default_portrait'],
			'choices'          => array_values( array_intersect( self::CHOICES, $choices ) ),
			'max_mb'           => min( 50, max( 1, absint( $input['max_mb'] ?? $defaults['max_mb'] ) ) ),
			'max_px'           => min( 10000, max( 512, absint( $input['max_px'] ?? $defaults['max_px'] ) ) ),
			'cleanup'          => ! empty( $input['cleanup'] ),
		);
	}
}
