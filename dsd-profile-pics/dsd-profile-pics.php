<?php
/**
 * Plugin Name:       DSD Profile Pics – Local Avatars & Gravatar Alternative
 * Description:       Local avatars for every user: upload a photo, create a monogram or choose a portrait. Nothing is requested from Gravatar or any other outside service.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            DSD Works
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dsd-profile-pics
 * Domain Path:       /languages
 *
 * @package DSDWorks\ProfilePics
 */

namespace DSDWorks\ProfilePics;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const FILE    = __FILE__;
const DIR     = __DIR__;

require DIR . '/includes/class-settings.php';
require DIR . '/includes/class-portraits.php';
require DIR . '/includes/class-monogram.php';
require DIR . '/includes/class-photo.php';
require DIR . '/includes/class-store.php';
require DIR . '/includes/class-resolver.php';
require DIR . '/includes/class-auto-monograms.php';
require DIR . '/includes/class-rest.php';
require DIR . '/includes/class-privacy.php';
require DIR . '/includes/class-admin.php';
require DIR . '/includes/functions.php';

Resolver::hooks();
Store::hooks();
Auto_Monograms::hooks();
Rest::hooks();
Privacy::hooks();

if ( is_admin() ) {
	Admin::hooks();
}

register_activation_hook( __FILE__, array( Auto_Monograms::class, 'schedule' ) );
register_deactivation_hook( __FILE__, array( Auto_Monograms::class, 'unschedule' ) );
