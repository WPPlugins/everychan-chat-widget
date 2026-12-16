<?php
/** Remove EveryChan settings on uninstall, including separately configured multisite subsites. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function everychan_remove_site_settings() {
	global $wpdb;
	delete_option( 'everychan_settings' );
	delete_option( 'everychan_connection' );
	delete_option( 'everychan_region' );
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_everychan_pending_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $names as $name ) {
		delete_transient( substr( $name, strlen( '_transient_' ) ) );
	}
	// Persistent object-cache transients do not appear in wp_options.
	foreach ( get_users( array( 'fields' => 'ID', 'capability' => 'manage_options' ) ) as $user_id ) {
		delete_transient( 'everychan_pending_' . $user_id );
	}
}

if ( is_multisite() ) {
	$everychan_offset = 0;
	do {
		$everychan_sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $everychan_offset ) );
		foreach ( $everychan_sites as $everychan_site_id ) {
			switch_to_blog( $everychan_site_id );
			everychan_remove_site_settings();
			restore_current_blog();
		}
		$everychan_offset += 100;
	} while ( count( $everychan_sites ) === 100 );
} else {
	everychan_remove_site_settings();
}
