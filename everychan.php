<?php
/**
 * Plugin Name: EveryChan Chat Widget
 * Description: Connect your EveryChan workspace and display its chat widget on your website.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: EveryChan
 * Author URI: https://everychan.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: everychan-chat-widget
 */

namespace EveryChan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '1.0.0';
const OPTION  = 'everychan_settings';
const CONNECTION = 'everychan_connection';

function origins( $region ) {
	$hosts = array(
		'us' => array( 'https://app.everychan.com', 'https://everychan.com' ),
		'eu' => array( 'https://app.eu.everychan.com', 'https://eu.everychan.com' ),
		'sg' => array( 'https://app.sg.everychan.com', 'https://sg.everychan.com' ),
	);
	// Staging is a developer-only constant, never a URL supplied through settings or the callback.
	if ( defined( 'EVERYCHAN_ENVIRONMENT' ) && 'staging' === EVERYCHAN_ENVIRONMENT ) {
		return array( 'https://everychan-app.dashka.io', 'https://everychan.dashka.io' );
	}
	return $hosts[ $region ] ?? null;
}

function regions() {
	return array( 'us' => __( 'United States', 'everychan-chat-widget' ), 'eu' => __( 'European Union', 'everychan-chat-widget' ), 'sg' => __( 'Singapore', 'everychan-chat-widget' ) );
}

function token() {
	return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
}

function valid_token( $value ) {
	return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{43}$/D', $value );
}

function pending_key() {
	return 'everychan_pending_' . get_current_user_id();
}

function callback_url() {
	return add_query_arg( 'action', 'everychan_callback', admin_url( 'admin-post.php' ) );
}

function settings_url() {
	return admin_url( 'options-general.php?page=everychan' );
}

function require_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage EveryChan.', 'everychan-chat-widget' ), '', array( 'response' => 403 ) );
	}
}

function redirect_notice( $notice ) {
	wp_safe_redirect( add_query_arg( 'everychan_notice', $notice, settings_url() ) );
	exit;
}

function api_request( $region, $endpoint, $body ) {
	$hosts = origins( $region );
	if ( ! $hosts ) {
		return new \WP_Error( 'everychan_region', __( 'Choose a valid account region.', 'everychan-chat-widget' ) );
	}
	$response = wp_remote_post(
		$hosts[0] . '/api/connectors/wordpress/' . $endpoint,
		array(
			'timeout' => 15,
			'redirection' => 0,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body' => wp_json_encode( $body ),
			'limit_response_size' => 16384,
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $data['data'] ?? null ) ) {
		return new \WP_Error( 'everychan_request', __( 'EveryChan could not complete the connection. Please try again.', 'everychan-chat-widget' ) );
	}
	return $data['data'];
}

