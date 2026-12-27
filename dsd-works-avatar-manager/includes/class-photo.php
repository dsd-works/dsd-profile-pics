<?php
/**
 * Photo uploads.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an uploaded photo into square, re-encoded avatar images.
 */
final class Photo {

	const MIMES = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
	);

	/**
	 * Smallest crop accepted, in pixels.
	 */
	const MIN_SIDE = 96;

	/**
	 * Photo types this server can process.
	 *
	 * @return string[]
	 */
	public static function mimes(): array {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		return array_values(
			array_filter( self::MIMES, static fn( string $mime ): bool => wp_image_editor_supports( array( 'mime_type' => $mime ) ) )
		);
	}

	/**
	 * Processes one uploaded file and stores it as an attachment owned by the user.
	 *
	 * The upload itself is never moved into the uploads folder: only the cropped,
	 * re-encoded copies are, so its metadata and any extra bytes are left behind.
	 *
	 * @param array<string, mixed>                   $file    One entry of the request's files.
	 * @param array{x: float, y: float, size: float} $crop Crop square, as fractions of the photo's width, height and shorter side.
	 * @param int                                    $user_id User the photo is for.
	 * @return array{attachment: int, files: array<int, string>}|WP_Error
	 */
	public static function store( array $file, array $crop, int $user_id ) {
		$path = self::check( $file );

		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$dir = Store::directory();

		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';

		$mime = (string) wp_get_image_mime( $path );

		// GD drops all metadata when it saves, so it goes first when it can handle the file.
		add_filter( 'wp_image_editors', array( self::class, 'prefer_gd' ), 99 );
		wp_raise_memory_limit( 'image' );
		$editor = wp_get_image_editor( $path, array( 'mime_type' => $mime ) );
		remove_filter( 'wp_image_editors', array( self::class, 'prefer_gd' ), 99 );

		if ( is_wp_error( $editor ) ) {
			return self::unreadable();
		}

		$editor->maybe_exif_rotate();

		$full = $editor->get_size();
		$side = (int) floor( min( $full['width'], $full['height'] ) * min( 1, max( 0, $crop['size'] ) ) );

		if ( $side < self::MIN_SIDE ) {
			return new WP_Error(
				'dsdw_photo_small',
				/* translators: %d: number of pixels. */
				sprintf( __( 'The selected area is too small. Use a larger photo or zoom out, so that it is at least %d pixels wide.', 'dsd-works-avatar-manager' ), self::MIN_SIDE ),
				array( 'status' => 400 )
			);
		}

		$x    = (int) min( $full['width'] - $side, max( 0, round( $crop['x'] * $full['width'] ) ) );
		$y    = (int) min( $full['height'] - $side, max( 0, round( $crop['y'] * $full['height'] ) ) );
		$main = min( 512, $side );
		$ext  = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		)[ $mime ];
		$name = 'photo-' . strtolower( wp_generate_password( 20, false ) );

		if ( is_wp_error( $editor->crop( $x, $y, $side, $side, $main, $main ) ) ) {
			return self::unreadable();
		}

		$saved = $editor->save( $dir . '/' . $name . '.' . $ext, $mime );

		if ( is_wp_error( $saved ) ) {
			return new WP_Error( 'dsdw_write', __( 'The avatar image could not be saved. Please check that the uploads folder is writable.', 'dsd-works-avatar-manager' ), array( 'status' => 500 ) );
		}

		$wanted = array();
		foreach ( Portraits::SIZES as $size ) {
			if ( $size < $main ) {
				$wanted[ 'dsdw-' . $size ] = array(
					'width'  => $size,
					'height' => $size,
					'crop'   => true,
				);
			}
		}

		$sizes = $editor->multi_resize( $wanted );
		$files = array( $main => Store::FOLDER . '/' . $saved['file'] );

		foreach ( $sizes as $size ) {
			$files[ (int) $size['width'] ] = Store::FOLDER . '/' . $size['file'];
		}

		ksort( $files );

		if ( ! self::strip( $editor, $files ) ) {
			Store::delete_files( $files );
			return self::unreadable();
		}

		$attachment = wp_insert_attachment(
			array(
				'post_mime_type' => $saved['mime-type'],
				'post_title'     => __( 'Avatar photo', 'dsd-works-avatar-manager' ),
				'post_status'    => 'inherit',
				'post_author'    => $user_id,
			),
			$saved['path'],
			0,
			true
		);

		if ( is_wp_error( $attachment ) ) {
			Store::delete_files( $files );
			return $attachment;
		}

		update_post_meta( $attachment, Store::OWNER_META, $user_id );
		wp_update_attachment_metadata(
			$attachment,
			array(
				'width'    => $main,
				'height'   => $main,
				'file'     => Store::FOLDER . '/' . $saved['file'],
				'filesize' => (int) wp_filesize( $saved['path'] ),
				'sizes'    => $sizes,
			)
		);

		return array(
			'attachment' => $attachment,
			'files'      => $files,
		);
	}

	/**
	 * Puts WordPress's GD editor before the others.
	 *
	 * @param string[] $editors Editor class names.
	 * @return string[]
	 */
	public static function prefer_gd( array $editors ): array {
		return array_values( array_unique( array_merge( array( 'WP_Image_Editor_GD' ), $editors ) ) );
	}

	/**
	 * Checks an upload before any of it is decoded.
	 *
	 * @param array<string, mixed> $file One entry of the request's files.
	 * @return string|WP_Error Path of the temporary file.
	 */
	private static function check( array $file ) {
		$error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		$path  = $file['tmp_name'] ?? '';
		$max   = Settings::max_bytes();

		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return new WP_Error( 'dsdw_no_photo', __( 'Choose a photo first.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error || ( is_string( $path ) && is_file( $path ) && filesize( $path ) > $max ) ) {
			return new WP_Error(
				'dsdw_photo_large',
				/* translators: %s: file size, such as 5 MB. */
				sprintf( __( 'This photo is too large. The limit is %s.', 'dsd-works-avatar-manager' ), size_format( $max ) ),
				array( 'status' => 413 )
			);
		}

		if ( UPLOAD_ERR_OK !== $error || ! is_string( $path ) || ! is_uploaded_file( $path ) ) {
			return new WP_Error( 'dsdw_upload', __( 'The photo did not arrive completely. Please try again.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		// Anything this short cannot be an image.
		if ( filesize( $path ) < 12 ) {
			return self::unreadable();
		}

		if ( is_multisite() && ! is_upload_space_available() ) {
			return new WP_Error( 'dsdw_space', __( 'This site has no upload space left.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
		}

		$type = wp_check_filetype_and_ext( $path, sanitize_file_name( (string) ( $file['name'] ?? '' ) ), self::MIMES );
		$mime = wp_get_image_mime( $path );

		if ( ! $type['type'] || ! in_array( $mime, self::mimes(), true ) ) {
			return new WP_Error( 'dsdw_photo_type', __( 'Use a JPEG, PNG or WebP photo.', 'dsd-works-avatar-manager' ), array( 'status' => 415 ) );
		}

		$size   = wp_getimagesize( $path );
		$max_px = Settings::all()['max_px'];

		if ( ! $size || $size[0] < 1 || $size[1] < 1 ) {
			return self::unreadable();
		}

		if ( $size[0] > $max_px || $size[1] > $max_px ) {
			return new WP_Error(
				'dsdw_photo_dimensions',
				/* translators: %d: number of pixels. */
				sprintf( __( 'This photo has too many pixels. The limit is %d on each side.', 'dsd-works-avatar-manager' ), $max_px ),
				array( 'status' => 400 )
			);
		}

		return $path;
	}

	/**
	 * Removes metadata that ImageMagick keeps in the images it saves.
	 *
	 * @param \WP_Image_Editor   $editor Editor that saved the files.
	 * @param array<int, string> $files  Paths relative to the uploads folder.
	 */
	private static function strip( \WP_Image_Editor $editor, array $files ): bool {
		if ( $editor instanceof \WP_Image_Editor_GD ) {
			return true;
		}

		if ( ! class_exists( 'Imagick' ) ) {
			return false;
		}

		$base = wp_get_upload_dir()['basedir'];

		try {
			foreach ( $files as $file ) {
				$image = new \Imagick( $base . '/' . $file );
				$image->stripImage();
				$image->writeImage( $base . '/' . $file );
				$image->clear();
			}
		} catch ( \ImagickException $e ) {
			return false;
		}

		return true;
	}

	/**
	 * Error for a file that is not a usable image.
	 */
	private static function unreadable(): WP_Error {
		return new WP_Error( 'dsdw_photo_unreadable', __( 'This photo could not be read. Please try another one.', 'dsd-works-avatar-manager' ), array( 'status' => 400 ) );
	}
}
