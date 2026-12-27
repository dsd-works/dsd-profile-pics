<?php
/**
 * Admin screens.
 *
 * @package DSDWorks\AvatarManager
 */

namespace DSDWorks\AvatarManager;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * The avatar editor on profile screens and the settings screen.
 */
final class Admin {

	const PAGE  = 'dsd-works-avatar-manager';
	const GROUP = 'dsdw_avatar';

	/**
	 * Other plugins that replace avatars, by plugin file.
	 */
	const OTHERS = array(
		'simple-local-avatars/simple-local-avatars.php',
		'one-user-avatar/one-user-avatar.php',
		'wp-user-avatar/wp-user-avatar.php',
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
		$hook = add_options_page(
			__( 'Avatar Manager', 'dsd-works-avatar-manager' ),
			__( 'Avatar Manager', 'dsd-works-avatar-manager' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'settings_page' )
		);

		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'help' ) );
		}
	}

	/**
	 * Adds contextual help.
	 */
	public static function help(): void {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'dsdw-avatar-overview',
				'title'   => __( 'Overview', 'dsd-works-avatar-manager' ),
				'content' => '<p>' . esc_html__( 'People choose their own avatar on their profile screen. The default avatar on this screen is for everyone who has not chosen one yet.', 'dsd-works-avatar-manager' ) . '</p>'
					. '<p>' . esc_html__( 'Guests who comment without an account always get the neutral icon.', 'dsd-works-avatar-manager' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'dsdw-avatar-shortcode',
				'title'   => __( 'Shortcode', 'dsd-works-avatar-manager' ),
				'content' => '<p>' . esc_html__( 'Show an avatar in any content with the shortcode below. The user can be an ID, "current" for the visitor or "author" for the author of the post.', 'dsd-works-avatar-manager' ) . '</p><p><code>[dsdw_avatar user="current" size="96"]</code></p>',
			)
		);
	}

	/**
	 * Registers the option and its fields.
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

		add_settings_section( 'dsdw_avatar_main', '', '__return_empty_string', self::PAGE );

		$fields = array(
			'default' => __( 'Default avatar', 'dsd-works-avatar-manager' ),
			'choices' => __( 'What people can choose', 'dsd-works-avatar-manager' ),
			'limits'  => __( 'Photo limits', 'dsd-works-avatar-manager' ),
			'cleanup' => __( 'When the plugin is deleted', 'dsd-works-avatar-manager' ),
		);

		foreach ( $fields as $id => $label ) {
			add_settings_field( 'dsdw_avatar_' . $id, $label, array( self::class, 'field_' . $id ), self::PAGE, 'dsdw_avatar_main' );
		}
	}

	/**
	 * Prints the default avatar field.
	 */
	public static function field_default(): void {
		$settings = Settings::all();
		$options  = array(
			'monogram' => __( 'Monogram of the user’s initials', 'dsd-works-avatar-manager' ),
			'assigned' => __( 'One of the portraits, assigned by user ID', 'dsd-works-avatar-manager' ),
			'portrait' => __( 'The same portrait for everyone:', 'dsd-works-avatar-manager' ),
			'neutral'  => __( 'Neutral icon', 'dsd-works-avatar-manager' ),
		);

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Default avatar', 'dsd-works-avatar-manager' ) . '</legend>';

		foreach ( $options as $value => $label ) {
			printf(
				'<p><label><input type="radio" name="%1$s[default]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( Settings::OPTION ),
				esc_attr( $value ),
				checked( $settings['default'], $value, false ),
				esc_html( $label )
			);

			if ( 'portrait' === $value ) {
				printf( ' <select name="%s[default_portrait]" aria-label="%s">', esc_attr( Settings::OPTION ), esc_attr__( 'Portrait for everyone', 'dsd-works-avatar-manager' ) );
				foreach ( Portraits::all() as $id => $name ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $id ), selected( $settings['default_portrait'], $id, false ), esc_html( $name ) );
				}
				echo '</select>';
			}

			echo '</p>';
		}

		echo '</fieldset><p class="description">' . esc_html__( 'Used until someone chooses their own avatar. An assigned portrait may not look like the person who gets it. Monograms are drawn in the background, so on large sites they can take a few minutes to appear.', 'dsd-works-avatar-manager' ) . '</p>';

		if ( ! Monogram::available() ) {
			echo '<p class="description"><strong>' . esc_html__( 'This server cannot draw monograms because the PHP GD extension with FreeType is missing. The neutral icon is used instead.', 'dsd-works-avatar-manager' ) . '</strong></p>';
		}
	}

	/**
	 * Prints the choices field.
	 */
	public static function field_choices(): void {
		$labels = self::choice_labels();

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'What people can choose', 'dsd-works-avatar-manager' ) . '</legend>';

		foreach ( Settings::CHOICES as $type ) {
			printf(
				'<p><label><input type="checkbox" name="%1$s[choices][]" value="%2$s" %3$s> %4$s</label></p>',
				esc_attr( Settings::OPTION ),
				esc_attr( $type ),
				checked( Settings::allows( $type ), true, false ),
				esc_html( $labels[ $type ] )
			);
		}

		echo '</fieldset><p class="description">' . esc_html__( 'Turning a choice off keeps the avatars people already saved.', 'dsd-works-avatar-manager' ) . '</p>';
	}

	/**
	 * Prints the photo limit fields.
	 */
	public static function field_limits(): void {
		$settings = Settings::all();

		printf(
			'<p><label for="dsdw-max-mb">%1$s</label> <input type="number" class="small-text" id="dsdw-max-mb" name="%2$s[max_mb]" min="1" max="50" value="%3$d"> MB</p>',
			esc_html__( 'Largest file:', 'dsd-works-avatar-manager' ),
			esc_attr( Settings::OPTION ),
			(int) $settings['max_mb']
		);
		printf(
			'<p><label for="dsdw-max-px">%1$s</label> <input type="number" class="small-text" id="dsdw-max-px" name="%2$s[max_px]" min="512" max="10000" value="%3$d"> px</p>',
			esc_html__( 'Longest side:', 'dsd-works-avatar-manager' ),
			esc_attr( Settings::OPTION ),
			(int) $settings['max_px']
		);
		echo '<p class="description">';
		/* translators: %s: file size, such as 2 MB. */
		printf( esc_html__( 'This server accepts files up to %s. The editor shrinks larger photos before it sends them.', 'dsd-works-avatar-manager' ), esc_html( (string) size_format( wp_max_upload_size() ) ) );
		echo '</p>';
	}

	/**
	 * Prints the cleanup field.
	 */
	public static function field_cleanup(): void {
		printf(
			'<label><input type="checkbox" name="%1$s[cleanup]" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( Settings::OPTION ),
			checked( Settings::all()['cleanup'], true, false ),
			esc_html__( 'Also delete all avatars, uploaded avatar photos and settings', 'dsd-works-avatar-manager' ),
			esc_html__( 'Deactivating the plugin never deletes anything.', 'dsd-works-avatar-manager' )
		);
	}

	/**
	 * Prints the settings screen.
	 */
	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Avatar Manager', 'dsd-works-avatar-manager' ); ?></h1>
			<?php if ( ! get_option( 'show_avatars' ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'Avatars are turned off for this site, so none are shown.', 'dsd-works-avatar-manager' ); ?>
					<a href="<?php echo esc_url( admin_url( 'options-discussion.php#show_avatars' ) ); ?>"><?php esc_html_e( 'Turn on Show Avatars in Discussion settings', 'dsd-works-avatar-manager' ); ?></a>
				</p></div>
			<?php endif; ?>
			<p>
				<?php esc_html_e( 'Every avatar on this site comes from the site itself.', 'dsd-works-avatar-manager' ); ?>
				<a href="<?php echo esc_url( get_edit_profile_url() . '#dsdw-avatar' ); ?>"><?php esc_html_e( 'Change your own avatar', 'dsd-works-avatar-manager' ); ?></a>
				<?php if ( current_user_can( 'edit_users' ) ) : ?>
					| <a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Choose a user to edit', 'dsd-works-avatar-manager' ); ?></a>
				<?php endif; ?>
			</p>
			<form method="post" action="options.php">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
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
			printf( esc_html__( 'DSD Works Avatar Manager and these plugins both replace avatars, so people may see the wrong one: %s. Keep only one of them active.', 'dsd-works-avatar-manager' ), esc_html( implode( ', ', $names ) ) );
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
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'dsd-works-avatar-manager' ) . '</a>' );

		return $links;
	}

	/**
	 * Replaces the Gravatar note below the profile picture.
	 */
	public static function picture_description(): string {
		return '<a href="#dsdw-avatar">' . esc_html__( 'Change the avatar', 'dsd-works-avatar-manager' ) . '</a>';
	}

	/**
	 * Replaces the list of Gravatar defaults in Discussion settings. The stored value stays
	 * selected, so saving that screen does not change it.
	 *
	 * @return array<string, string>
	 */
	public static function avatar_defaults(): array {
		return array( (string) get_option( 'avatar_default', 'mystery' ) => __( 'Set under Settings > Avatar Manager', 'dsd-works-avatar-manager' ) );
	}

	/**
	 * Loads the editor on profile screens only.
	 *
	 * @param string $hook Current screen's hook.
	 */
	public static function assets( $hook ): void {
		if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'dsdw-avatar-editor', plugins_url( 'assets/css/editor.css', FILE ), array(), VERSION );
		wp_enqueue_script( 'dsdw-avatar-editor', plugins_url( 'assets/js/editor.js', FILE ), array( 'wp-api-fetch', 'wp-i18n', 'wp-a11y' ), VERSION, true );
		wp_set_script_translations( 'dsdw-avatar-editor', 'dsd-works-avatar-manager' );
	}

	/**
	 * Names of the three choices.
	 *
	 * @return array<string, string>
	 */
	private static function choice_labels(): array {
		return array(
			'photo'    => __( 'Upload a photo', 'dsd-works-avatar-manager' ),
			'monogram' => __( 'Create a monogram', 'dsd-works-avatar-manager' ),
			'portrait' => __( 'Choose a portrait', 'dsd-works-avatar-manager' ),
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
			'sans'    => __( 'Modern', 'dsd-works-avatar-manager' ),
			'serif'   => __( 'Classic', 'dsd-works-avatar-manager' ),
			'rounded' => __( 'Rounded', 'dsd-works-avatar-manager' ),
			'mono'    => __( 'Typewriter', 'dsd-works-avatar-manager' ),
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
		<div id="dsdw-avatar" class="dsdw-avatar" data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<h2><?php esc_html_e( 'Avatar', 'dsd-works-avatar-manager' ); ?></h2>
			<noscript><p><?php esc_html_e( 'Turn on JavaScript to change the avatar.', 'dsd-works-avatar-manager' ); ?></p></noscript>
			<div class="dsdw-layout">
				<div class="dsdw-preview">
					<div class="dsdw-preview-images">
						<img class="dsdw-preview-large" src="<?php echo esc_url( Resolver::user_url( $user->ID, 512 ) ); ?>" width="192" height="192" alt="<?php esc_attr_e( 'Avatar preview', 'dsd-works-avatar-manager' ); ?>">
						<img class="dsdw-preview-small" src="<?php echo esc_url( Resolver::user_url( $user->ID, 192 ) ); ?>" width="48" height="48" alt="">
					</div>
					<p class="dsdw-current"><?php esc_html_e( 'Saved:', 'dsd-works-avatar-manager' ); ?> <strong><?php echo esc_html( describe_choice( $choice ) ); ?></strong></p>
					<p class="dsdw-actions">
						<button type="button" class="button button-primary dsdw-save" disabled><?php esc_html_e( 'Save avatar', 'dsd-works-avatar-manager' ); ?></button>
						<button type="button" class="button dsdw-reset" <?php disabled( null === $choice ); ?>><?php esc_html_e( 'Reset to default', 'dsd-works-avatar-manager' ); ?></button>
					</p>
					<p class="dsdw-status" role="status"></p>
					<p class="description"><?php esc_html_e( 'Avatars are public. Anyone who can see your comments or posts can see yours.', 'dsd-works-avatar-manager' ); ?></p>
				</div>

				<div class="dsdw-editor">
					<?php if ( ! $allowed ) : ?>
						<p><?php esc_html_e( 'This site does not let people choose their own avatar.', 'dsd-works-avatar-manager' ); ?></p>
					<?php endif; ?>

					<fieldset class="dsdw-choices">
						<legend class="screen-reader-text"><?php esc_html_e( 'Kind of avatar', 'dsd-works-avatar-manager' ); ?></legend>
						<?php foreach ( $allowed as $type ) : ?>
							<label class="dsdw-choice">
								<input type="radio" form="dsdw-avatar-form" name="dsdw-choice" value="<?php echo esc_attr( $type ); ?>" autocomplete="off">
								<span><?php echo esc_html( $labels[ $type ] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<div class="dsdw-panel" data-panel="photo" hidden>
						<p>
							<label for="dsdw-photo"><?php esc_html_e( 'Photo file', 'dsd-works-avatar-manager' ); ?></label><br>
							<input type="file" id="dsdw-photo" accept="<?php echo esc_attr( implode( ',', $mimes ) ); ?>" aria-describedby="dsdw-photo-help">
						</p>
						<p class="description" id="dsdw-photo-help"><?php esc_html_e( 'JPEG, PNG or WebP. Location and camera details are removed.', 'dsd-works-avatar-manager' ); ?></p>
						<div class="dsdw-crop" hidden>
							<canvas class="dsdw-crop-area" width="560" height="560" aria-hidden="true"></canvas>
							<div class="dsdw-crop-controls">
								<p><?php esc_html_e( 'Drag the photo or use the sliders.', 'dsd-works-avatar-manager' ); ?></p>
								<p><label for="dsdw-zoom"><?php esc_html_e( 'Zoom', 'dsd-works-avatar-manager' ); ?></label><input type="range" id="dsdw-zoom" min="100" max="400" value="100"></p>
								<p><label for="dsdw-pan-x"><?php esc_html_e( 'Left to right', 'dsd-works-avatar-manager' ); ?></label><input type="range" id="dsdw-pan-x" min="0" max="100" value="50"></p>
								<p><label for="dsdw-pan-y"><?php esc_html_e( 'Top to bottom', 'dsd-works-avatar-manager' ); ?></label><input type="range" id="dsdw-pan-y" min="0" max="100" value="50"></p>
								<p><button type="button" class="button dsdw-remove-photo"><?php esc_html_e( 'Remove photo', 'dsd-works-avatar-manager' ); ?></button></p>
							</div>
						</div>
					</div>

					<div class="dsdw-panel" data-panel="monogram" hidden>
						<p>
							<label for="dsdw-initials"><?php esc_html_e( 'Initials', 'dsd-works-avatar-manager' ); ?></label><br>
							<input type="text" id="dsdw-initials" class="small-text" autocomplete="off" maxlength="60" value="<?php echo esc_attr( $is_mono ? $choice['initials'] : Monogram::from_user( $user ) ); ?>" aria-describedby="dsdw-initials-help">
							<span class="description" id="dsdw-initials-help"><?php esc_html_e( 'One to three characters', 'dsd-works-avatar-manager' ); ?></span>
						</p>
						<fieldset>
							<legend><?php esc_html_e( 'Lettering', 'dsd-works-avatar-manager' ); ?></legend>
							<?php foreach ( $styles as $style => $name ) : ?>
								<label class="dsdw-style dsdw-style-<?php echo esc_attr( $style ); ?>"><input type="radio" form="dsdw-avatar-form" name="dsdw-style" value="<?php echo esc_attr( $style ); ?>" autocomplete="off" <?php checked( $is_mono ? $choice['style'] : $look['style'], $style ); ?>> <span><?php echo esc_html( $name ); ?></span></label>
							<?php endforeach; ?>
						</fieldset>
						<div class="dsdw-swatches" role="group" aria-label="<?php esc_attr_e( 'Color pairs', 'dsd-works-avatar-manager' ); ?>">
							<?php foreach ( Monogram::PALETTE as $i => $pair ) : ?>
								<button type="button" class="dsdw-swatch" data-background="<?php echo esc_attr( $pair[0] ); ?>" data-color="<?php echo esc_attr( $pair[1] ); ?>" style="background:<?php echo esc_attr( $pair[0] ); ?>;color:<?php echo esc_attr( $pair[1] ); ?>">
									<span aria-hidden="true">A</span>
									<?php /* translators: %d: number of a color pair. */ ?>
									<span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Color pair %d', 'dsd-works-avatar-manager' ), $i + 1 ) ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
						<p class="dsdw-colors">
							<label for="dsdw-background"><?php esc_html_e( 'Background', 'dsd-works-avatar-manager' ); ?></label>
							<input type="color" id="dsdw-background" autocomplete="off" value="<?php echo esc_attr( $is_mono ? $choice['background'] : $look['background'] ); ?>">
							<label for="dsdw-color"><?php esc_html_e( 'Letters', 'dsd-works-avatar-manager' ); ?></label>
							<input type="color" id="dsdw-color" autocomplete="off" value="<?php echo esc_attr( $is_mono ? $choice['color'] : $look['color'] ); ?>">
						</p>
						<p class="dsdw-problem" role="alert"></p>
					</div>

					<div class="dsdw-panel" data-panel="portrait" hidden>
						<p>
							<label for="dsdw-search"><?php esc_html_e( 'Search portraits', 'dsd-works-avatar-manager' ); ?></label><br>
							<input type="search" id="dsdw-search" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'glasses, curly, beard', 'dsd-works-avatar-manager' ); ?>">
						</p>
						<fieldset class="dsdw-grid">
							<legend class="screen-reader-text"><?php esc_html_e( 'Portrait', 'dsd-works-avatar-manager' ); ?></legend>
							<?php foreach ( Portraits::all() as $id => $name ) : ?>
								<label class="dsdw-portrait" title="<?php echo esc_attr( $name ); ?>">
									<input type="radio" form="dsdw-avatar-form" name="dsdw-portrait" value="<?php echo esc_attr( $id ); ?>" autocomplete="off" data-large="<?php echo esc_url( Portraits::url( $id, 512 ) ); ?>" <?php checked( $choice['portrait'] ?? '', $id ); ?>>
									<img src="<?php echo esc_url( Portraits::url( $id, 192 ) ); ?>" width="96" height="96" alt="<?php echo esc_attr( $name ); ?>" loading="lazy">
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="dsdw-none" hidden><?php esc_html_e( 'No portrait matches. Try another word.', 'dsd-works-avatar-manager' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
