<?php
/**
 * Removes the plugin's settings and the archived marks when the plugin is deleted.
 * The posts themselves are not changed.
 *
 * @package Tedasuke_Archived_Content_Area
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the data of the current site.
 */
function tdkaca_uninstall_site() {
	delete_option( 'tdkaca_settings' );
	foreach ( array( '_tdkaca_archived_at', '_tdkaca_archived_by', '_tdkaca_hash' ) as $tdkaca_key ) {
		delete_post_meta_by_key( $tdkaca_key );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $tdkaca_site_id ) {
		switch_to_blog( $tdkaca_site_id );
		tdkaca_uninstall_site();
		restore_current_blog();
	}
} else {
	tdkaca_uninstall_site();
}
