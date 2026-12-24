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
	 * The abilities namespace a provider builds through, or '' to use the provider's own content.
	 *
	 * @param Provider $p Provider.
	 */
	public static function ns( Provider $p ): string {
		$ns = $p->ability_ns();
		if ( '' === $ns || ! function_exists( 'wp_get_ability' ) || ! $p->available() ) {
			return '';
		}
		foreach ( array( 'run-setup', 'seed-demo', 'get-demo-state', 'remove-demo' ) as $name ) {
			if ( ! wp_get_ability( $ns . '/' . $name ) ) {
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
		$ability = wp_get_ability( $name );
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
		$dry = self::call( $ns . '/seed-demo', array( 'dry_run' => true ) );
		if ( is_wp_error( $dry ) ) {
			return array();
		}
		$labels = self::labels( $ns );
		$types  = $p->ability_types();
		$out    = array();
		foreach ( (array) ( $dry['counts'] ?? array() ) as $kind => $n ) {
			if ( (int) $n > 0 ) {
				$out[ $types[ $kind ] ?? (string) $kind ] = array( (int) $n, 'sample', $labels[ $kind ] ?? self::words( (string) $kind ) );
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
		static $cache = array();
		if ( isset( $cache[ $ns ] ) ) {
			return $cache[ $ns ];
		}
		$describe = wp_get_ability( $ns . '/describe' ) ? self::call( $ns . '/describe', array() ) : array();
		$out      = array();
		foreach ( is_wp_error( $describe ) ? array() : (array) ( $describe['demo_kinds'] ?? array() ) as $kind ) {
			$id = (string) ( $kind['id'] ?? $kind['kind'] ?? '' );
			if ( '' !== $id ) {
				$out[ $id ] = mb_strtolower( (string) ( $kind['label'] ?? self::words( $id ) ) );
			}
		}
		$cache[ $ns ] = $out;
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
		$input = array(
			'people'  => $ctx->people(),
			'profile' => self::profile( $ctx ),
		);
		$token = (string) $ctx->get( $id, 'ability_step', '' );
		if ( '' !== $token ) {
			$input['step'] = $token;
		}
		$result = self::call( $ns . '/seed-demo', array_filter( $input ) );
		if ( is_wp_error( $result ) ) {
			$ctx->warn( $id, __( 'sample content', 'wbcom-demo-installer' ), $result );
			return false;
		}
		$types = $p->ability_types();
		foreach ( (array) ( $result['created'] ?? array() ) as $kind => $ids ) {
			foreach ( is_array( $ids ) ? $ids : array() as $object ) {
				// So the provider's guide and home page find the objects, and Finish can count them.
				$ctx->record( $id, $types[ $kind ] ?? (string) $kind, (int) $object, 'sample', array( 'via' => 'ability' ) );
			}
		}
		$notes = (array) $ctx->state->get( 'notes' );
		foreach ( array_filter( (array) ( $result['notes'] ?? array() ), 'is_string' ) as $note ) {
			$notes[] = $p->label() . ': ' . $note;
		}
		$ctx->state->set( 'notes', array_values( array_unique( $notes ) ) );
		$next = (string) ( $result['next_step'] ?? '' );
		$ctx->set( $id, 'ability_step', $next );
		$ctx->set( $id, 'ability_calls', $calls );
		if ( '' !== $next && $calls < self::MAX_STEPS ) {
			return true;
		}
		// Recorded last, so Finish (newest first) calls remove-demo before the per-object rows, which are then gone.
		$ctx->record( $id, self::BUILD, 1, 'sample', array( 'ns' => $ns ) );
		return false;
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
		return ! is_wp_error( $result );
	}
}
