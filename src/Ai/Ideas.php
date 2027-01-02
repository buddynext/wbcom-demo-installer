<?php
/**
 * Three ready site ideas from one sentence the owner writes.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

use WbcomDemo\Core\Installer;
use WbcomDemo\Core\Layouts;
use WbcomDemo\Core\Recipes;
use WbcomDemo\Core\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * The AI only chooses from what this installer can build; every answer is checked before the wizard sees it.
 */
final class Ideas {

	public const COUNT = 3;

	/**
	 * Ask for ideas and return them checked.
	 *
	 * @param string                   $description What the owner wants, in their words.
	 * @param array<string,mixed>|null $u           What was understood, with the owner's answers (Understand); null to read it here.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function suggest( string $description, ?array $u = null ) {
		$description = trim( sanitize_textarea_field( $description ) );
		if ( mb_strlen( $description ) < 10 ) {
			return new \WP_Error( 'wbcom_demo_ai_short', __( 'Describe your site in a sentence or two: who it is for and what people do there.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		if ( null === $u ) {
			$u = Understand::read( $description );
			if ( is_wp_error( $u ) ) {
				return $u; // Not guessed: what is refused, and who may see the site, are read here.
			}
		}
		if ( $u['refuse'] || ! $u['readable'] ) {
			return self::none();
		}
		$answer = Assistant::json( self::system(), self::prompt( mb_substr( $description, 0, 600 ), $u ), self::schema(), 6000 ); // Three ideas, each with its palette, amounts and tips: 3000 cut some off mid-answer.
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$ideas = self::check( $answer, $u );
		return $ideas ? $ideas : self::none();
	}

	/**
	 * Nothing here to suggest.
	 */
	public static function none(): \WP_Error {
		return new \WP_Error( 'wbcom_demo_ai_no_ideas', __( 'The AI did not suggest a site this installer can build. Try describing it another way, or pick a starting point yourself.', 'wbcom-demo-installer' ), array( 'status' => 502 ) );
	}

	/**
	 * Products the installer can build: active ones and free ones it can install.
	 *
	 * @return array<string,array{label:string,summary:string,state:string}>
	 */
	public static function products(): array {
		$states = array_column( Installer::overview(), 'state', 'id' );
		$out    = array();
		foreach ( Registry::all() as $id => $p ) {
			if ( in_array( $id, array( 'people', 'theme' ), true ) ) {
				continue;
			}
			$state = $p->available() ? 'active' : ( $states[ $id ] ?? '' );
			if ( '' === $state ) {
				continue; // Not active and not installable from here.
			}
			$out[ $id ] = array(
				'label'   => $p->label(),
				'summary' => $p->summary(),
				'state'   => $state,
			);
		}
		return $out;
	}

	/**
	 * Instructions for the model.
	 */
	private static function system(): string {
		return 'You plan demo websites built with Wbcom Designs WordPress products. You only suggest what the listed '
			. 'starting points and products can build; never invent products, plugins, pages or features. Each idea is a '
			. 'believable, specific site a real owner could launch: a clear audience, a name that sounds like a real '
			. 'community or business (no "demo", "sample" or "test"), and highlights naming the actual spaces, courses, '
			. 'events, listings, jobs or services it would have: the build makes one item under exactly the name you give, so use the name an owner would type as its title, and only for products of that idea. Events happen once or every week: never name one "monthly", or by its place in the month, such as "First Saturday". When the site is for one place, the description names that town or region. BuddyNext, MediaVerse and Jetonomy are always part of '
			. 'every idea, and Wbcom Essential adds its About, Join, FAQ and Blog pages and blog posts to every idea. No links, no prices unless asked, no '
			. 'emoji. Write every text value in the language given. When set up choices are listed, pick a style, a layout of the idea\'s own starting point, '
			. 'amounts and setup tips for each idea from those lists only.';
	}

	/**
	 * The request, with everything the model may choose from.
	 *
	 * @param string              $description Owner's description.
	 * @param array<string,mixed> $u           What was understood, empty when it could not be read.
	 */
	private static function prompt( string $description, array $u ): string {
		$recipes = array();
		foreach ( Recipes::all() as $id => $r ) {
			if ( 'everything' !== $id ) {
				$recipes[] = sprintf( '- %s: %s (%s). Uses: %s', $id, $r['name'], $r['desc'], implode( ', ', $r['use'] ) );
			}
		}
		$products = array();
		foreach ( self::products() as $id => $p ) {
			$products[] = sprintf( '- %s (%s): %s', $id, $p['label'], wp_strip_all_tags( $p['summary'] ) );
		}
		return sprintf(
			"The owner describes the site:\n\"%s\"\n\nLanguage for every text value: %s (WordPress locale %s).\nCurrent site name: %s\n\nStarting points (use the id):\n%s\n\nProducts (use the id):\n%s\n\n%s\n\n%s\n\nSuggest exactly %d ideas.",
			$description,
			self::language(),
			get_locale(),
			(string) get_option( 'blogname' ),
			implode( "\n", $recipes ),
			implode( "\n", $products ),
			Plan::prompt(),
			$u ? Understand::prompt( $u ) : 'Make the three ideas clearly different from each other.',
			self::COUNT
		);
	}

