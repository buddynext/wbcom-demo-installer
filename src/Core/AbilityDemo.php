<?php
/**
 * A product's own demo, through its Central Command abilities (docs/standards/central-command.md, section 3).
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * When a product ships <ns>/run-setup, seed-demo, get-demo-state and remove-demo, the product sets itself up and
 * seeds its own content; the installer only passes the shared people and the brief, records what came back, and
 * calls remove-demo on Finish. The provider keeps the cross-product part (home page, menu, guide).
 */
final class AbilityDemo {

	/**
	 * Ledger type of the one row that stands for a product's whole demo build.
	 */
	public const BUILD = 'demo-build';

	/**
	 * Most seed or remove calls one build makes, whatever a product answers as next_step.
	 */
	private const MAX_STEPS = 60;

	/**
	 * Longest wait for a product's lock, in seconds: products hold it for 10 minutes.
	 */
	private const BUSY_WAIT = 11 * MINUTE_IN_SECONDS;

	/**
	 * The abilities namespace a provider builds through, or '' to use the provider's own content.
	 *
	 * @param Provider $p Provider.
	 */
	public static function ns( Provider $p ): string {
		$ns = $p->ability_ns();
		if ( '' === $ns || ! function_exists( 'wp_has_ability' ) || ! $p->available() ) {
			return '';
		}
		foreach ( array( 'run-setup', 'seed-demo', 'get-demo-state', 'remove-demo' ) as $name ) {
			if ( ! wp_has_ability( $ns . '/' . $name ) ) {
				return '';
			}
		}
		/**
		 * Whether a product's demo is built through its own abilities.
		 *
		 * @param bool   $use Default true when the product ships them.
		 * @param string $id  Provider id.
		 */
		return apply_filters( 'wbcom_demo_use_abilities', true, $p->id() ) ? $ns : '';
	}

	/**
	 * Run one ability as the current user.
	 *
	 * @param string              $name  Full ability name.
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function call( string $name, array $input ) {
		$ability = wp_has_ability( $name ) ? wp_get_ability( $name ) : null;
		$result  = $ability ? $ability->execute( $input ) : new \WP_Error( 'wbcom_demo_no_ability', $name );
		return is_wp_error( $result ) ? $result : (array) $result;
	}

	/**
	 * What the build will create, from the product's own dry run, in the shape of Provider::plan().
	 *
	 * @param Provider $p  Provider.
	 * @param string   $ns Namespace.
	 * @return array<string,array{0:int,1:string,2:string}>
	 */
	public static function plan( Provider $p, string $ns ): array {
		// The build passes the sample people, who are not here yet: any person makes the product count without its own.
		$dry = self::call(
			$ns . '/seed-demo',
			array(
				'dry_run' => true,
				'people'  => array( get_current_user_id() ),
			)
		);
		if ( is_wp_error( $dry ) ) {
			return array();
		}
		$labels = self::labels( $ns );
		$types  = $p->ability_types();
		$out    = array();
		foreach ( (array) ( $dry['counts'] ?? array() ) as $kind => $n ) {
			if ( (int) $n > 0 ) {
				$out[ $types[ $kind ] ?? $types['*'] ?? (string) $kind ] = array( (int) $n, 'sample', $labels[ $kind ] ?? self::words( (string) $kind ) );
			}
		}
		return $out;
	}

	/**
	 * Labels by ledger type, for the build and Finish screens: describe's demo kinds, mapped like the ledger.
	 *
	 * @param Provider $p  Provider.
	 * @param string   $ns Namespace.
	 * @return array<string,string>
	 */
	public static function type_labels( Provider $p, string $ns ): array {
		$types = $p->ability_types();
		$out   = array();
		foreach ( self::labels( $ns ) as $kind => $label ) {
			$out[ $types[ $kind ] ?? $kind ] = $label;
		}
		return $out;
	}

	/**
	 * Demo kind labels from describe (products answer with id or kind), once per request.
	 *
	 * @param string $ns Namespace.
	 * @return array<string,string>
	 */
	private static function labels( string $ns ): array {
		$out = array();
		foreach ( self::kinds( $ns ) as $id => $kind ) {
			$out[ $id ] = mb_strtolower( $kind['label'] );
		}
		if ( 'listora' === $ns && isset( $out['general'] ) ) {
			$out['general'] = __( 'directory listings', 'wbcom-demo-installer' ); // Listora names the pack; "20 mixed local directory" is no count.
		}
		return $out;
	}

