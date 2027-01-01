<?php
/**
 * Admin screens.
 *
 * @package DSDWorks\ProfilePics
 */

namespace DSDWorks\ProfilePics;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * The avatar editor on profile screens and the settings screen.
 */
final class Admin {

	const PAGE  = 'dsd-profile-pics';
	const GROUP = 'dsdw_avatar';

	/**
	 * Other plugins that replace avatars, by plugin file.
	 */
	const OTHERS = array(
		'simple-local-avatars/simple-local-avatars.php',
		'one-user-avatar/one-user-avatar.php',
		'wp-user-avatar/wp-user-avatar.php',
		'dsd-works-avatar-manager/dsd-works-avatar-manager.php', // This plugin's name before 1.1.0.
		'avatar-manager/avatar-manager.php',
		'basic-user-avatars/init.php',
		'wp-user-avatars/wp-user-avatars.php',
		'metronet-profile-picture/metronet-profile-picture.php',
		'leira-letter-avatar/leira-letter-avatar.php',
	);

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'show_user_profile', array( self::class, 'editor' ) );
		add_action( 'edit_user_profile', array( self::class, 'editor' ) );
		add_action( 'admin_footer-profile.php', array( self::class, 'separate_form' ) );
		add_action( 'admin_footer-user-edit.php', array( self::class, 'separate_form' ) );
		add_filter( 'user_profile_picture_description', array( self::class, 'picture_description' ), 20 );
		add_filter( 'avatar_defaults', array( self::class, 'avatar_defaults' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( FILE ), array( self::class, 'action_links' ) );
		add_action( 'admin_notices', array( self::class, 'conflict_notice' ) );
	}

	/**
	 * Adds the settings screen.
	 */
	public static function menu(): void {
		add_options_page(
			__( 'Profile Pics by DSD Works', 'dsd-profile-pics' ),
			__( 'Profile Pics by DSD Works', 'dsd-profile-pics' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'settings_page' )
		);
	}

	/**
	 * Registers the option.
	 */
	public static function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Prints the settings screen.
	 */
	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = Settings::all();
		$name     = Settings::OPTION;
		$starts   = array(
			'monogram' => array( __( 'Their initials', 'dsd-profile-pics' ), __( 'Letters from each name, in one of eight colors.', 'dsd-profile-pics' ) ),
			'assigned' => array( __( 'A mix of portraits', 'dsd-profile-pics' ), __( 'Each person is given one. It may not look like them.', 'dsd-profile-pics' ) ),
			'portrait' => array( __( 'One portrait', 'dsd-profile-pics' ), __( 'The same face for everyone. You pick which.', 'dsd-profile-pics' ) ),
			'neutral'  => array( __( 'A plain icon', 'dsd-profile-pics' ), __( 'A gray figure for everyone.', 'dsd-profile-pics' ) ),
		);
		$choices  = array(
			'photo'    => array( __( 'Upload a photo', 'dsd-profile-pics' ), __( 'Drag and zoom to crop. Location and camera details are removed.', 'dsd-profile-pics' ) ),
			'monogram' => array( __( 'Create a monogram', 'dsd-profile-pics' ), __( 'Up to three characters, four lettering styles, any readable colors.', 'dsd-profile-pics' ) ),
			'portrait' => array( __( 'Choose a portrait', 'dsd-profile-pics' ), __( 'Illustrated faces, searchable by description.', 'dsd-profile-pics' ) ),
		);
		?>
		<div class="wrap dsdw-ui dsdw-settings">
			<div class="dsdw-header">
				<h1><?php esc_html_e( 'Profile Pics', 'dsd-profile-pics' ); ?> <span><?php esc_html_e( 'by DSD Works', 'dsd-profile-pics' ); ?></span></h1>
				<a class="dsdw-by" href="https://dsdworks.com/" target="_blank" rel="noopener">
					<?php esc_html_e( 'A product by', 'dsd-profile-pics' ); ?>
					<img src="<?php echo esc_url( plugins_url( 'assets/images/dsd-works-light.png', FILE ) ); ?>" width="45" height="17" alt="DSD Works">
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'dsd-profile-pics' ); ?></span>
				</a>
			</div>
			<hr class="wp-header-end">

			<form method="post" action="options.php" class="dsdw-body">
				<?php settings_fields( self::GROUP ); ?>

				<?php if ( ! get_option( 'show_avatars' ) ) : ?>
					<p class="dsdw-alert">
						<?php esc_html_e( 'Avatars are turned off for this site, so none are shown.', 'dsd-profile-pics' ); ?>
						<a href="<?php echo esc_url( admin_url( 'options-discussion.php#show_avatars' ) ); ?>"><?php esc_html_e( 'Turn on Show Avatars in Discussion settings', 'dsd-profile-pics' ); ?></a>
					</p>
				<?php endif; ?>
				<?php if ( ! Monogram::available() ) : ?>
					<p class="dsdw-alert"><?php esc_html_e( 'This server cannot draw monograms because the PHP GD extension with FreeType is missing. The neutral icon is used instead.', 'dsd-profile-pics' ); ?></p>
				<?php endif; ?>

				<section>
					<h2 id="dsdw-start"><?php esc_html_e( 'What should new users start with?', 'dsd-profile-pics' ); ?></h2>
					<p class="dsdw-lead"><?php esc_html_e( 'They keep this picture until they choose their own.', 'dsd-profile-pics' ); ?></p>
					<div class="dsdw-picks" role="radiogroup" aria-labelledby="dsdw-start">
						<?php foreach ( $starts as $value => $text ) : ?>
							<label class="dsdw-pick">
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[default]" value="<?php echo esc_attr( $value ); ?>" aria-labelledby="dsdw-start-<?php echo esc_attr( $value ); ?>" aria-describedby="dsdw-start-<?php echo esc_attr( $value ); ?>-help" <?php checked( $settings['default'], $value ); ?>>
								<span class="dsdw-pick-art" aria-hidden="true">
									<?php
									foreach ( in_array( $value, array( 'monogram', 'assigned' ), true ) ? array( 0, 1, 2, 3 ) : array( 0 ) as $i ) {
										self::sample( $value, $i );
									}
									?>
								</span>
								<span class="dsdw-pick-text">
									<strong id="dsdw-start-<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $text[0] ); ?></strong>
									<span id="dsdw-start-<?php echo esc_attr( $value ); ?>-help"><?php echo esc_html( $text[1] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>

					<fieldset class="dsdw-everyone">
						<legend><?php esc_html_e( 'Which portrait?', 'dsd-profile-pics' ); ?></legend>
						<div class="dsdw-faces">
							<?php foreach ( Portraits::all() as $id => $label ) : ?>
								<label class="dsdw-portrait" title="<?php echo esc_attr( $label ); ?>">
									<input type="radio" name="<?php echo esc_attr( $name ); ?>[default_portrait]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $settings['default_portrait'], $id ); ?>>
									<img src="<?php echo esc_url( Portraits::url( $id, 192 ) ); ?>" width="96" height="96" alt="<?php echo esc_attr( $label ); ?>">
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<p class="dsdw-note"><?php esc_html_e( 'Guests who comment without an account always get the plain icon. On large sites, drawing everyone’s initials can take a few minutes.', 'dsd-profile-pics' ); ?></p>
				</section>

				<section>
					<h2 id="dsdw-switch"><?php esc_html_e( 'What can they switch to?', 'dsd-profile-pics' ); ?></h2>
					<div class="dsdw-picks" role="group" aria-labelledby="dsdw-switch">
						<?php foreach ( $choices as $value => $text ) : ?>
							<label class="dsdw-pick">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[choices][]" value="<?php echo esc_attr( $value ); ?>" aria-labelledby="dsdw-switch-<?php echo esc_attr( $value ); ?>" aria-describedby="dsdw-switch-<?php echo esc_attr( $value ); ?>-help" <?php checked( Settings::allows( $value ) ); ?>>
								<span class="dsdw-pick-art" aria-hidden="true"><?php self::sample( 'portrait' === $value ? 'assigned' : $value, 1 ); ?></span>
								<span class="dsdw-pick-text">
									<strong id="dsdw-switch-<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $text[0] ); ?></strong>
									<span id="dsdw-switch-<?php echo esc_attr( $value ); ?>-help"><?php echo esc_html( $text[1] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="dsdw-note"><?php esc_html_e( 'Turning a choice off keeps the pictures people already saved.', 'dsd-profile-pics' ); ?></p>
				</section>

				<div class="dsdw-columns">
					<section>
						<h2><?php esc_html_e( 'Photo limits', 'dsd-profile-pics' ); ?></h2>
						<p class="dsdw-limit">
							<label for="dsdw-max-mb"><?php esc_html_e( 'Largest file', 'dsd-profile-pics' ); ?></label>
							<input type="number" id="dsdw-max-mb" name="<?php echo esc_attr( $name ); ?>[max_mb]" min="1" max="50" value="<?php echo (int) $settings['max_mb']; ?>"> MB
						</p>
						<p class="dsdw-limit">
							<label for="dsdw-max-px"><?php esc_html_e( 'Longest side', 'dsd-profile-pics' ); ?></label>
							<input type="number" id="dsdw-max-px" name="<?php echo esc_attr( $name ); ?>[max_px]" min="512" max="10000" value="<?php echo (int) $settings['max_px']; ?>"> px
						</p>
						<p class="dsdw-note">
							<?php
							/* translators: %s: file size, such as 2 MB. */
							printf( esc_html__( 'This server accepts files up to %s. Larger photos are made smaller before they are sent.', 'dsd-profile-pics' ), esc_html( (string) size_format( wp_max_upload_size() ) ) );
							?>
						</p>
					</section>
					<section>
						<h2><?php esc_html_e( 'Show a picture anywhere', 'dsd-profile-pics' ); ?></h2>
						<p><?php esc_html_e( 'Paste this shortcode into any page or post:', 'dsd-profile-pics' ); ?></p>
						<p><code>[dsdw_avatar user="current" size="96"]</code></p>
						<p class="dsdw-note"><?php esc_html_e( 'The user can be an ID, "current" for the visitor or "author" for the author of the post.', 'dsd-profile-pics' ); ?></p>
					</section>
					<section>
						<h2><?php esc_html_e( 'If you delete the plugin', 'dsd-profile-pics' ); ?></h2>
						<label class="dsdw-check">
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[cleanup]" value="1" <?php checked( $settings['cleanup'] ); ?>>
							<span><?php esc_html_e( 'Also delete all avatars, uploaded avatar photos and settings', 'dsd-profile-pics' ); ?></span>
						</label>
						<p class="dsdw-note"><?php esc_html_e( 'Deactivating the plugin never deletes anything.', 'dsd-profile-pics' ); ?></p>
					</section>
				</div>

				<div class="dsdw-bar">
					<button type="submit" name="submit" id="submit" class="dsdw-button"><?php esc_html_e( 'Save changes', 'dsd-profile-pics' ); ?></button>
					<a href="<?php echo esc_url( get_edit_profile_url() . '#dsdw-avatar' ); ?>"><?php esc_html_e( 'Change your own picture', 'dsd-profile-pics' ); ?></a>
					<?php if ( current_user_can( 'edit_users' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Choose a user to edit', 'dsd-profile-pics' ); ?></a>
					<?php endif; ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Prints one decorative example of a default picture.
	 *
	 * @param string $look  monogram, assigned, portrait, neutral or photo.
	 * @param int    $index Which example.
	 */
	private static function sample( string $look, int $index ): void {
		$initials = array( 'JS', 'AK', 'SR', 'ML' );

		if ( 'monogram' === $look && Monogram::available() ) {
			$colors = Monogram::look( $index + 6 );
			printf(
				'<span class="dsdw-sample" style="background:%1$s;color:%2$s"><svg viewBox="0 0 100 100"><text x="50" y="50" dy=".36em" text-anchor="middle" fill="currentColor">%3$s</text></svg></span>',
				esc_attr( $colors['background'] ),
				esc_attr( $colors['color'] ),
				esc_html( $initials[ $index ] )
			);
			return;
		}

		if ( 'photo' === $look ) {
			echo '<span class="dsdw-sample dsdw-sample-photo"><svg viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 15h5l2-3h6l2 3h5v13H10z"/><circle cx="20" cy="21" r="4"/></svg></span>';
			return;
		}

		$url = Portraits::neutral_url( 192 );

		if ( 'assigned' === $look ) {
			$url = Portraits::url( Portraits::assigned( $index ), 192 );
		} elseif ( 'portrait' === $look ) {
			$url = Portraits::url( Settings::all()['default_portrait'], 192 );
		}

		printf( '<img class="dsdw-sample %1$s" src="%2$s" width="192" height="192" alt="">', 'portrait' === $look ? 'is-everyone' : '', esc_url( $url ) );
	}

	/**
	 * Warns about other avatar plugins, only on this plugin's settings screen and the Plugins screen.
	 */
	public static function conflict_notice(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_' . self::PAGE ), true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$names = array();

		foreach ( array_filter( self::OTHERS, 'is_plugin_active' ) as $file ) {
			$data    = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
			$names[] = $data['Name'];
		}

		if ( $names ) {
			echo '<div class="notice notice-warning"><p>';
			/* translators: %s: comma-separated plugin names. */
			printf( esc_html__( 'Profile Pics by DSD Works and these plugins both replace avatars, so people may see the wrong one: %s. Keep only one of them active.', 'dsd-profile-pics' ), esc_html( implode( ', ', $names ) ) );
			echo '</p></div>';
		}
	}

	/**
	 * Links the plugin's row to its settings.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'dsd-profile-pics' ) . '</a>' );

		return $links;
	}

	/**
	 * Replaces the Gravatar note below the profile picture.
	 */
	public static function picture_description(): string {
		return '<a href="#dsdw-avatar">' . esc_html__( 'Change the avatar', 'dsd-profile-pics' ) . '</a>';
	}

	/**
	 * Replaces the list of Gravatar defaults in Discussion settings. The stored value stays
	 * selected, so saving that screen does not change it.
	 *
	 * @return array<string, string>
	 */
	public static function avatar_defaults(): array {
		return array( (string) get_option( 'avatar_default', 'mystery' ) => __( 'Set under Settings > Profile Pics by DSD Works', 'dsd-profile-pics' ) );
	}

	/**
	 * Loads the editor on profile screens and the picker on the settings screen.
	 *
	 * @param string $hook Current screen's hook.
	 */
	public static function assets( $hook ): void {
		wp_register_style( 'dsdw-avatar-brand', plugins_url( 'assets/css/brand.css', FILE ), array(), VERSION );

		if ( 'settings_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'dsdw-avatar-editor', plugins_url( 'assets/css/editor.css', FILE ), array( 'dsdw-avatar-brand' ), VERSION );
			wp_enqueue_script( 'dsdw-avatar-settings', plugins_url( 'assets/js/settings.js', FILE ), array(), VERSION, true );
			return;
		}

		if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'dsdw-avatar-editor', plugins_url( 'assets/css/editor.css', FILE ), array( 'dsdw-avatar-brand' ), VERSION );
		wp_enqueue_script( 'dsdw-avatar-editor', plugins_url( 'assets/js/editor.js', FILE ), array( 'wp-api-fetch', 'wp-i18n', 'wp-a11y' ), VERSION, true );
		wp_set_script_translations( 'dsdw-avatar-editor', 'dsd-profile-pics' );
	}

	/**
	 * Names of the three choices.
	 *
	 * @return array<string, string>
	 */
	private static function choice_labels(): array {
		return array(
			'photo'    => __( 'Upload a photo', 'dsd-profile-pics' ),
			'monogram' => __( 'Create a monogram', 'dsd-profile-pics' ),
			'portrait' => __( 'Choose a portrait', 'dsd-profile-pics' ),
		);
	}

	/**
	 * Prints an empty form that owns the editor's radio buttons. Without it they would
	 * belong to the profile form, and WordPress would report unsaved profile changes.
	 */
	public static function separate_form(): void {
		echo '<form id="dsdw-avatar-form"></form>';
	}

	/**
	 * Prints the avatar editor on a profile screen.
	 *
	 * @param WP_User $user User being edited.
	 */
	public static function editor( $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}

		$choice  = Store::get( $user->ID );
		$look    = Monogram::look( $user->ID );
		$labels  = self::choice_labels();
		$allowed = Settings::all()['choices'];
		$mimes   = Photo::mimes();
		$is_mono = $choice && 'monogram' === $choice['type'];
		$styles  = array(
			'sans'    => __( 'Modern', 'dsd-profile-pics' ),
			'serif'   => __( 'Classic', 'dsd-profile-pics' ),
			'rounded' => __( 'Rounded', 'dsd-profile-pics' ),
			'mono'    => __( 'Typewriter', 'dsd-profile-pics' ),
		);

		// Offer only what this server can do.
		if ( ! $mimes ) {
			$allowed = array_diff( $allowed, array( 'photo' ) );
		}
		if ( ! Monogram::available() ) {
			$allowed = array_diff( $allowed, array( 'monogram' ) );
		}

		$fonts = array();
		foreach ( Monogram::STYLES as $style ) {
			$fonts[ $style ] = plugins_url( 'assets/fonts/monogram-' . $style . '.ttf', FILE );
		}

		$config = array(
			'path'     => '/' . Rest::SPACE . '/users/' . $user->ID,
			'self'     => get_current_user_id() === $user->ID,
			'type'     => $choice['type'] ?? '',
			'portrait' => $choice['portrait'] ?? '',
			'maxBytes' => Settings::max_bytes(),
			'maxPx'    => Settings::all()['max_px'],
			'minSide'  => Photo::MIN_SIDE,
			'mimes'    => $mimes,
			'contrast' => Monogram::MIN_CONTRAST,
			'coverage' => require DIR . '/includes/font-coverage.php',
			'fonts'    => $fonts,
		);
		?>
		<div id="dsdw-avatar" class="dsdw-ui dsdw-avatar" data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<noscript><p><?php esc_html_e( 'Turn on JavaScript to change the avatar.', 'dsd-profile-pics' ); ?></p></noscript>
			<div class="dsdw-layout">
				<div class="dsdw-preview">
					<img class="dsdw-preview-large" src="<?php echo esc_url( Resolver::user_url( $user->ID, 512 ) ); ?>" width="320" height="320" alt="<?php esc_attr_e( 'Avatar preview', 'dsd-profile-pics' ); ?>">
					<div class="dsdw-preview-text">
						<div class="dsdw-context">
							<img class="dsdw-preview-small" src="<?php echo esc_url( Resolver::user_url( $user->ID, 192 ) ); ?>" width="48" height="48" alt="">
							<div>
								<strong><?php echo esc_html( $user->display_name ); ?></strong>
								<p class="dsdw-current"><?php esc_html_e( 'Saved:', 'dsd-profile-pics' ); ?> <strong><?php echo esc_html( describe_choice( $choice ) ); ?></strong></p>
							</div>
						</div>
						<p class="dsdw-actions">
							<button type="button" class="dsdw-button dsdw-save" disabled><?php esc_html_e( 'Save avatar', 'dsd-profile-pics' ); ?></button>
							<button type="button" class="dsdw-button dsdw-button-quiet dsdw-reset" <?php disabled( null === $choice ); ?>><?php esc_html_e( 'Reset to default', 'dsd-profile-pics' ); ?></button>
						</p>
						<p class="dsdw-status" role="status"></p>
						<p class="dsdw-public"><?php esc_html_e( 'Avatars are public. Anyone who can see your comments or posts can see yours.', 'dsd-profile-pics' ); ?></p>
					</div>
				</div>

				<div class="dsdw-editor">
					<h2>
						<?php
						if ( get_current_user_id() === $user->ID ) {
							esc_html_e( 'Pick your profile pic', 'dsd-profile-pics' );
						} else {
							/* translators: %s: user's name. */
							echo esc_html( sprintf( __( 'Pick a profile pic for %s', 'dsd-profile-pics' ), $user->display_name ) );
						}
						?>
					</h2>
					<?php if ( ! $allowed ) : ?>
						<p><?php esc_html_e( 'This site does not let people choose their own avatar.', 'dsd-profile-pics' ); ?></p>
					<?php endif; ?>

					<fieldset class="dsdw-choices">
						<legend class="screen-reader-text"><?php esc_html_e( 'Kind of avatar', 'dsd-profile-pics' ); ?></legend>
						<?php foreach ( $allowed as $type ) : ?>
							<label class="dsdw-choice">
								<input type="radio" form="dsdw-avatar-form" name="dsdw-choice" value="<?php echo esc_attr( $type ); ?>" autocomplete="off">
								<span><?php echo esc_html( $labels[ $type ] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<div class="dsdw-panel" data-panel="photo" hidden>
						<div class="dsdw-drop">
							<label for="dsdw-photo"><?php esc_html_e( 'Drop a photo here, or click to choose one', 'dsd-profile-pics' ); ?></label>
							<span id="dsdw-photo-help"><?php esc_html_e( 'JPEG, PNG or WebP. Location and camera details are removed.', 'dsd-profile-pics' ); ?></span>
							<input type="file" id="dsdw-photo" accept="<?php echo esc_attr( implode( ',', $mimes ) ); ?>" aria-describedby="dsdw-photo-help">
						</div>
						<div class="dsdw-crop" hidden>
							<canvas class="dsdw-crop-area" width="560" height="560" aria-hidden="true"></canvas>
							<div class="dsdw-crop-controls">
								<p><?php esc_html_e( 'Drag the photo or use the sliders.', 'dsd-profile-pics' ); ?></p>
								<p><label for="dsdw-zoom"><?php esc_html_e( 'Zoom', 'dsd-profile-pics' ); ?></label><input type="range" id="dsdw-zoom" min="100" max="400" value="100"></p>
								<p><label for="dsdw-pan-x"><?php esc_html_e( 'Left to right', 'dsd-profile-pics' ); ?></label><input type="range" id="dsdw-pan-x" min="0" max="100" value="50"></p>
								<p><label for="dsdw-pan-y"><?php esc_html_e( 'Top to bottom', 'dsd-profile-pics' ); ?></label><input type="range" id="dsdw-pan-y" min="0" max="100" value="50"></p>
								<p><button type="button" class="dsdw-button dsdw-button-quiet dsdw-remove-photo"><?php esc_html_e( 'Remove photo', 'dsd-profile-pics' ); ?></button></p>
							</div>
						</div>
					</div>

					<div class="dsdw-panel" data-panel="monogram" hidden>
						<p>
							<label for="dsdw-initials"><?php esc_html_e( 'Initials', 'dsd-profile-pics' ); ?></label><br>
							<input type="text" id="dsdw-initials" class="small-text" autocomplete="off" maxlength="60" value="<?php echo esc_attr( $is_mono ? $choice['initials'] : Monogram::from_user( $user ) ); ?>" aria-describedby="dsdw-initials-help">
							<span class="description" id="dsdw-initials-help"><?php esc_html_e( 'One to three characters', 'dsd-profile-pics' ); ?></span>
						</p>
						<fieldset class="dsdw-styles">
							<legend><?php esc_html_e( 'Lettering', 'dsd-profile-pics' ); ?></legend>
							<?php foreach ( $styles as $style => $name ) : ?>
								<label class="dsdw-style dsdw-style-<?php echo esc_attr( $style ); ?>"><input type="radio" form="dsdw-avatar-form" name="dsdw-style" value="<?php echo esc_attr( $style ); ?>" autocomplete="off" <?php checked( $is_mono ? $choice['style'] : $look['style'], $style ); ?>> <b aria-hidden="true">Aa</b> <span><?php echo esc_html( $name ); ?></span></label>
							<?php endforeach; ?>
						</fieldset>
						<div class="dsdw-swatches" role="group" aria-label="<?php esc_attr_e( 'Color pairs', 'dsd-profile-pics' ); ?>">
							<?php foreach ( Monogram::PALETTE as $i => $pair ) : ?>
								<button type="button" class="dsdw-swatch" data-background="<?php echo esc_attr( $pair[0] ); ?>" data-color="<?php echo esc_attr( $pair[1] ); ?>" style="background:<?php echo esc_attr( $pair[0] ); ?>;color:<?php echo esc_attr( $pair[1] ); ?>">
									<span aria-hidden="true">A</span>
									<?php /* translators: %d: number of a color pair. */ ?>
									<span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Color pair %d', 'dsd-profile-pics' ), $i + 1 ) ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
						<p class="dsdw-colors">
							<label for="dsdw-background"><?php esc_html_e( 'Background', 'dsd-profile-pics' ); ?></label>
							<input type="color" id="dsdw-background" autocomplete="off" value="<?php echo esc_attr( $is_mono ? $choice['background'] : $look['background'] ); ?>">
							<label for="dsdw-color"><?php esc_html_e( 'Letters', 'dsd-profile-pics' ); ?></label>
							<input type="color" id="dsdw-color" autocomplete="off" value="<?php echo esc_attr( $is_mono ? $choice['color'] : $look['color'] ); ?>">
						</p>
						<p class="dsdw-problem" role="alert"></p>
					</div>

					<div class="dsdw-panel" data-panel="portrait" hidden>
						<p>
							<label for="dsdw-search"><?php esc_html_e( 'Search portraits', 'dsd-profile-pics' ); ?></label><br>
							<input type="search" id="dsdw-search" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'glasses, curly, beard', 'dsd-profile-pics' ); ?>">
						</p>
						<fieldset class="dsdw-faces dsdw-faces-large">
							<legend class="screen-reader-text"><?php esc_html_e( 'Portrait', 'dsd-profile-pics' ); ?></legend>
							<?php foreach ( Portraits::all() as $id => $name ) : ?>
								<label class="dsdw-portrait" title="<?php echo esc_attr( $name ); ?>">
									<input type="radio" form="dsdw-avatar-form" name="dsdw-portrait" value="<?php echo esc_attr( $id ); ?>" autocomplete="off" data-large="<?php echo esc_url( Portraits::url( $id, 512 ) ); ?>" <?php checked( $choice['portrait'] ?? '', $id ); ?>>
									<img src="<?php echo esc_url( Portraits::url( $id, 192 ) ); ?>" width="96" height="96" alt="<?php echo esc_attr( $name ); ?>" loading="lazy">
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="dsdw-none" hidden><?php esc_html_e( 'No portrait matches. Try another word.', 'dsd-profile-pics' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
