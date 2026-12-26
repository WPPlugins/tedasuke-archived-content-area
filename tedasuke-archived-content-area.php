<?php
/**
 * Plugin Name:       Tedasuke Archived Content Area
 * Description:       Keeps old posts and pages in a dedicated archive area: archived content moves under one URL, shows a dated notice, and is locked against edits, with a fingerprint showing its text has not changed since it was archived.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            tedasuke
 * Author URI:        https://profiles.wordpress.org/tedasuke/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tedasuke-archived-content-area
 *
 * @package Tedasuke_Archived_Content_Area
 */

defined( 'ABSPATH' ) || exit;

define( 'TDKACA_VERSION', '1.0.0' );
define( 'TDKACA_FILE', __FILE__ );
define( 'TDKACA_DIR', plugin_dir_path( __FILE__ ) );

require_once TDKACA_DIR . 'includes/class-tdkaca-settings.php';
require_once TDKACA_DIR . 'includes/class-tdkaca-archive.php';
require_once TDKACA_DIR . 'includes/class-tdkaca-area.php';

TDKACA_Archive::register();
TDKACA_Area::register();

if ( is_admin() ) {
	require_once TDKACA_DIR . 'includes/class-tdkaca-admin.php';
	TDKACA_Admin::register();
}