	/**
	 * The product's describe, once per request ([] when it has none or refuses).
	 *
	 * @param string $ns Namespace.
	 * @return array<string,mixed>
	 */
	public static function describe( string $ns ): array {
		static $cache = array();
		if ( ! isset( $cache[ $ns ] ) ) {
			$d            = wp_has_ability( $ns . '/describe' ) ? self::call( $ns . '/describe', array() ) : array();
			$cache[ $ns ] = is_wp_error( $d ) ? array() : $d;
		}
		return $cache[ $ns ];
	}

	/**
	 * Demo kinds from describe in one shape: id => label, default, max (products answer with id or kind, count or default).
	 *
	 * @param string $ns Namespace.
	 * @return array<string,array{label:string,default:int,max:int}>
	 */
	public static function kinds( string $ns ): array {
		$out = array();
		foreach ( (array) ( self::describe( $ns )['demo_kinds'] ?? array() ) as $kind ) {
			$id = is_array( $kind ) ? (string) ( $kind['id'] ?? $kind['kind'] ?? '' ) : '';
			if ( '' === $id ) {
				continue;
			}
			$default    = (int) ( $kind['default'] ?? $kind['count'] ?? $kind['default_count'] ?? 0 );
			$out[ $id ] = array(
				'label'   => (string) ( $kind['label'] ?? self::words( $id ) ),
				'default' => $default,
				'max'     => max( $default, (int) ( $kind['max'] ?? $default ) ),
			);
		}
		return $out;
	}

	/**
	 * Settings sections from describe: id => label.
	 *
	 * @param string $ns Namespace.
	 * @return array<string,string>
	 */
	public static function sections( string $ns ): array {
		$out = array();
		foreach ( (array) ( self::describe( $ns )['settings_sections'] ?? array() ) as $sec ) {
			if ( is_array( $sec ) && '' !== (string) ( $sec['id'] ?? '' ) ) {
				$out[ (string) $sec['id'] ] = (string) ( $sec['label'] ?? $sec['id'] );
			}
		}
		return $out;
	}

	/**
	 * A kind id as words ("demo_media" to "demo media").
	 *
	 * @param string $kind Kind id.
	 */
	private static function words( string $kind ): string {
		return str_replace( array( '_', '-' ), ' ', $kind );
	}

	/**
	 * Steps for the build queue.
	 *
	 * @return string[]
	 */
	public static function steps(): array {
		return array( 'ability:setup', 'ability:seed' );
	}

