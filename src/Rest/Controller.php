<?php
/**
 * REST routes the wizard uses. Admin only.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Rest;

use WbcomDemo\Ai\Understand;
use WbcomDemo\Core\Engine;
use WbcomDemo\Core\Finisher;
use WbcomDemo\Core\Installer;
use WbcomDemo\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wbcom-demo/v1.
 */
final class Controller {

	public const NS = 'wbcom-demo/v1';

	/**
	 * Register routes.
	 */
	public static function register(): void {
		$auth = array( self::class, 'can' );
		register_rest_route(
			self::NS,
			'/site',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => static fn() => rest_ensure_response(
					array(
						'site'   => Engine::site(),
						'status' => Engine::status(),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/build',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'recipe'  => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'include' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'string' ),
					),
					'look'    => array(
						'type'    => 'string',
						'enum'    => array( 'demo', 'keep' ),
						'default' => 'demo',
					),
					'consent' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'name'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'tagline' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'brief'   => array(
						'type'    => 'object',
						'default' => array(),
					),
					'demo'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
				),
				'callback'            => static fn( \WP_REST_Request $r ) => rest_ensure_response(
					Engine::start_build( (string) $r['recipe'], array_map( 'sanitize_key', (array) $r['include'] ), (string) $r['look'], (bool) $r['consent'], (string) $r['name'], (string) $r['tagline'], (array) $r['brief'], (string) $r['demo'] )
				),
			)
		);
		// Add products to a finished demo (same as `wp wbcom-demo build --add`): the steps then run through /step, inside a
		// web request, for products that do not load under WP-CLI (PeepSo).
		register_rest_route(
			self::NS,
			'/add',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'include' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'string' ),
					),
				),
				'callback'            => static fn( \WP_REST_Request $r ) => rest_ensure_response(
					Engine::add_products( array_map( 'sanitize_key', (array) $r['include'] ) )
				),
			)
		);
		register_rest_route(
			self::NS,
			'/step',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => static fn() => rest_ensure_response( Engine::step() ),
			)
		);
		$finish_args = array(
			'mode'   => array(
				'type'    => 'string',
				'enum'    => array( 'keep', 'custom', 'all' ),
				'default' => 'keep',
			),
			'custom' => array(
				'type'    => 'object',
				'default' => array(),
			),
		);
		register_rest_route(
			self::NS,
			'/finish/preview',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => $finish_args,
				'callback'            => static fn( \WP_REST_Request $r ) => rest_ensure_response( Finisher::preview( (string) $r['mode'], self::custom( $r ) ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/finish',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => $finish_args,
				'callback'            => static fn( \WP_REST_Request $r ) => rest_ensure_response( Finisher::start( (string) $r['mode'], self::custom( $r ) ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/finish/resume',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => static fn() => rest_ensure_response( Finisher::resume() ),
			)
		);
		register_rest_route(
			self::NS,
			'/understand',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array( 'description' => self::description() ),
				'callback'            => static function ( \WP_REST_Request $r ) {
					$u = Understand::read( (string) $r['description'] );
					if ( is_wp_error( $u ) ) {
						return $u;
					}
					return $u['refuse'] || ! $u['readable'] ? \WbcomDemo\Ai\Ideas::none() : rest_ensure_response(
						array(
							'request'   => $u,
							'questions' => Understand::questions( $u ),
						) + Understand::lines( $u )
					);
				},
			)
		);
		register_rest_route(
			self::NS,
			'/ideas',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'description' => self::description(),
					'request'     => array( 'type' => 'object' ), // What /understand answered, checked again here.
					'answers'     => array( 'type' => 'object' ),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					$u     = is_array( $r['request'] ) ? Understand::answer( Understand::check( $r['request'] ), (array) $r['answers'] ) : null;
					$ideas = \WbcomDemo\Ai\Ideas::suggest( (string) $r['description'], $u );
					return is_wp_error( $ideas ) ? $ideas : rest_ensure_response( array( 'ideas' => $ideas ) + ( $u ? Understand::lines( $u ) : array() ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/install',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'id' => array(
						'type'              => 'string',
						'required'          => true,
						// A catalog id, or an update id such as update:plugin:reign-geodirectory/reign-geolocation.php
						// (Installer::install() accepts only ids its own lists hold).
						'pattern'           => '^[a-z0-9_:./-]+$',
						'validate_callback' => 'rest_validate_request_arg', // A custom sanitizer replaces core's check of the limits above.
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					// One product per request: its activation runs here, and it boots on the next request.
					$done = Installer::install( (string) $r['id'] );
					return is_wp_error( $done ) ? $done : rest_ensure_response( array( 'installed' => (string) $r['id'] ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/photo-key',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'key' => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => 64,
						'validate_callback' => 'rest_validate_request_arg', // A custom sanitizer replaces core's check of the limits above.
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					// The owner's own Pixabay key; never sent back, the wizard only learns whether one is saved.
					$done = \WbcomDemo\Ai\Photos::save_key( (string) $r['key'] );
					return is_wp_error( $done ) ? $done : rest_ensure_response( array( 'photos' => \WbcomDemo\Ai\Photos::sources() ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/setup',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => static fn() => rest_ensure_response( \WbcomDemo\Core\Setup::products() ),
			)
		);
		register_rest_route(
			self::NS,
			'/ask',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'question' => array(
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 2,
						'maxLength'         => 1000,
						'validate_callback' => 'rest_validate_request_arg', // A custom sanitizer replaces core's check of the limits above.
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'history'  => array(
						'type'     => 'array',
						'default'  => array(),
						'maxItems' => 6,
						'items'    => array(
							'type'       => 'object',
							'properties' => array(
								'q' => array(
									'type'      => 'string',
									'maxLength' => 1000,
								),
								'a' => array(
									'type'      => 'string',
									'maxLength' => 4000,
								),
							),
						),
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					$out = \WbcomDemo\Ai\Ask::answer( (string) $r['question'], (array) $r['history'] );
					return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/apply',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'ability' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-z0-9-]+/[a-z0-9-]+$',
					),
					'input'   => array(
						'type'    => 'object',
						'default' => array(),
					),
					'confirm' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					$out = \WbcomDemo\Ai\Ask::apply( (string) $r['ability'], (array) $r['input'], (bool) $r['confirm'] );
					return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/cash-on-delivery',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'confirm' => array(
						'type'     => 'boolean',
						'required' => true,
						'enum'     => array( true ), // A payment setting: never without the owner's confirmation.
					),
				),
				'callback'            => static function () {
					$out = \WbcomDemo\Providers\WooCommerce::cash_on_delivery();
					return is_wp_error( $out ) ? $out : rest_ensure_response( Engine::status() );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/post-name-links',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'confirm' => array(
						'type'     => 'boolean',
						'required' => true,
						'enum'     => array( true ), // Changes every address on the site: only when the owner asks.
					),
				),
				'callback'            => static function () {
					// As Settings > Permalinks saves it; a structure the owner chose already is left alone.
					if ( '' === (string) get_option( 'permalink_structure' ) ) {
						// The functions that write the server's rules (.htaccess, web.config) are admin ones.
						require_once ABSPATH . 'wp-admin/includes/file.php';
						require_once ABSPATH . 'wp-admin/includes/misc.php';
						$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
						flush_rewrite_rules( true );
						// This request began on Plain links, so WordPress has not set up the addresses of categories, tags and
						// custom types: that list is not complete. Without one, the next page view builds it again in full.
						delete_option( 'rewrite_rules' );
					}
					return rest_ensure_response( Engine::site() );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/post-name-links',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => $auth,
				'callback'            => static function () {
					// The browser found that pages do not open on this server: Plain links again, as they were.
					if ( '/%postname%/' === get_option( 'permalink_structure' ) ) {
						require_once ABSPATH . 'wp-admin/includes/file.php';
						require_once ABSPATH . 'wp-admin/includes/misc.php';
						$GLOBALS['wp_rewrite']->set_permalink_structure( '' );
						flush_rewrite_rules( true );
					}
					return rest_ensure_response( Engine::site() );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/tip',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'product' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-z0-9_-]{1,64}$',
					),
					'index'   => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 0,
					),
					'done'    => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					if ( ! \WbcomDemo\Core\Setup::tick( (string) $r['product'], (int) $r['index'], (bool) $r['done'] ) ) {
						return new \WP_Error( 'wbcom_demo_tip', __( 'That tip is no longer on this site. Reload the page.', 'wbcom-demo-installer' ), array( 'status' => 404 ) );
					}
					return rest_ensure_response( array( 'done' => (bool) $r['done'] ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'args'                => array(
					'photos' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( '', 'openverse', 'pixabay' ),
					),
				),
				'callback'            => static function ( \WP_REST_Request $r ) {
					$done = \WbcomDemo\Ai\Photos::save_default( (string) $r['photos'] );
					return is_wp_error( $done ) ? $done : rest_ensure_response( array( 'photo_def' => \WbcomDemo\Ai\Photos::default() ) );
				},
			)
		);
	}

	/**
	 * Custom choices as "provider:type" => bool.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array<string,bool>
	 */
	private static function custom( \WP_REST_Request $r ): array {
		$out = array();
		foreach ( (array) $r['custom'] as $key => $value ) {
			if ( preg_match( '/^[a-z0-9_]+:[a-z0-9_]+$/', (string) $key ) ) {
				$out[ (string) $key ] = (bool) $value;
			}
		}
		return $out;
	}

	/**
	 * Admins only.
	 *
	 * @return true|\WP_Error
	 */
	public static function can() {
		if ( current_user_can( Plugin::CAP ) ) {
			return true;
		}
		return new \WP_Error( 'rest_forbidden', __( 'Only site administrators can set up or remove demo content.', 'wbcom-demo-installer' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	/**
	 * The owner's description, as an argument.
	 *
	 * @return array<string,mixed>
	 */
	private static function description(): array {
		return array(
			'type'              => 'string',
			'required'          => true,
			'maxLength'         => 600,
			'validate_callback' => 'rest_validate_request_arg', // A custom sanitizer replaces core's check of the limits above.
			'sanitize_callback' => 'sanitize_textarea_field',
		);
	}
}
