<?php
/**
 * Monogram drawing.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Validates monogram settings and draws them with GD and the bundled fonts.
 */
final class Monogram {

	const STYLES = array( 'sans', 'serif', 'rounded', 'mono' );

	/**
	 * Lowest text contrast accepted (WCAG AA for normal text).
	 */
	const MIN_CONTRAST = 4.5;

	/**
	 * Background and text pairs offered in the editor.
	 */
	const PALETTE = array(
		array( '#1f3a5f', '#ffffff' ),
		array( '#1f6f78', '#ffffff' ),
		array( '#2f5d50', '#ffffff' ),
		array( '#8a2f3b', '#ffffff' ),
		array( '#5a3f6b', '#ffffff' ),
		array( '#7a4a12', '#ffffff' ),
		array( '#f3b562', '#231a1d' ),
		array( '#b7d2ce', '#16343a' ),
	);

	/**
	 * Whether this server can draw monograms.
	 */
	public static function available(): bool {
		return function_exists( 'imagettftext' ) && function_exists( 'imagepng' ) && function_exists( 'imagecreatetruecolor' );
	}

	/**
	 * Splits text into user-perceived characters.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function graphemes( string $text ): array {
		return preg_match_all( '/\X/u', $text, $m ) ? $m[0] : array();
	}

	/**
	 * Cleans initials and checks that there are one to three drawable characters.
	 *
	 * @param string $text Initials as typed.
	 * @return string|WP_Error
	 */
	public static function initials( string $text ) {
		$text = trim( wp_check_invalid_utf8( $text ) );

		if ( function_exists( 'normalizer_normalize' ) ) {
			$normal = normalizer_normalize( $text );
			$text   = is_string( $normal ) ? $normal : $text;
		}

		$count = count( self::graphemes( $text ) );

		if ( $count < 1 || $count > 3 ) {
			return new WP_Error( 'dsdw_initials_length', __( 'Enter one to three characters for the monogram.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		if ( ! self::drawable( $text ) ) {
			return new WP_Error( 'dsdw_initials_unsupported', __( 'The monogram fonts can draw Latin, Greek and Cyrillic letters, numbers and common symbols. Please use those, without spaces.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		return $text;
	}

	/**
	 * Derives initials from a user's display name. Returns an empty string when the
	 * name has none that can be drawn.
	 *
	 * @param WP_User $user User.
	 */
	public static function from_user( WP_User $user ): string {
		$name = $user->display_name;

		// Never build initials from the domain of a name that is an email address.
		if ( is_email( $name ) ) {
			$name = (string) strstr( $name, '@', true );
		}

		if ( function_exists( 'normalizer_normalize' ) ) {
			$normal = normalizer_normalize( $name );
			$name   = is_string( $normal ) ? $normal : $name;
		}

		$letters = array();

		foreach ( (array) preg_split( '/[\s\p{Pd}_.]+/u', $name, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$word  = (string) preg_replace( '/^[^\p{L}\p{N}]+/u', '', (string) $word );
			$first = self::graphemes( $word )[0] ?? '';

			if ( '' !== $first ) {
				$letters[] = $first;
			}
		}

		if ( ! $letters ) {
			return '';
		}

		$text  = count( $letters ) > 1 ? $letters[0] . end( $letters ) : $letters[0];
		$upper = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
		$text  = count( self::graphemes( $upper ) ) <= 3 ? $upper : $text;

		return self::drawable( $text ) ? $text : '';
	}

	/**
	 * Default colors and style for a user, picked by user ID.
	 *
	 * @param int $user_id User ID.
	 * @return array{background: string, color: string, style: string}
	 */
	public static function look( int $user_id ): array {
		$pair = self::PALETTE[ $user_id % count( self::PALETTE ) ];

		return array(
			'background' => $pair[0],
			'color'      => $pair[1],
			'style'      => 'sans',
		);
	}

	/**
	 * Contrast ratio between two colors, as defined by WCAG.
	 *
	 * @param string $a Six-digit hex color.
	 * @param string $b Six-digit hex color.
	 */
	public static function contrast( string $a, string $b ): float {
		$light = array_map(
			static function ( string $hex ): float {
				$sum = 0.0;
				foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
					$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
					$sum += $weight * ( $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
				}
				return $sum;
			},
			array( $a, $b )
		);

		return ( max( $light ) + 0.05 ) / ( min( $light ) + 0.05 );
	}

	/**
	 * Validates a full monogram request.
	 *
	 * @param string $initials   Initials.
	 * @param string $background Background color.
	 * @param string $color      Text color.
	 * @param string $style      Font style.
	 * @return array{initials: string, background: string, color: string, style: string}|WP_Error
	 */
	public static function validate( string $initials, string $background, string $color, string $style ) {
		$initials = self::initials( $initials );

		if ( is_wp_error( $initials ) ) {
			return $initials;
		}

		foreach ( array( $background, $color ) as $hex ) {
			if ( ! preg_match( '/^#[0-9a-f]{6}$/iD', $hex ) ) {
				return new WP_Error( 'dsdw_color', __( 'Choose a valid background and text color.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
			}
		}

		if ( ! in_array( $style, self::STYLES, true ) ) {
			return new WP_Error( 'dsdw_style', __( 'Choose one of the listed lettering styles.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		if ( self::contrast( $background, $color ) < self::MIN_CONTRAST ) {
			return new WP_Error( 'dsdw_contrast', __( 'The letters are too hard to read on this background. Choose colors that differ more.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		return array(
			'initials'   => $initials,
			'background' => strtolower( $background ),
			'color'      => strtolower( $color ),
			'style'      => $style,
		);
	}

	/**
	 * Draws a validated monogram and writes one PNG per size.
	 *
	 * The capital height is 36% of the square, reduced when the text is wider than 68%.
	 * assets/js/editor.js follows the same rule so that the preview matches.
	 *
	 * @param array{initials: string, background: string, color: string, style: string} $data Validated monogram.
	 * @return array<int, string>|WP_Error Paths relative to the uploads folder, by size.
	 */
	public static function render( array $data ) {
		if ( ! self::available() ) {
			return new WP_Error( 'dsdw_no_gd', __( 'This server cannot draw monograms because the PHP GD extension with FreeType is missing.', 'dsd-works-avatar-manager' ), array( 'status' => 500 ) );
		}

		$dir = Store::directory();

		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$side   = 1024;
		$font   = DIR . '/assets/fonts/monogram-' . $data['style'] . '.ttf';
		$canvas = imagecreatetruecolor( $side, $side );
		$cap    = imagettfbbox( 400, 0, $font, 'H' );
		$box    = imagettfbbox( 400, 0, $font, $data['initials'] );

		if ( ! $canvas || ! $cap || ! $box ) {
			return self::write_error();
		}

		$scale  = min( 0.36 * $side / max( 1, $cap[1] - $cap[7] ), 0.68 * $side / max( 1, $box[2] - $box[0] ) );
		$points = 400 * $scale;
		$x      = ( $side - ( $box[2] - $box[0] ) * $scale ) / 2 - $box[0] * $scale;
		$y      = ( $side + ( $cap[1] - $cap[7] ) * $scale ) / 2;

		imagefill( $canvas, 0, 0, self::allocate( $canvas, $data['background'] ) );
		imagettftext( $canvas, $points, 0, (int) round( $x ), (int) round( $y ), self::allocate( $canvas, $data['color'] ), $font, $data['initials'] );

		$name  = 'monogram-' . strtolower( wp_generate_password( 20, false ) );
		$files = array();

		foreach ( Portraits::SIZES as $size ) {
			$small = imagecreatetruecolor( $size, $size );
			$file  = $name . '-' . $size . 'x' . $size . '.png';

			if ( ! $small
				|| ! imagecopyresampled( $small, $canvas, 0, 0, 0, 0, $size, $size, $side, $side )
				|| ! imagepng( $small, $dir . '/' . $file )
			) {
				Store::delete_files( $files );
				return self::write_error();
			}

			$files[ $size ] = Store::FOLDER . '/' . $file;
		}

		return $files;
	}

	/**
	 * Whether the bundled fonts have a glyph for every code point.
	 *
	 * @param string $text Text.
	 */
	private static function drawable( string $text ): bool {
		static $ranges = null;

		$ranges = $ranges ?? require DIR . '/includes/font-coverage.php';

		if ( ! preg_match_all( '/./us', $text, $m ) ) {
			return false;
		}

		foreach ( $m[0] as $char ) {
			$bytes = array_values( (array) unpack( 'C*', $char ) );
			$code  = $bytes[0];

			if ( count( $bytes ) > 1 ) {
				$code &= ( 1 << ( 7 - count( $bytes ) ) ) - 1;
				foreach ( array_slice( $bytes, 1 ) as $byte ) {
					$code = ( $code << 6 ) | ( $byte & 0x3F );
				}
			}

			$found = false;
			foreach ( $ranges as $range ) {
				if ( $code >= $range[0] && $code <= $range[1] ) {
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Allocates a hex color.
	 *
	 * @param \GdImage $image Image.
	 * @param string   $hex   Six-digit hex color.
	 */
	private static function allocate( \GdImage $image, string $hex ): int {
		list( $r, $g, $b ) = array_map( 'hexdec', str_split( substr( $hex, 1 ), 2 ) );

		return (int) imagecolorallocate( $image, max( 0, min( 255, (int) $r ) ), max( 0, min( 255, (int) $g ) ), max( 0, min( 255, (int) $b ) ) );
	}

	/**
	 * Error for a monogram that could not be drawn or written.
	 */
	private static function write_error(): WP_Error {
		return new WP_Error( 'dsdw_write', __( 'The avatar image could not be saved. Please check that the uploads folder is writable.', 'dsd-works-avatar-manager' ), array( 'status' => 500 ) );
	}
}