	/**
	 * Run one step. Returns true while the product has more to seed, so the engine runs the step again.
	 *
	 * @param Provider $p    Provider.
	 * @param string   $ns   Namespace.
	 * @param string   $step Step.
	 * @param Context  $ctx  Context.
	 */
	public static function run( Provider $p, string $ns, string $step, Context $ctx ): bool {
		$id = $p->id();
		if ( 'ability:setup' === $step ) {
			// The product's own first-run setup (pages, roles, defaults); it never overwrites what the owner set.
			$done = self::call( $ns . '/run-setup', array() );
			if ( is_wp_error( $done ) ) {
				$ctx->warn( $id, __( 'setup', 'wbcom-demo-installer' ), $done );
			}
			return false;
		}
		$calls = (int) $ctx->get( $id, 'ability_calls', 0 ) + 1;
		if ( 1 === $calls ) {
			// Recorded before the first seed, so a build that stops part way is still removed whole on Finish.
			$ctx->record( $id, self::BUILD, 1, 'sample', array( 'ns' => $ns ) );
			$p->seeding( $ctx );
		}
		$input = array(
			'people'  => $ctx->people(),
			'profile' => self::profile( $ctx ),
			// How many of each kind, from the plan the owner confirmed (checked against describe in Plan::clean()).
			'kinds'   => (array) ( ( (array) $ctx->state->get( 'brief' ) )['amounts'][ $id ] ?? array() ),
		);
		$token = (string) $ctx->get( $id, 'ability_step', '' );
		if ( '' !== $token ) {
			$input['step'] = $token;
		}
		// During an AI build, the text the product passes through wbcom_demo_content is rewritten on the way in.
		$result = \WbcomDemo\Ai\Pack::seeding( $ctx->state, static fn() => self::call( $ns . '/seed-demo', array_filter( $input ) ) );
		if ( is_wp_error( $result ) ) {
			// "<product>_demo_busy": a request that died still holds the product's lock. Wait until it runs out.
			$since = (int) $ctx->get( $id, 'ability_busy', 0 );
			if ( str_ends_with( (string) $result->get_error_code(), '_busy' ) && ( ! $since || time() - $since < self::BUSY_WAIT ) ) {
				$ctx->set( $id, 'ability_busy', $since ? $since : time() );
				sleep( 5 );
				return true;
			}
			$ctx->warn( $id, __( 'sample content', 'wbcom-demo-installer' ), $result );
			return false;
		}
		$ctx->set( $id, 'ability_busy', 0 );
		$types = $p->ability_types();
		foreach ( (array) ( $result['created'] ?? array() ) as $kind => $ids ) {
			foreach ( is_array( $ids ) ? $ids : array() as $object ) {
				// So the provider's guide and home page find the objects, and Finish can count them.
				$ctx->record( $id, $types[ $kind ] ?? $types['*'] ?? (string) $kind, (int) $object, 'sample', array( 'via' => 'ability' ) );
			}
		}
		$notes = (array) $ctx->state->get( 'notes' );
		// From the first call only: later ones find the demo this build is making, and call it an earlier one.
		foreach ( 1 === $calls ? array_filter( (array) ( $result['notes'] ?? array() ), 'is_string' ) : array() as $note ) {
			if ( translate( 'What is left of an earlier demo is removed first.', 'learnomy' ) === $note ) { // phpcs:ignore WordPress.WP.I18n -- Learnomy's own text: it counts the demo it is making as an earlier one.
				continue;
			}
			$notes[] = $p->label() . ': ' . $note;
		}
		$ctx->state->set( 'notes', array_values( array_unique( $notes ) ) );
		$next = (string) ( $result['next_step'] ?? '' );
		$ctx->set( $id, 'ability_step', $next );
		$ctx->set( $id, 'ability_calls', $calls );
		if ( '' === $next ) {
			$p->seeded( $ctx );
		}
		return '' !== $next && $calls < self::MAX_STEPS;
	}

	/**
	 * The brief as seed-demo's profile.
	 *
	 * @param Context $ctx Context.
	 * @return array<string,string>
	 */
	private static function profile( Context $ctx ): array {
		$brief = (array) $ctx->state->get( 'brief' );
		return array_filter(
			array(
				'business' => (string) ( $brief['description'] ?? '' ),
				'audience' => (string) ( $brief['audience'] ?? '' ),
				'tone'     => (string) ( $brief['tone'] ?? '' ),
				'language' => (string) ( $brief['language'] ?? '' ),
			)
		);
	}

	/**
	 * Names of demo items products kept in this request because a real member uses them (remove-demo's `kept`).
	 *
	 * @var string[]
	 */
	public static array $kept = array();

	/**
	 * Names of demo items a product would keep, because a real member uses them (get-demo-state's `kept`).
	 *
	 * @param string $ns Namespace.
	 * @return string[]
	 */
	public static function stays( string $ns ): array {
		$state = self::call( $ns . '/get-demo-state', array() );
		return is_wp_error( $state ) ? array() : array_values( array_filter( (array) ( $state['kept'] ?? array() ), 'is_string' ) );
	}

	/**
	 * Remove an ability-built product's whole demo (called for each of its ledger rows).
	 *
	 * @param string $ns Namespace.
	 */
	public static function remove( string $ns ): bool {
		// Any row removes the product's whole demo once; the rows after it find nothing left. remove-demo only
		// takes what seed-demo recorded, so owner content stays.
		$state = self::call( $ns . '/get-demo-state', array() );
		if ( ! is_wp_error( $state ) && empty( $state['present'] ) ) {
			return true;
		}
		$result = self::call( $ns . '/remove-demo', array( 'confirm' => true ) );
		for ( $n = 1; $n < self::MAX_STEPS; $n++ ) {
			if ( is_wp_error( $result ) || empty( $result['next_step'] ) ) {
				break;
			}
			$result = self::call(
				$ns . '/remove-demo',
				array(
					'confirm' => true,
					'step'    => (string) $result['next_step'],
				)
			);
		}
		if ( is_wp_error( $result ) ) {
			return false;
		}
		self::$kept = array_merge( self::$kept, array_filter( (array) ( $result['kept'] ?? array() ), 'is_string' ) );
		return true;
	}
}
