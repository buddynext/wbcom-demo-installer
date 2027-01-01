<?php
/**
 * What the Assistant itself offers on the WordPress Abilities API: list, preview, build and finish a demo.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

use WbcomDemo\Core\Demos;
use WbcomDemo\Core\Engine;
use WbcomDemo\Core\Finisher;
use WbcomDemo\Core\Installer;
use WbcomDemo\Core\Recipes;
use WbcomDemo\Plugin;
use WbcomDemo\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Admin only. Each action calls the service its screen, REST route and WP-CLI command call. A build or a finish starts
 * here and then runs one step per advance-build call. The AI ideas are not offered: they cost the owner's AI credits.
 */
final class Abilities {

	public const CATEGORY = 'wbcom-demo';

	/**
	 * Hook up (WordPress 6.9 and later fire these).
	 */
	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register' ) );
	}

	/**
	 * The one category.
	 */
	public static function category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Wbcom Assistant', 'wbcom-demo-installer' ),
				'description' => __( 'Build, check and finish a demo site made with Wbcom products.', 'wbcom-demo-installer' ),
			)
		);
	}

	/**
	 * Register every action.
	 */
	public static function register(): void {
		$text   = array( 'type' => 'string' );
		$number = array( 'type' => 'integer' );
		$flag   = array( 'type' => 'boolean' );
		$list   = array(
			'type'  => 'array',
			'items' => $text,
		);
		$items  = self::rows(
			array(
				'product' => $text,
				'label'   => $text,
				'kind'    => $text + array( 'enum' => array( 'sample', 'setup' ) ),
				'count'   => $number,
			)
		);
		$choice = array(
			'demo'    => $text + array( 'description' => __( 'A demo id from list-demos. It decides the products by itself.', 'wbcom-demo-installer' ) ),
			'recipe'  => $text + array( 'description' => __( 'A starting point id from list-recipes, when no demo is given.', 'wbcom-demo-installer' ) ),
			'include' => $list + array( 'description' => __( 'Product ids from list-recipes to use instead of the starting point\'s own.', 'wbcom-demo-installer' ) ),
		);
		$status = self::object(
			array(
				'status'   => $text + array( 'enum' => array( 'idle', 'building', 'built', 'finishing' ) ),
				'demo'     => $text,
				'products' => $list,
				'done'     => $number,
				'total'    => $number,
				'current'  => $text,
				'busy'     => $flag + array( 'description' => __( 'Another request is running a step now; try again in a few seconds.', 'wbcom-demo-installer' ) ),
				'items'    => $items,
				'problems' => $list,
			)
		);
		$mode   = array(
			'mode' => $text + array(
				'enum'        => array( 'keep', 'all' ),
				'description' => __( 'keep: start the real site, sample people and content go, pages, menus and settings stay. all: remove everything and put the site back as it was.', 'wbcom-demo-installer' ),
			),
		);

		self::add(
			'list-demos',
			__( 'List the demos', 'wbcom-demo-installer' ),
			__( 'Lists the ready-made demos for the active theme: what each is, whether it can be built now, and what is still missing. "installable" ids can go to install-product.', 'wbcom-demo-installer' ),
			array(),
			self::object(
				array(
					'demos' => self::rows(
						array(
							'id'          => $text,
							'name'        => $text,
							'description' => $text,
							'state'       => $text + array( 'enum' => array( 'ready', 'fixable', 'blocked', 'conflict' ) ),
							'products'    => $list,
							'installable' => $list,
							'conflict'    => $text,
						)
					),
				)
			),
			static fn(): array => array(
				'demos' => array_map(
					static fn( array $d ): array => array(
						'id'          => $d['id'],
						'name'        => $d['name'],
						'description' => $d['desc'],
						'state'       => $d['state'],
						'products'    => array_values( array_map( 'strval', $d['products'] ) ),
						'installable' => $d['fix'],
						'conflict'    => (string) $d['conflict'],
					),
					Demos::overview()
				),
			)
		);
		self::add(
			'list-recipes',
			__( 'List the starting points', 'wbcom-demo-installer' ),
			__( 'Lists the starting points (community, learning, events and so on) that the active products can build, with the product ids each uses.', 'wbcom-demo-installer' ),
			array(),
			self::object(
				array(
					'recipes' => self::rows(
						array(
							'id'          => $text,
							'name'        => $text,
							'description' => $text,
							'products'    => $list,
						)
					),
				)
			),
			static function (): array {
				$out = array();
				foreach ( Recipes::available() as $id => $r ) {
					$out[] = array(
						'id'          => (string) $id,
						'name'        => $r['name'],
						'description' => $r['desc'],
						'products'    => $r['use'],
					);
				}
				return array( 'recipes' => $out );
			}
		);
		self::add(
			'get-writing-guide',
			__( 'Get the writing guide', 'wbcom-demo-installer' ),
			__( 'Says what good content is for this site and for each active product, in English. Read it before you write or change courses, jobs, listings, events, services, posts or pages here.', 'wbcom-demo-installer' ),
			array(),
			self::object(
				array(
					'site'     => $text,
					'products' => self::rows(
						array(
							'id'    => $text,
							'name'  => $text,
							'guide' => $text,
						)
					),
				)
			),
			array( Guides::class, 'here' )
		);
		self::add(
			'get-status',
			__( 'Get the demo\'s status', 'wbcom-demo-installer' ),
			__( 'Says whether a demo is on this site, how far a build or a finish is, what it made, and any problem.', 'wbcom-demo-installer' ),
			array(),
			$status,
			static fn(): array => self::status( Engine::status() )
		);
		self::add(
			'preview-build',
			__( 'Preview a build', 'wbcom-demo-installer' ),
			__( 'Counts what a demo or a starting point would add to this site, and says what stands in the way. Nothing is created.', 'wbcom-demo-installer' ),
			array( 'properties' => $choice ),
			self::object(
				array(
					'products' => $list,
					'items'    => $items,
					'live'     => $list + array( 'description' => __( 'What this site already has. When it is not empty, the owner must agree before a build.', 'wbcom-demo-installer' ) ),
					'problems' => $list,
				)
			),
			array( self::class, 'preview_build' )
		);
		self::add(
			'preview-finish',
			__( 'Preview a finish', 'wbcom-demo-installer' ),
			__( 'Lists what finishing the demo would remove and what would stay, including items the owner or a member uses now. Nothing is removed.', 'wbcom-demo-installer' ),
			array(
				'properties' => $mode,
				'required'   => array( 'mode' ),
			),
			self::object(
				array(
					'remove' => $items,
					'keep'   => $items,
					'people' => $flag + array( 'description' => __( 'Whether the sample people go too.', 'wbcom-demo-installer' ) ),
					'yours'  => $list,
				)
			),
			array( self::class, 'preview_finish' )
		);
		self::add(
			'verify-demo',
			__( 'Check the last finish', 'wbcom-demo-installer' ),
			__( 'Reports the last finish: how many items were removed, what is left or waits for a product, and any issue.', 'wbcom-demo-installer' ),
			array(),
			self::object(
				array(
					'finished'    => $flag,
					'mode'        => $text,
					'removed'     => $number,
					'left'        => $number,
					'waiting'     => $number,
					'failed'      => $number,
					'people_left' => $number,
					'waiting_for' => $list,
					'issues'      => $list,
				)
			),
			array( self::class, 'verify' )
		);
		self::add(
			'build-demo',
			__( 'Build a demo', 'wbcom-demo-installer' ),
			__( 'Starts building a demo: sample people, content, pages, a menu and a home page. Run preview-build first and show the owner the counts. It only starts here: call advance-build until status is built.', 'wbcom-demo-installer' ),
			array(
				'properties' => $choice + array(
					'consent' => $flag + array( 'description' => __( 'true only when the owner agreed to add sample content to a site that already has members or content. Otherwise false.', 'wbcom-demo-installer' ) ),
					'look'    => $text + array(
						'enum'        => array( 'demo', 'keep' ),
						'default'     => 'demo',
						'description' => __( 'keep leaves the site\'s colors, logo and home page as they are.', 'wbcom-demo-installer' ),
					),
					'name'    => $text + array( 'maxLength' => 120 ),
					'tagline' => $text + array( 'maxLength' => 200 ),
				),
				'required'   => array( 'consent' ),
			),
			$status,
			array( self::class, 'build' ),
			array( false, false, false, false )
		);
		self::add(
			'advance-build',
			__( 'Run the next step', 'wbcom-demo-installer' ),
			__( 'Runs one step of the build or the finish that was started, and returns the progress. Call it again while status is building or finishing.', 'wbcom-demo-installer' ),
			array(),
			$status,
			static fn(): array => self::status( Engine::step() ),
			array( false, true, false, false ) // A finish step deletes; the owner confirmed that in finish-demo.
		);
		self::add(
			'finish-demo',
			__( 'Finish the demo', 'wbcom-demo-installer' ),
			__( 'Starts removing the demo\'s own items. This cannot be undone. Run preview-finish first and show the owner what goes. It only starts here: call advance-build until status is idle or built, then verify-demo.', 'wbcom-demo-installer' ),
			array(
				'properties' => $mode + array(
					'confirm' => $flag + array(
						'enum'        => array( true ),
						'description' => __( 'true only after the owner saw the preview and agreed.', 'wbcom-demo-installer' ),
					),
				),
				'required'   => array( 'mode', 'confirm' ),
			),
			$status,
			static function ( array $in ) {
				$started = Finisher::start( (string) $in['mode'] );
				return is_wp_error( $started ) ? $started : self::status( Engine::status() );
			},
			array( false, true, false, false )
		);
		self::add(
			'install-product',
			__( 'Install a product', 'wbcom-demo-installer' ),
			__( 'Downloads, installs and switches on one product a demo needs, by an id from list-demos. One product per call; it is ready on the next call.', 'wbcom-demo-installer' ),
			array(
				'properties' => array(
					'id' => $text + array( 'pattern' => '^[a-z0-9_:./-]+$' ),
				),
				'required'   => array( 'id' ),
			),
			self::object( array( 'installed' => $text ) ),
			static function ( array $in ) {
				$done = Installer::install( (string) $in['id'] );
				return is_wp_error( $done ) ? $done : array( 'installed' => (string) $in['id'] );
			},
			array( false, false, true, true )
		);
	}

	/**
	 * Counts for a chosen demo or starting point.
	 *
	 * @param mixed $in Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function preview_build( $in = array() ) {
		$pick = self::choice( (array) $in );
		if ( is_wp_error( $pick ) ) {
			return $pick;
		}
		$items = array();
		$used  = array();
		foreach ( Engine::preview( $pick['include'] ) as $p ) {
			if ( 'people' !== $p['id'] ) {
				$used[] = $p['id'];
			}
			foreach ( $p['plan'] as $row ) {
				$items[] = array(
					'product' => $p['label'],
					'label'   => (string) $row[2],
					'kind'    => (string) $row[1],
					'count'   => (int) $row[0],
				);
			}
		}
		$missing  = array_diff( $pick['include'], $used );
		$problems = array( Engine::uploads_problem() );
		if ( $missing ) {
			/* translators: %s: product ids. */
			$problems[] = sprintf( __( 'Left out, because they are not active: %s', 'wbcom-demo-installer' ), implode( ', ', $missing ) );
		}
		if ( Engine::memory()['low'] ) {
			$problems[] = __( 'PHP has less than 256 MB of memory on this site. A step can stop.', 'wbcom-demo-installer' );
		}
		return array(
			'products' => $used,
			'items'    => $items,
			'live'     => Engine::live_signals(),
			'problems' => array_values( array_filter( $problems ) ),
		);
	}

	/**
	 * Start a build.
	 *
	 * @param array<string,mixed> $in Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function build( array $in ) {
		$pick = self::choice( $in );
		if ( is_wp_error( $pick ) ) {
			return $pick;
		}
		$out = Engine::start_build( $pick['recipe'], $pick['include'], (string) ( $in['look'] ?? 'demo' ), (bool) $in['consent'], (string) ( $in['name'] ?? '' ), (string) ( $in['tagline'] ?? '' ), array(), $pick['demo'] );
		return is_wp_error( $out ) ? $out : self::status( $out );
	}

	/**
	 * What a finish would remove and keep.
	 *
	 * @param array<string,mixed> $in Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function preview_finish( array $in ) {
		$no = Finisher::refusal( (string) $in['mode'] );
		if ( $no ) {
			return $no;
		}
		$p     = Finisher::preview( (string) $in['mode'] );
		$yours = array();
		foreach ( $p['yours'] as $product => $names ) {
			$yours[] = $product . ': ' . implode( ', ', $names );
		}
		return array(
			'remove' => self::items( $p['remove'] ),
			'keep'   => self::items( $p['keep'] ),
			'people' => (bool) $p['people'],
			'yours'  => $yours,
		);
	}

	/**
	 * The last finish.
	 *
	 * @return array<string,mixed>
	 */
	public static function verify(): array {
		$r   = (array) Engine::status()['report'];
		$out = array(
			'finished' => (bool) $r,
			'mode'     => (string) ( $r['mode'] ?? '' ),
		);
		foreach ( array( 'removed', 'left', 'waiting', 'failed', 'people_left' ) as $key ) {
			$out[ $key ] = (int) ( $r[ $key ] ?? 0 );
		}
		return $out + array(
			'waiting_for' => self::texts( $r['waiting_for'] ?? array() ),
			'issues'      => self::texts( $r['issues'] ?? array() ),
		);
	}

	/**
	 * Which products to build: a gallery demo's own, or a starting point's (or the ids given instead).
	 *
	 * @param array<string,mixed> $in Input.
	 * @return array{demo:string,recipe:string,include:string[]}|\WP_Error
	 */
	private static function choice( array $in ) {
		$id = (string) ( $in['demo'] ?? '' );
		if ( '' !== $id ) {
			foreach ( Demos::overview() as $demo ) {
				if ( $id !== $demo['id'] ) {
					continue;
				}
				if ( 'ready' !== $demo['state'] ) {
					return new \WP_Error( 'wbcom_demo_not_ready', __( 'This demo still needs something. list-demos says what.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
				}
				return array(
					'demo'    => $id,
					'recipe'  => 'everything',
					'include' => array_values( array_map( 'strval', $demo['products'] ) ),
				);
			}
			return new \WP_Error( 'wbcom_demo_unknown', __( 'There is no demo with that id for the active theme.', 'wbcom-demo-installer' ), array( 'status' => 404 ) );
		}
		$recipe = (string) ( $in['recipe'] ?? '' );
		$all    = Recipes::available();
		if ( ! isset( $all[ $recipe ] ) ) {
			return new \WP_Error( 'wbcom_demo_recipe', __( 'Give a demo id from list-demos, or a starting point id from list-recipes.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		return array(
			'demo'    => '',
			'recipe'  => $recipe,
			'include' => ! empty( $in['include'] ) ? array_values( array_map( 'sanitize_key', (array) $in['include'] ) ) : $all[ $recipe ]['use'],
		);
	}

	/**
	 * The engine's status, in the short form the actions return.
	 *
	 * @param array<string,mixed> $s Engine::status().
	 * @return array<string,mixed>
	 */
	private static function status( array $s ): array {
		return array(
			'status'   => (string) $s['status'],
			'demo'     => (string) $s['demo'],
			'products' => self::texts( $s['include'] ),
			'done'     => (int) $s['done'],
			'total'    => (int) $s['total'],
			'current'  => (string) $s['current'],
			'busy'     => ! empty( $s['busy'] ),
			'items'    => self::items( $s['ledger'] ),
			'problems' => self::texts( array_filter( array_merge( array( $s['ai_note'] ), (array) $s['errors'], (array) $s['warnings'] ) ) ),
		);
	}

	/**
	 * Rows in the shape of the items schema.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows of Engine::status() or Finisher::preview().
	 * @return array<int,array<string,mixed>>
	 */
	private static function items( array $rows ): array {
		return array_values(
			array_map(
				static fn( array $r ): array => array(
					'product' => (string) $r['product'],
					'label'   => (string) $r['label'],
					'kind'    => (string) $r['kind'],
					'count'   => (int) $r['count'],
				),
				$rows
			)
		);
	}

	/**
	 * A plain list of texts.
	 *
	 * @param mixed $values Values.
	 * @return string[]
	 */
	private static function texts( $values ): array {
		return array_values( array_map( 'strval', array_filter( (array) $values, 'is_scalar' ) ) );
	}

	/**
	 * An object schema with every property required.
	 *
	 * @param array<string,array<string,mixed>> $properties Properties.
	 * @return array<string,mixed>
	 */
	private static function object( array $properties ): array {
		return array(
			'type'       => 'object',
			'properties' => $properties,
			'required'   => array_keys( $properties ),
		);
	}

	/**
	 * A list of such objects.
	 *
	 * @param array<string,array<string,mixed>> $properties Properties.
	 * @return array<string,mixed>
	 */
	private static function rows( array $properties ): array {
		return array(
			'type'  => 'array',
			'items' => self::object( $properties ),
		);
	}

	/**
	 * Register one action.
	 *
	 * @param string              $name        Name without the namespace.
	 * @param string              $label       Label.
	 * @param string              $description What it does, for the AI and the owner.
	 * @param array<string,mixed> $input       properties and required.
	 * @param array<string,mixed> $output      Output schema.
	 * @param callable            $run         Callback.
	 * @param bool[]              $traits      readonly, destructive, idempotent, open_world.
	 */
	private static function add( string $name, string $label, string $description, array $input, array $output, callable $run, array $traits = array( true, false, true, false ) ): void {
		$input = array( 'type' => 'object' ) + $input + array(
			'properties'           => new \ArrayObject(), // {} in JSON: AI tools refuse an empty list here.
			'additionalProperties' => false,
		);
		if ( empty( $input['required'] ) ) {
			$input['default'] = array();
		}
		wp_register_ability(
			self::CATEGORY . '/' . $name,
			array(
				'label'                 => $label,
				'description'           => $description,
				'category'              => self::CATEGORY,
				'input_schema'          => $input,
				'output_schema'         => $output,
				'execute_callback'      => $run,
				'required_capabilities' => array( Plugin::CAP ),
				'permission_callback'   => array( Controller::class, 'can' ),
				'meta'                  => array(
					'public'      => (bool) apply_filters( 'wbcom_demo_ability_public', true, $name ),
					'annotations' => array_combine( array( 'readonly', 'destructive', 'idempotent', 'open_world' ), $traits ),
				),
			)
		);
	}
}
