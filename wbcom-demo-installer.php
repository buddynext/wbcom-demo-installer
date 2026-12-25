<?php
/**
 * Plugin Name:       Wbcom Assistant
 * Plugin URI:        https://wbcomdesigns.com/downloads/wbcom-demo-installer/
 * Description:       Set up a believable demo across your Wbcom products from one screen, then remove the samples and keep your setup.
 * Version:           1.3.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Wbcom Designs
 * Author URI:        https://wbcomdesigns.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wbcom-demo-installer
 * Domain Path:       /languages
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

define( 'WBCOM_DEMO_VERSION', '1.3.0' );
define( 'WBCOM_DEMO_FILE', __FILE__ );
define( 'WBCOM_DEMO_DIR', plugin_dir_path( __FILE__ ) );
define( 'WBCOM_DEMO_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, 'WbcomDemo\\' ) ) {
			return;
		}
		$file = WBCOM_DEMO_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, 10 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// Automatic updates from the Wbcom store, the same way as Jetonomy and BuddyNext: the EDD Software Licensing SDK with
// a preset free key, so the owner never enters a licence. Licensing gates updates only, never a feature.
define( 'WBCOM_DEMO_LICENCE_HOST', 'https://updates.wbcomdesigns.com' );
define( 'WBCOM_DEMO_EDD_ITEM_ID', 1635604 );
define( 'WBCOM_DEMO_FREE_LICENSE_KEY', 'wbcomassistantfree9f2c8a4e7d1b6c3f0a5e8d2b4c7f1a69' );

add_action(
	'edd_sl_sdk_registry',
	static function ( $registry ): void {
		$registry->register(
			array(
				'id'           => 'wbcom-demo-installer',
				'url'          => WBCOM_DEMO_LICENCE_HOST,
				'fallback_url' => 'https://wbcomdesigns.com',
				'item_id'      => WBCOM_DEMO_EDD_ITEM_ID,
				'version'      => WBCOM_DEMO_VERSION,
				'file'         => WBCOM_DEMO_FILE,
				'license'      => WBCOM_DEMO_FREE_LICENSE_KEY,
			)
		);
	}
);

// Activate the preset key once per site so the store authorises update downloads for this domain (Jetonomy's way).
// At most one try per 12 hours until it succeeds, with a short timeout, so an offline server never slows the admin.
// Define WBCOM_DEMO_NO_LICENSE_PHONE_HOME to turn the call off (air-gapped sites, tests).
add_action(
	'admin_init',
	static function (): void {
		if ( ( defined( 'WBCOM_DEMO_NO_LICENSE_PHONE_HOME' ) && WBCOM_DEMO_NO_LICENSE_PHONE_HOME ) || get_option( 'wbcom_demo_preset_activated' )
			|| get_transient( 'wbcom_demo_preset_backoff' ) || ! class_exists( '\\EasyDigitalDownloads\\Updater\\Requests\\API' ) ) {
			return;
		}
		set_transient( 'wbcom_demo_preset_backoff', 1, 12 * HOUR_IN_SECONDS );
		update_option( 'wbcom-demo-installer_license_key', WBCOM_DEMO_FREE_LICENSE_KEY, false ); // Where the SDK reads it.
		\EasyDigitalDownloads\Updater\Requests\API::set_fallback( WBCOM_DEMO_LICENCE_HOST, 'https://wbcomdesigns.com' );
		$cap  = static fn( array $args ): array => array( 'timeout' => 5 ) + $args;
		add_filter( 'http_request_args', $cap );
		$body = ( new \EasyDigitalDownloads\Updater\Requests\API( WBCOM_DEMO_LICENCE_HOST ) )->make_request(
			array(
				'edd_action' => 'activate_license',
				'license'    => WBCOM_DEMO_FREE_LICENSE_KEY,
				'item_id'    => WBCOM_DEMO_EDD_ITEM_ID,
			)
		);
		remove_filter( 'http_request_args', $cap );
		if ( 'valid' === ( $body->license ?? '' ) ) {
			update_option( 'wbcom_demo_preset_activated', 1, false );
		}
	}
);

// There is no licence for the owner to manage: drop the SDK's "Manage License" link on the Plugins screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $actions ) {
		unset( $actions['edd_sdk_manage'] );
		return $actions;
	},
	101
);

// Load the SDK only when it is complete: a package without libs/edd-sl-sdk/src would fatal inside the SDK, so a broken
// copy only turns updates off (WB Listora shipped one once).
if ( file_exists( WBCOM_DEMO_DIR . 'libs/edd-sl-sdk/edd-sl-sdk.php' ) && file_exists( WBCOM_DEMO_DIR . 'libs/edd-sl-sdk/src/Versions.php' ) ) {
	require_once WBCOM_DEMO_DIR . 'libs/edd-sl-sdk/edd-sl-sdk.php';
}

// Package Signatures: each update package must carry the Wbcom release signature. Warn mode logs the result
// (option package_signatures_log) and installs either way, like every other Wbcom product.
if ( file_exists( WBCOM_DEMO_DIR . 'libs/package-signatures/package-signatures.php' ) ) {
	require_once WBCOM_DEMO_DIR . 'libs/package-signatures/package-signatures.php';
	package_signatures_register(
		array(
			'product'  => 'wbcom-demo-installer',
			'plugin'   => plugin_basename( __FILE__ ),
			'hosts'    => array( 'wbcomdesigns.com', 'updates.wbcomdesigns.com' ),
			'keys'     => array( 'wbcom-2026-1' => 'kr+2P1WqRbENpZw0BXZmwFnA2tMLi6MlHbBa6jB13U4=' ),
			'mode'     => 'warn',
			'fallback' => 'https://wbcomdesigns.com/package-signatures/{product}/{version}/',
		)
	);
}

register_activation_hook( __FILE__, array( 'WbcomDemo\\Core\\Ledger', 'install' ) );
// Before products that redirect to their own setup wizard from plugins_loaded; see Admin\Page::clear_redirects().
add_action( 'plugins_loaded', array( 'WbcomDemo\\Admin\\Page', 'clear_redirects' ), 0 );
add_action( 'plugins_loaded', array( 'WbcomDemo\\Plugin', 'boot' ), 20 );

/**
 * Where the demo stands, for a theme's or plugin's own screens: status (idle, building, built, finishing or
 * finished), demo_id (gallery demo id), demo_label, built_at and finished_at (UTC), samples_left (sample items
 * still on the site; 0 = taken live). Read this, not the wbcom_demo_state option.
 *
 * @return array{status:string,demo_id:string,demo_label:string,built_at:string,finished_at:string,samples_left:int}
 */
function wbcom_demo_status(): array {
	return \WbcomDemo\Core\State::summary();
}

/**
 * The demos for the active theme, for a theme's own setup screen: featured cards first, each with id, name, desc,
 * group, purpose, featured, state (ready, fixable, blocked or conflict), image, preview, film (id, length), needs and
 * optional (label, kind, action install|upload|ask, url) and url (opens
 * the wizard on it); plus go_live, the film on taking a demo site live. Render tiles from this, not a copied list.
 *
 * @return array{demos:array<int,array<string,mixed>>,go_live:array{id:string,length:string}}
 */
function wbcom_demo_list(): array {
	return \WbcomDemo\Core\Demos::listing();
}