	/**
	 * The site language's English name, for the model.
	 */
	public static function language(): string {
		$locale = get_locale();
		if ( 'en_US' === $locale ) {
			return 'English';
		}
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$all = wp_get_available_translations();
		return (string) ( $all[ $locale ]['english_name'] ?? $locale );
	}

	/**
	 * JSON schema of the answer.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		$recipes  = array_values( array_diff( array_keys( Recipes::all() ), array( 'everything' ) ) );
		$products = array_keys( self::products() );
		$named    = array_values( array_filter( $products, static fn( $id ) => (bool) Registry::get( $id )?->ai_names() ) );
		$plan     = Plan::schema(); // Place, palette, amounts and setup tips, when this site offers them.
		// Only keywords every connector accepts (Anthropic rejects minItems above 1, and length limits vary):
		// counts and lengths are enforced in check(), and the prompt states them.
		$text = static fn( int $max ): array => array(
			'type'        => 'string',
			'description' => sprintf( 'At most %d characters.', $max ),
		);
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'ideas' ),
			'properties'           => array(
				'ideas' => array(
					'type'        => 'array',
					'description' => sprintf( 'Exactly %d ideas.', self::COUNT ),
					'items'       => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array_merge( array( 'name', 'tagline', 'recipe', 'products', 'why', 'highlights', 'audience', 'tone' ), array_keys( $plan ) ),
						'properties'           => $plan + array(
							'name'       => $text( 28 ), // Fits the header on one line.
							'tagline'    => $text( 60 ),
							'audience'   => $text( 160 ),
							'tone'       => $text( 60 ),
							'recipe'     => array(
								'type' => 'string',
								'enum' => $recipes,
							),
							'products'   => array(
								'type'  => 'array',
								'items' => array(
									'type' => 'string',
									'enum' => $products,
								),
							),
							'why'        => array(
								'type'  => 'array',
								'items' => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'required'             => array( 'product', 'reason' ),
									'properties'           => array(
										'product' => array(
											'type' => 'string',
											'enum' => $products,
										),
										'reason'  => $text( 160 ),
									),
								),
							),
							'highlights' => array(
								'type'        => 'array',
								'description' => 'Up to 6 concrete things the site will have.',
								'items'       => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'required'             => array( 'product', 'name', 'about', 'when' ),
									'properties'           => array(
										'product' => array(
											'type' => 'string',
											'enum' => $named,
										),
										'name'    => $text( 50 ),
										'about'   => array(
											'type'        => 'string',
											'description' => 'What it is, in a few words, without repeating the name. At most 70 characters.',
										),
										'when'    => array(
											'type'        => 'string',
											'description' => 'For an event only, else empty. Four words that agree with its name and "about": "weekly" or "once", the weekday as mon tue wed thu fri sat sun, the start as HH:MM (24 hours), "online" or "venue". Example: "weekly tue 18:30 venue".',
										),
									),
								),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * A plan's amounts and setup tips for the idea's own products only.
	 *
	 * @param array<string,mixed> $plan Plan::clean() result.
	 * @param string[]            $ids  The idea's products.
	 * @return array<string,mixed>
	 */
	private static function only( array $plan, array $ids ): array {
		$keep            = array_flip( $ids );
		$plan['amounts'] = array_intersect_key( $plan['amounts'], $keep );
		$plan['setup']   = array_intersect_key( $plan['setup'], $keep );
		return $plan;
	}

