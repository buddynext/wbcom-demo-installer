<?php
/**
 * Bootstrap: wires quiet mode, the admin wizard, REST routes and WP-CLI.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/** Capability every screen, route and command requires. */
	public const CAP = 'manage_options';

	/**
	 * Hook everything up.
	 */
	public static function boot(): void {
		load_plugin_textdomain( 'wbcom-demo-installer', false, dirname( plugin_basename( WBCOM_DEMO_FILE ) ) . '/languages' );
		Core\Ledger::maybe_upgrade();
		Core\QuietMode::init();
		Ai\Pack::init();
		// Staged open-source photos are copied into the Media Library during the build; drop the staging copies.
		add_action( 'wbcom_demo_built', array( Ai\Photos::class, 'clean_up' ) );

		if ( is_admin() ) {
			Admin\Page::init();
		}
		add_action( 'rest_api_init', array( Rest\Controller::class, 'register' ) );
		Ai\Abilities::init();
		Core\Guide::init();
		add_action( 'update_option_theme_mods_' . get_option( 'stylesheet' ), array( Providers\Theme::class, 'logo_changed' ), 10, 2 );
		// BuddyNext posts an uploaded photo from a job that runs after the build step, so this cannot wait for a build.
		add_filter( 'pre_render_block', array( Providers\Eventonomy::class, 'list_after_next' ), 10, 2 );
		add_filter( 'buddynext_post_before_save', array( Providers\BuddyNext::class, 'date_photo_post' ), 5 );
		// Sample people's photos on sites without BuddyNext (issue #2). Late, so a product's own avatar wins.
		add_filter( 'pre_get_avatar_data', array( Providers\People::class, 'avatar_data' ), 20, 2 );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'wbcom-demo', Cli\Command::class );
		}
	}
}