function connect() {
	require_admin();
	check_admin_referer( 'everychan_connect' );
	$region = isset( $_POST['region'] ) && is_string( $_POST['region'] ) ? sanitize_key( wp_unslash( $_POST['region'] ) ) : '';
	if ( ! isset( regions()[ $region ] ) || 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) || 'https' !== wp_parse_url( callback_url(), PHP_URL_SCHEME ) ) {
		redirect_notice( 'https_region' );
	}
	$state    = token();
	$verifier = token();
	$body     = array(
		'siteUrl' => home_url( '/' ),
		'callbackUrl' => callback_url(),
		'state' => $state,
		'challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
	);
	$data = api_request( $region, 'start', $body );
	if ( is_wp_error( $data ) || ! valid_token( $data['requestId'] ?? null ) ) {
		redirect_notice( 'failed' );
	}
	update_option( 'everychan_region', $region, false );
	set_transient(
		pending_key(),
		array( 'state' => $state, 'verifier' => $verifier, 'requestId' => $data['requestId'], 'region' => $region, 'callbackUrl' => callback_url(), 'session' => hash( 'sha256', wp_get_session_token() ) ),
		10 * MINUTE_IN_SECONDS
	);
	$hosts = origins( $region );
	// The destination is derived exclusively from the built-in regional allowlist.
	wp_redirect( $hosts[0] . '/connectors/wordpress?requestId=' . rawurlencode( $data['requestId'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	exit;
}

function valid_config( $config, $region ) {
	$uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';
	return is_array( $config ) && ( $config['region'] ?? null ) === $region && isset( regions()[ $region ] )
		&& is_string( $config['workspaceId'] ?? null ) && preg_match( $uuid, $config['workspaceId'] )
		&& is_string( $config['workspaceName'] ?? null ) && strlen( $config['workspaceName'] ) <= 1000
		&& array_key_exists( 'teamId', $config ) && array_key_exists( 'teamName', $config )
		&& ( ( null === $config['teamId'] && null === $config['teamName'] )
			|| ( is_string( $config['teamId'] ) && preg_match( $uuid, $config['teamId'] ) && is_string( $config['teamName'] ) && strlen( $config['teamName'] ) <= 1000 ) );
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Cross-origin setup uses one-time state and a login-session-bound verifier, not a WordPress form nonce.
function callback() {
	auth_redirect();
	require_admin();
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	$pending = get_transient( pending_key() );
	// State and the initiating login session protect this cross-origin GET in place of a WP nonce.
	$state = isset( $_GET['state'] ) && is_string( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	if ( ! is_array( $pending ) || ! valid_token( $state ) || ! hash_equals( $pending['state'], $state )
		|| ! hash_equals( $pending['session'], hash( 'sha256', wp_get_session_token() ) ) || callback_url() !== $pending['callbackUrl'] ) {
		redirect_notice( 'expired' );
	}
	delete_transient( pending_key() );
	if ( isset( $_GET['error'] ) ) {
		redirect_notice( 'cancelled' );
	}
	$code = isset( $_GET['code'] ) && is_string( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
	if ( ! valid_token( $code ) ) {
		redirect_notice( 'expired' );
	}
	$data = api_request( $pending['region'], 'exchange', array( 'requestId' => $pending['requestId'], 'code' => $code, 'verifier' => $pending['verifier'], 'callbackUrl' => $pending['callbackUrl'] ) );
	if ( is_wp_error( $data ) || ! valid_config( $data, $pending['region'] ) ) {
		redirect_notice( 'failed' );
	}
	$config = array_intersect_key( $data, array_flip( array( 'region', 'workspaceId', 'workspaceName', 'teamId', 'teamName' ) ) );
	update_option( CONNECTION, $config, false );
	update_option( OPTION, array( 'enabled' => false ), false );
	redirect_notice( 'connected' );
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

function sanitize_settings( $input ) {
	// A posted form may only toggle loading, never replace the approved widget configuration.
	return array( 'enabled' => (bool) get_option( CONNECTION ) && is_array( $input ) && ! empty( $input['enabled'] ) );
}

function register_settings() {
	register_setting( 'everychan', OPTION, array( 'type' => 'array', 'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings', 'show_in_rest' => false ) );
}

function disconnect() {
	require_admin();
	check_admin_referer( 'everychan_disconnect' );
	delete_option( OPTION );
	delete_option( CONNECTION );
	clear_pending();
	redirect_notice( 'disconnected' );
}

function clear_pending() {
	global $wpdb;
	$patterns = array( $wpdb->esc_like( '_transient_everychan_pending_' ) . '%', $wpdb->esc_like( '_transient_timeout_everychan_pending_' ) . '%' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $patterns[0], $patterns[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	// Persistent object-cache transients do not appear in wp_options.
	delete_transient( pending_key() );
	foreach ( get_users( array( 'fields' => 'ID', 'capability' => 'manage_options' ) ) as $user_id ) {
		delete_transient( 'everychan_pending_' . $user_id );
	}
}

function enqueue_widget() {
	$settings = get_option( OPTION, array() );
	$config   = get_option( CONNECTION, null );
	if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || empty( $settings['enabled'] ) || ! valid_config( $config, $config['region'] ?? '' ) ) {
		return;
	}
	$hosts  = origins( $config['region'] );
	$widget = array( 'workspaceId' => $config['workspaceId'] );
	if ( $config['teamId'] ) {
		$widget['teamId'] = $config['teamId'];
	}
	wp_enqueue_script( 'everychan-widget', $hosts[1] . '/widget/widget.js', array(), null, array( 'strategy' => 'async', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Service owns widget updates.
	wp_add_inline_script( 'everychan-widget', 'window.everychan = window.everychan || ' . wp_json_encode( $widget, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
}

function menu() {
	add_options_page( __( 'EveryChan', 'everychan-chat-widget' ), __( 'EveryChan', 'everychan-chat-widget' ), 'manage_options', 'everychan', __NAMESPACE__ . '\\settings_page' );
}

function settings_link( $links ) {
	array_unshift( $links, '<a href="' . esc_url( settings_url() ) . '">' . esc_html__( 'Settings', 'everychan-chat-widget' ) . '</a>' );
	return $links;
}

function admin_styles( $hook ) {
	if ( 'settings_page_everychan' === $hook ) {
		wp_enqueue_style( 'everychan-admin', plugins_url( 'admin.css', __FILE__ ), array(), VERSION );
	}
}

function settings_page() {
	require_admin();
	$settings  = get_option( OPTION, array() );
	$config    = get_option( CONNECTION, null );
	$region    = get_option( 'everychan_region', 'us' );
	$connected = valid_config( $config, $config['region'] ?? '' );
	$enabled   = $connected && ! empty( $settings['enabled'] );
	$notices   = array(
		'connected' => __( 'Workspace connected. Your widget is still off. Review the settings below, then enable it when you’re ready.', 'everychan-chat-widget' ),
		'cancelled' => __( 'Connection cancelled. Your existing settings haven’t changed.', 'everychan-chat-widget' ),
		'expired' => __( 'This setup link is invalid or expired. Connect EveryChan again to start a new setup.', 'everychan-chat-widget' ),
		'failed' => __( 'Could not connect to EveryChan. Check your account region and try again. Your existing settings haven’t changed.', 'everychan-chat-widget' ),
		'https_region' => __( 'A valid account region and HTTPS website and admin URLs are required to connect EveryChan.', 'everychan-chat-widget' ),
		'disconnected' => __( 'EveryChan disconnected. Clear your page and CDN cache to remove the widget from cached pages.', 'everychan-chat-widget' ),
	);
	$notice = isset( $_GET['everychan_notice'] ) && is_string( $_GET['everychan_notice'] ) ? sanitize_key( wp_unslash( $_GET['everychan_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only key selects a fixed escaped message; it never changes settings.
	?>
	<div class="wrap everychan-settings">
		<h1><?php esc_html_e( 'EveryChan', 'everychan-chat-widget' ); ?> <?php if ( $connected ) : ?><span class="everychan-status"><?php echo $enabled ? esc_html__( 'Widget enabled', 'everychan-chat-widget' ) : esc_html__( 'Widget off', 'everychan-chat-widget' ); ?></span><?php endif; ?></h1>
		<?php settings_errors( 'everychan_settings' ); ?>
		<?php if ( isset( $notices[ $notice ] ) ) : ?><div class="notice notice-info"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div><?php endif; ?>
		<?php if ( $connected ) : ?>
			<section class="everychan-section">
				<h2><?php esc_html_e( 'Connected workspace', 'everychan-chat-widget' ); ?></h2>
				<table class="form-table" role="presentation"><tbody>
					<tr><th scope="row"><?php esc_html_e( 'Website', 'everychan-chat-widget' ); ?></th><td><?php echo esc_html( home_url( '/' ) ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Workspace', 'everychan-chat-widget' ); ?></th><td><?php echo esc_html( $config['workspaceName'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Team', 'everychan-chat-widget' ); ?></th><td><?php echo esc_html( $config['teamName'] ?? __( 'Use workspace routing', 'everychan-chat-widget' ) ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Account region', 'everychan-chat-widget' ); ?></th><td><?php echo esc_html( regions()[ $config['region'] ] ); ?></td></tr>
				</tbody></table>
				<p><a href="<?php echo esc_url( origins( $config['region'] )[0] . '/chat-widget' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open widget settings', 'everychan-chat-widget' ); ?></a></p>
				<details><summary><?php esc_html_e( 'Change connection', 'everychan-chat-widget' ); ?></summary><?php connect_form( $region ); ?></details>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="everychan-disconnect">
					<input type="hidden" name="action" value="everychan_disconnect"><?php wp_nonce_field( 'everychan_disconnect' ); ?>
					<button class="button-link-delete" type="submit"><?php esc_html_e( 'Disconnect', 'everychan-chat-widget' ); ?></button>
				</form>
			</section>
			<section class="everychan-section">
				<h2><?php esc_html_e( 'Website widget', 'everychan-chat-widget' ); ?></h2>
				<form method="post" action="options.php">
					<?php settings_fields( 'everychan' ); ?>
					<label for="everychan-enabled"><input type="checkbox" id="everychan-enabled" name="everychan_settings[enabled]" value="1" <?php checked( $enabled ); ?>> <strong><?php esc_html_e( 'Enable EveryChan on this site', 'everychan-chat-widget' ); ?></strong></label>
					<p class="description"><?php esc_html_e( 'Load the widget across public pages. It won’t appear in WordPress administration or on the login screen.', 'everychan-chat-widget' ); ?></p>
					<p><?php esc_html_e( 'Enabling loads scripts from EveryChan and sends visitor information, including page activity, to the selected region. Chat and consent settings are managed in EveryChan.', 'everychan-chat-widget' ); ?> <a href="https://everychan.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the privacy policy', 'everychan-chat-widget' ); ?></a></p>
					<?php submit_button(); ?>
				</form>
				<p class="description"><?php esc_html_e( 'After changing this setting, clear any page or CDN cache. Existing EveryChan domain restrictions still apply.', 'everychan-chat-widget' ); ?></p>
			</section>
			<p><?php esc_html_e( 'Disconnecting removes this site’s saved settings. It doesn’t delete conversations or change your EveryChan workspace.', 'everychan-chat-widget' ); ?></p>
		<?php else : ?>
			<section class="everychan-section"><h2><?php esc_html_e( 'Add the EveryChan Chat Widget to your website', 'everychan-chat-widget' ); ?></h2>
				<p><?php esc_html_e( 'Connect your EveryChan workspace to display its chat widget on this site. Manage the widget’s appearance and behavior in EveryChan.', 'everychan-chat-widget' ); ?></p>
				<?php connect_form( $region ); ?>
			</section>
			<h2><?php esc_html_e( 'Before you connect', 'everychan-chat-widget' ); ?></h2>
			<p><?php esc_html_e( 'You’ll need administrator access in WordPress and EveryChan. Remove any existing manual EveryChan installation to avoid conflicting widget settings.', 'everychan-chat-widget' ); ?></p>
			<p><a href="https://everychan.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn about EveryChan', 'everychan-chat-widget' ); ?></a> · <a href="https://everychan.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'everychan-chat-widget' ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}

function connect_form( $region ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="everychan_connect"><?php wp_nonce_field( 'everychan_connect' ); ?>
		<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="everychan-region"><?php esc_html_e( 'Account region', 'everychan-chat-widget' ); ?></label></th><td>
			<select id="everychan-region" name="region"><?php foreach ( regions() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $region, $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
			<p class="description"><?php esc_html_e( 'Choose the region where your EveryChan account is hosted.', 'everychan-chat-widget' ); ?></p>
		</td></tr></tbody></table>
		<p><?php esc_html_e( 'Connecting opens EveryChan to sign in and choose a workspace. The widget stays off until you enable it here.', 'everychan-chat-widget' ); ?></p>
		<?php submit_button( __( 'Connect EveryChan', 'everychan-chat-widget' ), 'primary', 'submit', false ); ?>
	</form>
	<?php
}

add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );
add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_styles' );
add_action( 'admin_post_everychan_connect', __NAMESPACE__ . '\\connect' );
add_action( 'admin_post_everychan_callback', __NAMESPACE__ . '\\callback' );
add_action( 'admin_post_nopriv_everychan_callback', __NAMESPACE__ . '\\callback' );
add_action( 'admin_post_everychan_disconnect', __NAMESPACE__ . '\\disconnect' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_widget' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\\settings_link' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\clear_pending' );