	/**
	 * Keep only what this installer can build, with safe text. The schema is a request, not a guarantee.
	 *
	 * @param array<string,mixed> $answer Decoded answer.
	 * @param array<string,mixed> $u      What was understood: its parts are always in, its first part is the starting point.
	 * @return array<int,array<string,mixed>>
	 */
	public static function check( array $answer, array $u = array() ): array {
		$recipes  = Recipes::all();
		$products = self::products();
		$clean    = static fn( $v, int $max ): string => mb_substr( trim( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ) ), 0, $max );
		$out      = array();
		$asked    = (array) ( $u['parts'] ?? array() );
		$used     = array();
		foreach ( array_slice( (array) ( $answer['ideas'] ?? array() ), 0, self::COUNT ) as $idea ) {
			if ( ! is_array( $idea ) ) {
				continue;
			}
			$recipe = $asked ? Understand::recipe( $asked ) : (string) ( $idea['recipe'] ?? '' );
			$name   = $clean( $idea['name'] ?? '', 60 );
			if ( ! isset( $recipes[ $recipe ] ) || 'everything' === $recipe || '' === $name ) {
				continue;
			}
			// The community set, the pages and blog (a complete model site) and the starting point's own product
			// always come along.
			$ids = array_merge( Installer::CORE, array( 'pages' ), $recipes[ $recipe ]['needs'], $asked, array_map( 'strval', (array) ( $idea['products'] ?? array() ) ) );
			$ids = array_values( array_unique( array_filter( $ids, static fn( $id ) => isset( $products[ $id ] ) ) ) );
			if ( array_diff( $recipes[ $recipe ]['needs'], $ids ) ) {
				continue; // Its main product can be neither found nor installed here.
			}
			$why = array();
			foreach ( (array) ( $idea['why'] ?? array() ) as $w ) {
				$pid = is_array( $w ) ? (string) ( $w['product'] ?? '' ) : '';
				if ( in_array( $pid, $ids, true ) ) {
					$why[ $pid ] = $clean( $w['reason'] ?? '', 160 );
				}
			}
			// What the owner is promised: a line to read, and the name the build gives that product's item (Pack).
			$lines = array();
			$named = array();
			$when  = array();
			foreach ( array_slice( (array) ( $idea['highlights'] ?? array() ), 0, 6 ) as $h ) {
				$pid   = is_array( $h ) ? (string) ( $h['product'] ?? '' ) : '';
				$title = is_array( $h ) ? $clean( $h['name'] ?? '', 50 ) : '';
				if ( '' === $title || ! in_array( $pid, $ids, true ) || ! Registry::get( $pid )?->ai_names() || in_array( $title, $named[ $pid ] ?? array(), true ) ) {
					continue;
				}
				$named[ $pid ][] = $title;
				$when[ $title ]  = $clean( $h['when'] ?? '', 40 );
				$about           = $clean( $h['about'] ?? '', 68 );
				$lines[]         = '' !== $about ? $title . ': ' . $about : $title;
			}
			$plan = self::only( Plan::clean( $idea ), $ids );
			foreach ( $plan['amounts'] as $pid => $kinds ) {
				// Room for each of them on top of what the product always makes; clean() keeps it under the product's limit.
				$plan['amounts'][ $pid ] = array_map( static fn( int $n ): int => $n ? $n + count( $named[ $pid ] ?? array() ) : 0, $kinds );
			}
			$plan = self::only( Plan::clean( $plan ), $ids );
			foreach ( $plan['amounts'] as $pid => $kinds ) {
				if ( isset( Registry::get( $pid )?->ability_types()['*'] ) ) { // Kinds of the same thing, such as places and restaurants in a directory.
					$plan['amounts'][ $pid ] = Plan::first_leads( $kinds );
				}
			}
			if ( 'city' !== ( $u['place'] ?? 'city' ) ) {
				$plan = array_merge( $plan, array_fill_keys( array( 'city', 'country', 'timezone' ), '' ), array_fill_keys( array( 'lat', 'lng' ), 0.0 ) ); // No place was named: none is invented.
			}
			// Three ideas never open the same way: one already taken gives its turn to the next layout of the starting point.
			$free           = array_values( array_diff( Layouts::of( $recipe ), $used ) );
			$plan['layout'] = ! $free || in_array( $plan['layout'], $free, true ) ? Layouts::pick( $plan['layout'], $recipe, $name ) : $free[0];
			$used[]         = $plan['layout'];
			$plan['style']  = '' !== $plan['style'] ? $plan['style'] : Layouts::look( $plan['layout'] );
			$out[]          = array(
				'name'       => $name,
				'tagline'    => $clean( $idea['tagline'] ?? '', 120 ),
				'audience'   => $clean( $idea['audience'] ?? '', 160 ),
				'tone'       => $clean( $idea['tone'] ?? '', 60 ),
				'recipe'     => $recipe,
				'products'   => $ids,
				'missing'    => array_values( array_filter( $ids, static fn( $id ) => 'active' !== $products[ $id ]['state'] ) ),
				'why'        => $why,
				'highlights' => $lines,
				'named'      => $named,
				'when'       => array_filter( $when ),
				'parts'      => $asked,
				'access'     => (string) ( $u['access'] ?? '' ),
			) + $plan;
		}
		return $out;
	}
}
