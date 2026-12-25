<?php
/**
 * Appearance > Set up your site: the full-page wizard, the dashboard notice and plugin links.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Admin;

use WbcomDemo\Core\Engine;
use WbcomDemo\Core\State;
use WbcomDemo\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens. Admins only.
 */
final class Page {

	public const SLUG    = 'wbcom-demo';
	public const MENU    = 'wbcom-designs'; // The Wbcom Designs menu that Wbcom Essential and the other Wbcom plugins share.
	private const NOTICE = 'wbcom_demo_notice_dismissed';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 ); // After the plugins that own the shared menu.
		add_action( 'load-toplevel_page_' . self::MENU, array( self::class, 'open' ), 5 ); // Before Essential sends it to its own panel.
		add_action( 'admin_init', array( self::class, 'clear_redirects' ), 0 );
		add_action( 'admin_init', array( self::class, 'old_link' ) );
		add_action( 'admin_init', array( self::class, 'to_demo_data' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'wp_ajax_wbcom_demo_dismiss', array( self::class, 'dismiss' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WBCOM_DEMO_FILE ), array( self::class, 'links' ) );
	}

	/**
	 * Wizard URL.
	 *
	 * @param string $view Optional view (finish).
	 */
	public static function url( string $view = '' ): string {
		$args = array( 'page' => self::SLUG );
		if ( $view ) {
			$args['view'] = $view;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Asset version: the plugin version plus the file's change time, so a browser never keeps a stale copy
	 * after an update (or a hotfix that keeps the version).
	 *
	 * @param string $rel Path under the plugin folder.
	 */
	private static function ver( string $rel ): string {
		$time = @filemtime( WBCOM_DEMO_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file falls back to the version.
		return WBCOM_DEMO_VERSION . ( $time ? '.' . $time : '' );
	}

	/**
	 * Wbcom Designs > Assistant, first in the shared menu; the menu itself only when no other Wbcom plugin added it.
	 * The old Appearance and Tools entries stay registered (so their links still open) but are not listed.
	 */
	public static function menu(): void {
		global $admin_page_hooks;
		$own = empty( $admin_page_hooks[ self::MENU ] );
		if ( $own ) {
			add_menu_page( 'Wbcom Designs', 'Wbcom Designs', Plugin::CAP, self::MENU, '__return_null', 'dashicons-screenoptions', 58.5 );
		}
		$hook = add_submenu_page( self::MENU, __( 'Wbcom Assistant', 'wbcom-demo-installer' ), __( 'Assistant', 'wbcom-demo-installer' ), Plugin::CAP, self::SLUG, array( self::class, 'render' ), 0 );
		if ( $own ) {
			remove_submenu_page( self::MENU, self::MENU ); // WordPress copies the parent in as a first item; the Assistant is the menu's home.
		}
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'load' ) );
		}
		add_theme_page( __( 'Set up your site', 'wbcom-demo-installer' ), '', Plugin::CAP, self::SLUG, '__return_null' );
		add_management_page( __( 'Demo data', 'wbcom-demo-installer' ), '', Plugin::CAP, self::SLUG . '-data', '__return_null' );
		remove_submenu_page( 'themes.php', self::SLUG );
		remove_submenu_page( 'tools.php', self::SLUG . '-data' );
	}

	/**
	 * A click on "Wbcom Designs" itself opens the Assistant.
	 */
	public static function open(): void {
		if ( current_user_can( Plugin::CAP ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/**
	 * Tools > Demo data opens the wizard's Finish screen, where the owner chooses what to remove.
	 */
	public static function to_demo_data(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		if ( ! isset( $_GET['page'] ) || self::SLUG . '-data' !== $_GET['page'] || wp_doing_ajax() || ! current_user_can( Plugin::CAP ) ) {
			return;
		}
		wp_safe_redirect( self::url( 'data' ) );
		exit;
	}

	/**
	 * Plugins screen link.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Set up your site', 'wbcom-demo-installer' ) . '</a>' );
		return $links;
	}

	/**
	 * Products send the admin to their own setup wizard on the first admin page after activation. When that page
	 * is this wizard, the owner chose to set the site up here, so those one-time redirects are cleared first.
	 * Each product's own wizard stays available from its menu.
	 *
	 * Runs at plugins_loaded priority 0 (Learnomy redirects from its own plugins_loaded callback) with the
	 * built-in providers, and again at admin_init for providers that add-ons register.
	 */
	public static function clear_redirects(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		if ( ! is_admin() || ! isset( $_GET['page'] ) || ! in_array( $_GET['page'], array( self::SLUG, self::SLUG . '-data' ), true ) || wp_doing_ajax() || ! current_user_can( Plugin::CAP ) ) {
			return;
		}
		$providers = did_action( 'admin_init' ) || doing_action( 'admin_init' ) ? \WbcomDemo\Core\Registry::all() : \WbcomDemo\Core\Registry::builtin_providers();
		foreach ( $providers as $provider ) {
			$provider->clear_redirects();
		}
	}

	/**
	 * Appearance > Set up your site, from an older link or a theme's "Build this site" button, opens the Assistant.
	 */
	public static function old_link(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		if ( ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] || 'admin.php' === $GLOBALS['pagenow'] || wp_doing_ajax() || ! current_user_can( Plugin::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$keep = array_map( 'sanitize_key', wp_unslash( array_intersect_key( $_GET, array_flip( array( 'view', 'demo' ) ) ) ) );
		wp_safe_redirect( add_query_arg( $keep, self::url() ) );
		exit;
	}

	/**
	 * The Assistant's screen: its assets, and no other plugin's notices over it.
	 */
	public static function load(): void {
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		add_filter( 'admin_body_class', static fn( $classes ) => $classes . ' wdi-screen' );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * The app inside the normal admin screen; assets/js/wizard.js renders into #wdi-app.
	 */
	public static function render(): void {
		include WBCOM_DEMO_DIR . 'src/Admin/view.php';
	}

	/**
	 * The Assistant's styles, script and settings.
	 */
	public static function assets(): void {
		wp_enqueue_style( 'wbcom-demo', WBCOM_DEMO_URL . 'assets/css/wizard.css', array(), self::ver( 'assets/css/wizard.css' ) );
		wp_style_add_data( 'wbcom-demo', 'rtl', 'replace' );
		// Wbcom Essential's own block code, so the wizard can build its hero, stats and call to action for the
		// designed home page exactly as the editor saves them.
		$deps = array( 'wp-api-fetch', 'wp-i18n' );
		foreach ( \WbcomDemo\Providers\Theme::ESSENTIAL as $name ) {
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
			if ( $type ) {
				$deps = array_merge( $deps, array( 'wp-blocks' ), (array) $type->editor_script_handles );
			}
		}
		if ( in_array( 'wp-blocks', $deps, true ) ) {
			// What the block editor hands its blocks from block.json (title, attributes): without it they do not register.
			$defs = array_intersect_key( get_block_editor_server_block_settings(), array_flip( \WbcomDemo\Providers\Theme::ESSENTIAL ) );
			wp_add_inline_script( 'wp-blocks', 'wp.blocks.unstable__bootstrapServerSideBlockDefinitions(' . wp_json_encode( $defs ) . ');' );
		}
		wp_enqueue_script( 'wbcom-demo', WBCOM_DEMO_URL . 'assets/js/wizard.js', array_values( array_unique( $deps ) ), self::ver( 'assets/js/wizard.js' ), true );
		wp_set_script_translations( 'wbcom-demo', 'wbcom-demo-installer' );
		// The site and its demo state ride in the page, as the block editor preloads its data, so the Assistant
		// opens complete instead of showing an empty box while it asks for them.
		$preload = array_reduce( array( '/' . \WbcomDemo\Rest\Controller::NS . '/site' ), 'rest_preload_api_request', array() );
		wp_add_inline_script( 'wp-api-fetch', sprintf( 'wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( %s ) );', wp_json_encode( $preload ) ), 'after' );
		$home = array(
			'url'   => admin_url(),
			'label' => __( 'Go to dashboard', 'wbcom-demo-installer' ),
		);
		/**
		 * Where the done screens send the owner (Go to dashboard by default), e.g. back to the theme's own setup screen.
		 *
		 * @param array<string,string> $back Admin URL ('url') and link text ('label').
		 */
		$back = wp_parse_args( array_filter( (array) apply_filters( 'wbcom_demo_return', $home ) ), $home );
		$back = array(
			'url'   => wp_validate_redirect( (string) $back['url'], admin_url() ),
			'label' => (string) $back['label'],
		);
		wp_localize_script(
			'wbcom-demo',
			'wbcomDemo',
			array(
				'dashboard' => admin_url(),
				'back'      => $back['url'],
				'backLabel' => $back['label'],
				'home'      => home_url( '/' ),
				// Product marks from the Wbcom brand kit, by product id; a product without one keeps its icon.
				'marks'     => array_combine(
					array_map( static fn( $f ) => basename( $f, '.svg' ), (array) glob( WBCOM_DEMO_DIR . 'assets/img/products/*.svg' ) ),
					array_map( static fn( $f ) => WBCOM_DEMO_URL . 'assets/img/products/' . basename( $f ), (array) glob( WBCOM_DEMO_DIR . 'assets/img/products/*.svg' ) )
				),
				'customize' => admin_url( 'customize.php' ),
				'users'     => admin_url( 'user-new.php' ),
				'plugins'   => admin_url( 'plugins.php' ),
				'upload'    => admin_url( 'plugin-install.php?tab=upload' ),
				// The Wbcom Essential block code on this page; when the wizard updates Essential it reloads first.
				'essential' => defined( 'WBCOM_ESSENTIAL_VERSION' ) ? (string) WBCOM_ESSENTIAL_VERSION : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'view'      => isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '',
				// A demo to open on, from a theme's "Build this site" link: a gallery demo id or a purpose; the wizard ignores unknown ones.
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'demo'      => isset( $_GET['demo'] ) ? sanitize_key( wp_unslash( $_GET['demo'] ) ) : '',
				// The film on taking a demo site live, linked from the ready screen.
				'goLive'    => \WbcomDemo\Core\Demos::GO_LIVE,
			)
		);
	}

	/**
	 * Whether an active product has not finished its own setup, read from the setup-complete flag its provider
	 * declares in settings() (an option ending in setup_complete, or a setup_complete key of an array option).
	 */
	private static function product_setup_pending(): bool {
		foreach ( \WbcomDemo\Core\Registry::all() as $provider ) {
			if ( ! $provider->available() ) {
				continue;
			}
			foreach ( $provider->settings() as $option => $value ) {
				if ( str_ends_with( (string) $option, 'setup_complete' ) && ! get_option( (string) $option ) ) {
					return true;
				}
				if ( is_array( $value ) && array_key_exists( 'setup_complete', $value ) && empty( ( (array) get_option( (string) $option ) )['setup_complete'] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * One-time Dashboard notice after activation, until dismissed or a demo exists. One start-up message at a
	 * time: it waits while an active product still has its own setup to finish.
	 */
	public static function notice(): void {
		if ( ! current_user_can( Plugin::CAP ) || get_user_meta( get_current_user_id(), self::NOTICE, true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id || State::IDLE !== ( new State() )->get( 'status' ) || self::product_setup_pending() ) {
			return;
		}
		// Show it when a demo can be built now, and also when the wizard can install what is missing (a Reign
		// add-on's plugin): that owner has nothing supported active yet and needs the way in most.
		$site    = Engine::site();
		$missing = array_filter( (array) $site['catalog'], static fn( array $c ): bool => ! empty( $c['needed_by'] ) && 'active' !== $c['state'] && $c['can'] );
		if ( ! $site['recipes'] && ! $missing ) {
			return;
		}
		wp_enqueue_style( 'wbcom-demo-notice', WBCOM_DEMO_URL . 'assets/css/notice.css', array(), self::ver( 'assets/css/notice.css' ) );
		wp_style_add_data( 'wbcom-demo-notice', 'rtl', 'replace' );
		wp_enqueue_script( 'wbcom-demo-notice', WBCOM_DEMO_URL . 'assets/js/notice.js', array(), self::ver( 'assets/js/notice.js' ), true );
		wp_localize_script(
			'wbcom-demo-notice',
			'wbcomDemoNotice',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wbcom_demo_dismiss' ),
			)
		);
		?>
		<div class="notice wbcom-demo-notice" data-wbcom-demo-notice>
			<div class="wbcom-demo-notice__body">
				<p class="wbcom-demo-notice__title"><?php esc_html_e( 'See your site with sample content', 'wbcom-demo-installer' ); ?></p>
				<p><?php esc_html_e( 'Set up a believable demo with 20 sample people in a few minutes, and install the plugins it needs. Remove the samples whenever you like and keep your setup.', 'wbcom-demo-installer' ); ?></p>
				<p class="wbcom-demo-notice__actions">
					<a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Set up your site', 'wbcom-demo-installer' ); ?></a>
					<button type="button" class="button-link" data-wbcom-demo-dismiss><?php esc_html_e( 'Not now', 'wbcom-demo-installer' ); ?></button>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Dismiss the notice for this admin.
	 */
	public static function dismiss(): void {
		check_ajax_referer( 'wbcom_demo_dismiss' );
		if ( ! current_user_can( Plugin::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::NOTICE, 1 );
		wp_send_json_success();
	}
}
