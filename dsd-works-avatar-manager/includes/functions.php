<?php
/**
 * Helpers and the shortcode.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

defined( 'ABSPATH' ) || exit;

/**
 * Smallest available size that covers the requested one, or the largest there is.
 *
 * @param int[] $sizes  Available sizes.
 * @param int   $wanted Requested size.
 */
function pick_size( array $sizes, int $wanted ): int {
	sort( $sizes );

	foreach ( $sizes as $size ) {
		if ( $size >= $wanted ) {
			return $size;
		}
	}

	return (int) end( $sizes );
}

/**
 * Describes a choice in words.
 *
 * @param array<string, mixed>|null $choice Choice, or null for the site default.
 */
function describe_choice( ?array $choice ): string {
	switch ( $choice['type'] ?? '' ) {
		case 'photo':
			return __( 'Uploaded photo', 'dsd-works-avatar-manager' );
		case 'monogram':
			/* translators: %s: initials. */
			return sprintf( __( 'Monogram: %s', 'dsd-works-avatar-manager' ), (string) ( $choice['initials'] ?? '' ) );
		case 'portrait':
			/* translators: %s: description of a portrait. */
			return sprintf( __( 'Portrait: %s', 'dsd-works-avatar-manager' ), Portraits::all()[ $choice['portrait'] ?? '' ] ?? '' );
		default:
			return __( 'Site default', 'dsd-works-avatar-manager' );
	}
}

/**
 * Shows an avatar: [dsdw_avatar user="current" size="96" alt="" class=""].
 *
 * "user" is a user ID, "current" for the visitor, or "author" (default) for the author of the post.
 *
 * @param array<string, string>|string $atts Attributes.
 */
function shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'user'  => 'author',
			'size'  => '96',
			'alt'   => '',
			'class' => '',
		),
		$atts,
		'dsdw_avatar'
	);

	if ( 'current' === $atts['user'] ) {
		$user_id = get_current_user_id();
	} elseif ( 'author' === $atts['user'] ) {
		$user_id = (int) get_post_field( 'post_author' );
	} else {
		$user_id = absint( $atts['user'] );
	}

	$classes = array_filter( array_map( 'sanitize_html_class', explode( ' ', (string) $atts['class'] ) ) );

	return (string) get_avatar( $user_id, min( 512, max( 16, absint( $atts['size'] ) ) ), '', sanitize_text_field( $atts['alt'] ), array( 'class' => $classes ) );
}

add_shortcode( 'dsdw_avatar', __NAMESPACE__ . '\shortcode' );
