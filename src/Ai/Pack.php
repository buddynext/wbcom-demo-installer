<?php
/**
 * Content packs: the sample text of each product rewritten for the site the owner chose, before the build uses it.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

use WbcomDemo\Core\Provider;
use WbcomDemo\Core\Registry;
use WbcomDemo\Core\State;

defined( 'ABSPATH' ) || exit;

/**
 * The AI never sees or changes the shape of the content, only its human text.
 *
 * Each distinct text value of content/<id>.php is sent once with an id and comes back rewritten; the translation map
 * (original text => new text) is kept in the build state and applied to every place that value appears, so a text
 * used as a reference elsewhere stays consistent. Slugs, keys, numbers, enums, paths, times, links and a provider's
 * keep list never leave the server. A pack that fails the checks is dropped and the curated text is used.
 */
final class Pack {

	/**
	 * Characters of source text per AI request: one request must finish well inside one build step.
	 */
	private const CHUNK = 4500;

	/**
	 * Keys whose values are never rewritten, in any content file.
	 */
	private const SKIP_KEYS = array( 'slug', 'image', 'file', 'login', 'type', 'icon', 'difficulty', 'roles', 'parent', 'space', 'category', 'url', 'site', 'promise', 'filed_as' );

	/**
	 * Translation maps by provider id for this request (null until read from the state).
	 *
	 * @var array<string,array<string,string>>|null
	 */
	private static ?array $maps = null;

	/**
	 * True while reading the curated content, so the pack is not applied to itself.
	 *
	 * @var bool
	 */
	private static bool $raw = false;

	/**
	 * The build's state while a product seeds its own demo (AbilityDemo::run), else null.
	 *
	 * @var State|null
	 */
	private static ?State $seeding = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'wbcom_demo_content', array( self::class, 'apply' ), 5, 3 );
	}

	/**
	 * Use the pack's text in place of the curated text (wbcom_demo_content filter).
	 *
	 * A product that seeds its own demo passes its sample text here too (with the profile as a third argument):
	 * during an AI build its text is rewritten on the way in, so its demo reads for the owner's site as ours does.
	 *
	 * @param array<int|string,mixed> $content Content.
	 * @param string                  $id      Provider id.
	 * @param array<string,string>    $profile Set when a product's own seed asks.
	 * @return array<int|string,mixed>
	 */
	public static function apply( array $content, string $id, ?array $profile = null ): array {
		if ( self::$raw ) {
			return $content;
		}
		if ( null !== $profile && self::$seeding ) {
			// Off while asking: the prompt's summary makes the product dry-run its seed, which comes back through here.
			$state         = self::$seeding;
			self::$seeding = null;
			self::rewrite_own( $content, $id, $state );
			self::$seeding = $state;
		}
		if ( null === self::$maps ) {
			$state      = new State();
			self::$maps = State::BUILDING === $state->get( 'status' ) ? (array) $state->get( 'ai_maps' ) : array();
		}
		$map = (array) ( self::$maps[ $id ] ?? array() );
		if ( ! $map ) {
			return $content;
		}
		$content  = self::new_jobs( $content, self::swap( $content, $map ) );
		$provider = null !== $profile ? Registry::get( $id ) : null;
		$renamed  = array_values( array_filter( $map, static fn( $text, $was ): bool => $text !== $was, ARRAY_FILTER_USE_BOTH ) );
		return $provider ? $provider->ai_fit( $content, array( 'renamed' => $renamed ) + (array) ( self::$seeding ?? new State() )->get( 'brief' ) ) : $content;
	}

	/**
	 * A company or job that became another one loses the facts of the sample: its logo, trade, size and website, and its pay.
	 *
	 * An empty field shows nothing; a hospital listed under retail, or a job in Manchester paid in rupees, is wrong.
	 *
	 * @param array<int|string,mixed> $was Content before rewriting, with the rows of content/careerboard.php.
	 * @param array<int|string,mixed> $now The same, rewritten.
	 * @return array<int|string,mixed>
	 */
	public static function new_jobs( array $was, array $now ): array {
		if ( ! isset( $was['companies'], $was['jobs'] ) ) {
			return $now;
		}
		$renamed = array();
		foreach ( $was['companies'] as $i => $company ) {
			if ( $company[1] !== $now['companies'][ $i ][1] ) {
				$renamed[ $i ]          = true;
				$now['companies'][ $i ] = array_replace( $now['companies'][ $i ], array_fill_keys( array( 3, 4, 6 ), '' ) );
				unset( $now['logos'][ $i ] );
			}
		}
		foreach ( $was['jobs'] as $i => $job ) {
			if ( isset( $renamed[ $job[0] ] ) || $job[1] !== $now['jobs'][ $i ][1] ) {
				$now['jobs'][ $i ] = array_replace( $now['jobs'][ $i ], array_fill_keys( array( 6, 7, 10 ), '' ) );
			}
		}
		return $now;
	}

	/**
	 * The names of a provider's main items that visitors can see, in order: those an idea's promised names can replace.
	 *
	 * @param Provider                $provider Provider.
	 * @param array<int|string,mixed> $content  Its content, in our shape or the product's own.
	 * @return string[]
	 */
	public static function names( Provider $provider, array $content ): array {
		$keys = $provider->ai_names();
		$list = (string) array_shift( $keys );
		if ( ! $keys ) {
			return array();
		}
		$rows = array_is_list( $content ) ? $content : (array) ( $content[ $list ] ?? array() );
		if ( ! $rows ) {
			foreach ( array_filter( $content, 'is_array' ) as $groups ) { // Jetonomy's spaces sit inside its categories.
				foreach ( array_filter( $groups, 'is_array' ) as $group ) {
					$rows = array_merge( $rows, (array) ( $group[ $list ] ?? array() ) );
				}
			}
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! in_array( $row['status'] ?? 'published', array( 'published', 'publish' ), true ) || 'public' !== ( $row['visibility'] ?? 'public' ) || (int) ( $row['day'] ?? 0 ) < 0 ) {
				continue;
			}
			foreach ( $keys as $key ) {
				if ( is_string( $row[ $key ] ?? null ) && '' !== $row[ $key ] ) {
					$out[] = $row[ $key ];
					break;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * How many AI requests a provider's text needs (0 when it has none).
	 *
	 * @param string $id Provider id.
	 */
	public static function chunks( string $id ): int {
		return count( self::split( self::texts( $id ) ) );
	}

	/**
	 * Write one chunk of a provider's text for the brief, check it and add it to the build's translation map.
	 *
	 * @param Provider $provider Provider.
	 * @param int      $chunk    Chunk number.
	 * @param State    $state    Build state.
	 */
	public static function write( Provider $provider, int $chunk, State $state ): void {
		$id    = $provider->id();
		$known = (array) ( ( (array) $state->get( 'ai_maps' ) )[ $id ] ?? array() );
		// Without what an interrupted try of this step already wrote.
		$part = array_filter( self::split( self::texts( $id ) )[ $chunk ] ?? array(), static fn( array $t ): bool => ! isset( $known[ $t['text'] ] ) );
		if ( ! $part ) {
			return;
		}
		// The pages and a home page opening show the site's subject, so the AI picks their photos too.
		$content = self::curated( $provider );
		$ours    = 'pages' === $id || '' !== \WbcomDemo\Core\AbilityDemo::ns( $provider );
		if ( $ours && 'pages' !== $id && ! \WbcomDemo\Providers\Theme::can_lead( $provider, $state ) ) {
			// Its home picture is not on the page: picking one would only keep that photo from an item that is.
			$part = array_map( static fn( array $t ): array => array( 'photo' => '' ) + $t, $part );
		}
		// A group or a post takes a new subject too, so its photo is chosen with it. Not where the photos are the content (MediaVerse): there the text is about the photo.
		$paths = array_filter( self::pictures( $content, false ), static fn( string $path ): bool => ! str_starts_with( $path, 'photos/' ) );
		self::ask( $provider, $part, $state, self::names( $provider, $content ), $ours || ! $paths ? self::product_pictures( $state ) : null, 'photos/' );
		$provider->forget_content(); // WP-CLI runs every step in one process: the next read must see the pack.
	}

	/**
	 * The pictures the site's products ship, for the home page and the pages: one may show the site's subject when ours do not.
	 *
	 * @param State $state Build state.
	 * @return string[] Full paths.
	 */
	private static function product_pictures( State $state ): array {
		$out = array();
		foreach ( (array) $state->get( 'include' ) as $id ) {
			$provider = Registry::get( (string) $id );
			$out      = array_merge( $out, $provider && $provider->available() ? $provider->ai_pictures() : array() );
		}
		return $out;
	}

	/**
	 * Whether some of a product's texts in this build are still the samples, because the AI did not finish them.
	 *
	 * @param string $id Provider id.
	 */
	public static function sampled( string $id ): bool {
		return in_array( $id, (array) ( new State() )->get( 'ai_sampled' ), true );
	}

	/**
	 * Add new texts to the build's map, saved at once: a request that is cut off later keeps them.
	 *
	 * @param string               $id    Provider id.
	 * @param array<string,string> $map   Original => new.
	 * @param State                $state Build state.
	 */
	private static function learn( string $id, array $map, State $state ): void {
		$maps        = (array) $state->get( 'ai_maps' );
		$maps[ $id ] = array_merge( (array) ( $maps[ $id ] ?? array() ), $map );
		$state->set( 'ai_maps', $maps )->set( 'ai_wrote', array_values( array_unique( array_merge( (array) $state->get( 'ai_wrote' ), array( $id ) ) ) ) )->save();
		self::$maps = $maps;
	}

	/**
	 * What the owner should know when the AI did not write everything: once for the whole site, with the reason.
	 *
	 * @param State $state Build state.
	 * @return string '' when it did.
	 */
	public static function note( State $state ): string {
		$sampled = (array) $state->get( 'ai_sampled' );
		if ( ! $sampled ) {
			return '';
		}
		$labels = array_map( static fn( $id ): string => (string) ( Registry::get( (string) $id )?->label() ?? $id ), $sampled );
		$what   = $state->get( 'ai_wrote' )
			/* translators: %s: comma-separated product names. */
			? sprintf( __( 'The AI did not write all your texts. Some are still our samples: %s.', 'wbcom-demo-installer' ), implode( ', ', $labels ) )
			: __( 'The AI could not write your texts, so the site has our sample texts.', 'wbcom-demo-installer' );
		return $what . ' ' . $state->get( 'ai_reason' ) . ' ' . __( 'You can edit the texts, or remove this demo and build it again.', 'wbcom-demo-installer' );
	}

	/**
	 * Run a product's own seed with this build's state, so the text it passes through the filter is rewritten.
	 *
	 * @param State    $state Build state.
	 * @param callable $seed  The seed call.
	 * @return mixed What the seed returned.
	 */
	public static function seeding( State $state, callable $seed ) {
		self::$seeding = $state->get( 'brief' ) ? $state : null;
		try {
			return $seed();
		} finally {
			self::$seeding = null;
		}
	}

	/**
	 * Rewrite the text a product's own seed passed in that this build has not rewritten yet, into the build's map.
	 *
	 * @param array<int|string,mixed> $content Content the product passed.
	 * @param string                  $id      Its id.
	 * @param State                   $state   Build state.
	 */
	private static function rewrite_own( array $content, string $id, State $state ): void {
		$provider = Registry::get( $id );
		if ( ! $provider ) {
			return;
		}
		$maps  = (array) $state->get( 'ai_maps' );
		$known = (array) ( $maps[ $id ] ?? array() );
		$found = array();
		$brief = (array) $state->get( 'brief' );
		// Here a category is the name visitors read, not a slug; the site's town is set by ai_fit() and never reworded.
		$skip  = array_merge( array_diff( self::SKIP_KEYS, array( 'category' ) ), $provider->ai_skip_keys() );
		$names = self::names( $provider, $content );
		$known = array_merge( $provider->ai_promised( $content, $brief ), $known );
		if ( $known ) {
			$maps[ $id ] = $known; // Kept before any request: a promised event is there even when the AI fails.
			$state->set( 'ai_maps', $maps );
			self::$maps = $maps;
		}
		self::collect( $provider->ai_fit( self::swap( $content, array_intersect_key( $known, array_flip( $names ) ) ), $brief ), $skip, array_flip( array_merge( $provider->ai_keep(), array( (string) ( $brief['city'] ?? '' ) ) ) ), '', $found );
		$todo = array_values( array_filter( $found, static fn( array $t ): bool => ! isset( $known[ $t['text'] ] ) && ! in_array( $t['text'], $known, true ) ) );
		// Every picture the product ships, by path: the sample's own may show its old town or dish.
		$pictures = array_values( array_column( array_map( static fn( string $file ): array => array( basename( $file ), $file ), array_merge( self::pictures( $content ), $provider->ai_pictures() ) ), 1, 0 ) );
		foreach ( self::split( $todo ) as $part ) {
			if ( ! self::ask( $provider, $part, $state, $names, $pictures ) ) {
				return; // The AI does not answer: the product's own text is used for the rest.
			}
		}
	}

	/**
	 * Have one chunk rewritten into the build's map. An answer that is too long or unusable is asked for again in halves;
	 * what still fails keeps the sample text, and the finish screen says which product has some.
	 *
	 * @param Provider                                                                         $provider Provider.
	 * @param array<int,array{text:string,photo:string,when?:string,in?:string,filed?:string}> $part     Texts, by index.
	 * @param State                                                                            $state    Build state.
	 * @param string[]                                                                         $names    See request().
	 * @param string[]|null                                                                    $own      See request().
	 * @param string                                                                           $dir      See request().
	 * @param int                                                                              $halved   How often this chunk was halved.
	 * @return bool False when the AI gave no answer at all, so asking for more is no use.
	 */
	private static function ask( Provider $provider, array $part, State $state, array $names, ?array $own, string $dir = '', int $halved = 0 ): bool {
		$map = self::request( $provider, $part, $state, $names, $own, $dir );
		if ( is_wp_error( $map ) && ! $halved && 'wbcom_demo_ai_long' !== $map->get_error_code() ) {
			$map = self::request( $provider, $part, $state, $names, $own, $dir ); // Once more: a model can fail its output format on one try and pass on the next.
		}
		if ( ! is_wp_error( $map ) ) {
			self::learn( $provider->id(), $map, $state );
			return true;
		}
		$answered = in_array( $map->get_error_code(), array( 'wbcom_demo_ai_long', 'wbcom_demo_ai_shape' ), true );
		if ( $answered && count( $part ) > 1 && $halved < 2 ) {
			$ok = true;
			foreach ( array_chunk( $part, (int) ceil( count( $part ) / 2 ), true ) as $half ) {
				$ok = $ok && self::ask( $provider, $half, $state, $names, $own, $dir, $halved + 1 );
			}
			return $ok;
		}
		$state->set( 'ai_reason', $map->get_error_message() );
		$state->set( 'ai_sampled', array_values( array_unique( array_merge( (array) $state->get( 'ai_sampled' ), array( $provider->id() ) ) ) ) )->save();
		return $answered;
	}

	/**
	 * The names other products of this site have: promised for them, or already given to their items.
	 *
	 * @param string $id    Provider id.
	 * @param State  $state Build state.
	 * @return string[]
	 */
	private static function names_elsewhere( string $id, State $state ): array {
		$named = (array) ( ( (array) $state->get( 'brief' ) )['named'] ?? array() );
		$out   = array();
		foreach ( (array) $state->get( 'ai_maps' ) as $other => $map ) {
			$provider = $other !== $id ? Registry::get( (string) $other ) : null;
			$out      = $provider ? array_merge( $out, array_values( array_intersect_key( (array) $map, array_flip( self::names( $provider, self::curated( $provider ) ) ) ) ) ) : $out;
		}
		$own = (array) ( $named[ $id ] ?? array() );
		unset( $named[ $id ] );
		return array_values( array_unique( array_diff( array_merge( $out, ...array_values( array_map( static fn( $promised ): array => array_values( (array) $promised ), $named ) ) ), $own ) ) );
	}

	/**
	 * Leave out a new name that another product of the site already has: a forum is not called like an event.
	 *
	 * @param array<string,string> $map       Original => new.
	 * @param string[]             $names     Originals that are names.
	 * @param string[]             $elsewhere Names of other products.
	 * @return array<string,string>
	 */
	public static function own_names( array $map, array $names, array $elsewhere ): array {
		$taken = array_flip( array_map( 'mb_strtolower', $elsewhere ) );
		return array_filter( $map, static fn( string $text, string $was ): bool => ! in_array( $was, $names, true ) || ! isset( $taken[ mb_strtolower( $text ) ] ), ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * One request to rewrite a chunk; the checked map, or why it was not used.
	 *
	 * @param Provider                                                                         $provider Provider.
	 * @param array<int,array{text:string,photo:string,when?:string,in?:string,filed?:string}> $part     Texts, by index.
	 * @param State                                                                            $state    Build state.
	 * @param string[]                                                                         $names    Texts that name the product's main items (names()).
	 * @param string[]|null                                                                    $own      The product's own pictures, when the AI picks each photo from them and ours; null keeps the photos.
	 * @param string                                                                           $dir      How this content writes the path of our photos; '' for a product's own content, which takes a full path.
	 * @return array<string,string>|\WP_Error
	 */
	private static function request( Provider $provider, array $part, State $state, array $names, ?array $own, string $dir ) {
		$brief = (array) $state->get( 'brief' );
		$known = (array) ( ( (array) $state->get( 'ai_maps' ) )[ $provider->id() ] ?? array() );
		$swap  = null === $own || ( '' !== $dir && '' !== (string) ( $brief['photos'] ?? '' ) ); // An open image source replaces our photos by search words; a product's own stay out of it.
		if ( ! $swap ) {
			unset( $brief['photos'] ); // No search words: see $library.
		}
		// The names the idea promised that no item has yet, and the items here that can take one.
		$names    = array_values( array_intersect( array_column( $part, 'text' ), $names ) );
		$promised = $names ? array_values( array_diff( (array) ( $brief['named'][ $provider->id() ] ?? array() ), $known ) ) : array();
		$filed    = (bool) array_column( $part, 'filed' ); // Items of several kinds, a few at a time: a promised name may have to wait for its kind.
		$replace  = '' !== (string) ( $brief['photos'] ?? '' );
		$pick     = array(); // Photo of a product's own row => the first item beside it, which chooses the new one.
		$items    = array();
		$ids      = array_flip(
			array_column(
				array_map(
					static fn( array $t, int $n ): array => array(
						'n'    => 't' . $n,
						'text' => $t['text'],
					),
					$part,
					array_keys( $part )
				),
				'text',
				'n'
			)
		); // Text => id.
		foreach ( $part as $n => $item ) {
			$photo = $item['photo'];
			if ( ! $swap && '' !== $photo ) {
				$chosen = basename( (string) ( $known[ $dir . $photo ] ?? '' ) );
				$first  = ! isset( $pick[ $photo ] ) && '' === $chosen;
				$pick  += $first ? array( $photo => $n ) : array();
				// A photo two items share is chosen by the first; the text of the other must fit it too.
				$photo = $first ? 'choose' : ( '' !== $chosen ? self::shows( $chosen ) : ( $pick[ $photo ] !== $n ? 'same as t' . $pick[ $photo ] : '' ) );
			}
			$in      = (string) ( $item['in'] ?? '' );
			$items[] = array_filter(
				array(
					'id'    => 't' . $n,
					'text'  => $item['text'],
					// A photo that is replaced is only flagged: its file name would lead the AI to describe the old picture.
					'photo' => $replace && '' !== $photo ? 'yes' : $photo,
					'when'  => $item['when'] ?? '',
					'in'    => $known[ $in ] ?? $ids[ $in ] ?? $in,
					'filed' => $item['filed'] ?? '',
					'item'  => $promised && in_array( $item['text'], $names, true ) ? 'name' : '',
				)
			);
		}
		$paths     = array_combine( array_map( 'basename', (array) $own ), (array) $own ); // The AI sees file names only.
		$library   = $pick ? self::library( array_keys( $paths ), (array) $state->get( 'ai_maps' ) ) : array();
		$elsewhere = $names ? self::names_elsewhere( $provider->id(), $state ) : array();
		$answer    = Assistant::json( self::system( $brief, (bool) $library ), self::prompt( $provider, $brief, $items, $promised, $library, $elsewhere, $filed ), self::schema( $replace || $library ), 8000 );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		// New texts this product already uses, so a later chunk cannot reuse one for a different original.
		$map = self::check( $part, $answer, array_flip( $known ), $promised );
		if ( count( $map ) < 0.6 * count( $part ) ) {
			return new \WP_Error( 'wbcom_demo_ai_shape', __( 'The AI text did not pass the check.', 'wbcom-demo-installer' ) );
		}
		$map = self::own_names( $map, $names, $elsewhere );
		// A promised name the AI gave to no item goes to the next one that can take it: the owner was told it will be there.
		foreach ( $filed ? array() : array_diff( $promised, $map ) as $name ) {
			foreach ( $names as $old ) {
				if ( ! in_array( $map[ $old ] ?? '', $promised, true ) ) {
					$map[ $old ] = $name;
					break;
				}
			}
		}
		if ( $replace || $library ) {
			$queries = array();
			foreach ( (array) ( $answer['items'] ?? array() ) as $row ) {
				$n    = is_array( $row ) ? (int) substr( (string) ( $row['id'] ?? '' ), 1 ) : -1;
				$file = (string) ( $part[ $n ]['photo'] ?? '' );
				if ( '' !== $file && is_string( $row['image'] ?? null ) ) {
					$queries[ $file ] = $queries[ $file ] ?? $row['image'];
				}
			}
			if ( $replace ) {
				Photos::want( $queries, $state );
			}
			$from = '' !== $dir ? $dir : WBCOM_DEMO_DIR . 'media/photos/';
			foreach ( $library ? self::choose( array_keys( $pick ), $queries, array_keys( $library ) ) : array() as $file => $chosen ) {
				$map[ $dir . $file ] = $paths[ $chosen ] ?? $from . $chosen;
			}
		}
		return $map;
	}

	/**
	 * The picture files in a product's own content.
	 *
	 * @param array<int|string,mixed> $content Content.
	 * @param bool                    $names   File names only, else as written.
	 * @return string[]
	 */
	private static function pictures( array $content, bool $names = true ): array {
		$out = array();
		array_walk_recursive(
			$content,
			static function ( $v ) use ( &$out, $names ): void {
				if ( is_string( $v ) && self::is_photo( $v ) ) {
					$out[] = $names ? basename( $v ) : $v;
				}
			}
		);
		return array_values( array_unique( $out ) );
	}

	/**
	 * The pictures the AI can pick from: the product's own and ours, those this build already uses last. They stay in the list:
	 * a fitting picture seen before is better than one of something else.
	 *
	 * @param string[]                           $own  The product's own.
	 * @param array<string,array<string,string>> $maps What was rewritten so far, by product.
	 * @return array<string,string> File => what it shows.
	 */
	private static function library( array $own, array $maps ): array {
		$used = array_map( 'basename', array_merge( array(), ...array_values( array_map( 'array_values', $maps ) ) ) );
		$all  = array_values( array_unique( array_merge( $own, array_map( 'basename', (array) glob( WBCOM_DEMO_DIR . 'media/photos/*.jpg' ) ) ) ) );
		$out  = array();
		foreach ( array_merge( array_diff( $all, $used ), array_intersect( $all, $used ) ) as $file ) {
			$out[ $file ] = self::shows( $file ) . ( in_array( $file, $used, true ) ? ' (already on another page)' : '' );
		}
		return $out;
	}

	/**
	 * What a picture shows, in words; its file name when we have none (a picture added by a content pack).
	 *
	 * @param string $file File name.
	 */
	private static function shows( string $file ): string {
		static $words = null;
		$words      ??= (array) require WBCOM_DEMO_DIR . 'content/pictures.php';
		return (string) ( $words[ $file ] ?? str_replace( '-', ' ', pathinfo( $file, PATHINFO_FILENAME ) ) );
	}

	/** Pictures that suit most sites, for an item the AI gave none: people and tables first, then towns and desks; no nature, which is a subject of its own. */
	private const NEUTRAL = array( 'coffee-and-friends.jpg', 'cafe-friends.jpg', 'creative-studio-portrait.jpg', 'golden-city-skyline.jpg', 'ruler-and-laptop-on-a-desk.jpg', 'street-lights-on-a-busy-night-in-midtown.jpg', 'open-books.jpg', 'abstract-light.jpg' );

	/**
	 * One picture for every item: the one the AI picked, else a neutral one. Never none, which would leave a box with a letter.
	 *
	 * @param string[]             $files   The items' old pictures.
	 * @param array<string,string> $picked  Old picture => the AI's pick.
	 * @param string[]             $library Files it could pick.
	 * @return array<string,string> Old picture => new one.
	 */
	public static function choose( array $files, array $picked, array $library ): array {
		$out = array();
		foreach ( $files as $file ) {
			$pick = (string) ( $picked[ $file ] ?? '' );
			if ( in_array( $pick, $library, true ) && count( array_keys( $out, $pick, true ) ) < 2 ) { // Twice at most: one that fits beats one about something else.
				$out[ $file ] = $pick;
			}
		}
		foreach ( array_diff( $files, array_keys( $out ) ) as $file ) {
			$left         = array_diff( array_intersect( self::NEUTRAL, $library ), $out );
			$out[ $file ] = (string) ( $left ? reset( $left ) : self::NEUTRAL[ count( $out ) % count( self::NEUTRAL ) ] );
		}
		return $out;
	}

	/**
	 * Every distinct human text in a provider's curated content, in a stable order, each with the photo shown
	 * beside it (so a caption still describes its picture).
	 *
	 * @param string $id Provider id.
	 * @return array<int,array{text:string,photo:string,when?:string,in?:string,filed?:string}>
	 */
	public static function texts( string $id ): array {
		$provider = Registry::get( $id );
		if ( ! $provider ) {
			return array();
		}
		$content = self::curated( $provider );
		$skip    = array_merge( self::SKIP_KEYS, $provider->ai_skip_keys() );
		$keep    = array_flip( $provider->ai_keep() );
		$found   = array();
		self::collect( $content, $skip, $keep, '', $found, '', array_column( array_merge( array_filter( (array) ( $content['spaces'] ?? array() ), 'is_array' ), array_filter( (array) ( $content['subspaces'] ?? array() ), 'is_array' ) ), 'name', 'slug' ) );
		return array_values( $found );
	}

	/**
	 * A provider's curated content, before any rewriting: only the home section when the product seeds its own demo.
	 *
	 * @param Provider $provider Provider.
	 * @return array<int|string,mixed>
	 */
	private static function curated( Provider $provider ): array {
		$file = WBCOM_DEMO_DIR . 'content/' . $provider->id() . '.php';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		self::$raw = true;
		/** This filter is documented in src/Core/Provider.php */
		$content   = (array) apply_filters( 'wbcom_demo_content', (array) require $file, $provider->id() );
		self::$raw = false;
		return '' !== \WbcomDemo\Core\AbilityDemo::ns( $provider ) ? array( 'home' => $content['home'] ?? array() ) : $content;
	}

	/**
	 * Walk the content and collect human text.
	 *
	 * @param mixed                                                                               $node  Value.
	 * @param string[]                                                                            $skip  Keys never rewritten.
	 * @param array<string,int>                                                                   $keep  Values never rewritten.
	 * @param string                                                                              $photo Photo of the row this value sits in.
	 * @param array<string,array{text:string,photo:string,when?:string,in?:string,filed?:string}> $found Text => item.
	 * @param string                                                                              $when  The day and time of the item the text belongs to, '' for none.
	 * @param array<string,string>                                                                $group Name of each group by its slug: a post's row holds the slug.
	 * @param string                                                                              $in    The group the text was posted in, '' for none.
	 * @param string                                                                              $filed What the site files the item as, '' for nothing.
	 */
	private static function collect( $node, array $skip, array $keep, string $photo, array &$found, string $when = '', array $group = array(), string $in = '', string $filed = '' ): void {
		if ( is_string( $node ) ) {
			if ( ! isset( $found[ $node ] ) && ! isset( $keep[ $node ] ) && self::is_text( $node ) ) {
				$found[ $node ] = array(
					'text'  => $node,
					'photo' => $photo,
				) + array_filter(
					array(
						'when'  => $when,
						'in'    => $in,
						'filed' => $filed,
					)
				);
			}
			return;
		}
		if ( ! is_array( $node ) ) {
			return;
		}
		// The row's photo, if it has one, travels with its texts.
		foreach ( $node as $value ) {
			if ( is_string( $value ) && self::is_photo( $value ) ) {
				$photo = basename( $value );
				break;
			}
		}
		if ( is_int( $node['day'] ?? null ) && is_string( $node['time'] ?? null ) ) { // An event's texts must agree with its date.
			// time-ok: tells the AI which day the event falls on in the site's timezone; no visitor sees it.
			$when = wp_date( 'l, F', time() + $node['day'] * DAY_IN_SECONDS ) . ', ' . $node['time']
				. ( empty( $node['recurring'] ) ? '' : ', every week' ) . ( empty( $node['is_virtual'] ) ? ', at a venue' : ', online' )
				. ( empty( $node['promise'] ) ? '' : '. This event was promised as "' . $node['promise'] . '"' );
		}
		$filed = is_string( $node['filed_as'] ?? null ) ? $node['filed_as'] : $filed;
		if ( array_is_list( $node ) && is_string( $node[1] ?? null ) ) { // [ author, group slug, text ].
			$in = $group[ $node[1] ] ?? $in;
		}
		foreach ( $node as $key => $value ) {
			if ( is_string( $key ) && in_array( $key, $skip, true ) ) {
				continue;
			}
			self::collect( $value, $skip, $keep, $photo, $found, $when, $group, $in, $filed );
		}
	}

	/**
	 * Human text, not a slug, enum, id, path, link, time, number or code.
	 *
	 * @param string $s Value.
	 */
	private static function is_text( string $s ): bool {
		$s = trim( $s );
		// Links, whole email addresses and example domains stay; a mention token like {@3} inside text is fine.
		if ( mb_strlen( $s ) < 2 || self::is_photo( $s ) || preg_match( '#^(https?:|www\.|mailto:)|^[^\s@]+@[^\s@]+\.[a-z]{2,}$|\.example\b#i', $s ) ) {
			return false;
		}
		if ( preg_match( '/^[\d\s:.,$€£¥₹+\-\/%]+$/u', $s ) ) {
			return false; // Times, sizes, prices, numbers.
		}
		if ( ! preg_match( '/\s/u', $s ) ) {
			// One word: only an ordinary capitalised word ("Design", "Books"); slugs, codes and ids stay.
			return (bool) preg_match( '/^\p{Lu}\p{Ll}+$/u', $s );
		}
		return true;
	}

	/**
	 * A media library path or file name.
	 *
	 * @param string $s Value.
	 */
	private static function is_photo( string $s ): bool {
		return (bool) preg_match( '/\.(jpe?g|png|webp|gif)$/i', $s );
	}

	/**
	 * Group texts into requests of about CHUNK characters.
	 *
	 * @param array<int,array{text:string,photo:string,when?:string,in?:string,filed?:string}> $texts Texts.
	 * @return array<int,array<int,array{text:string,photo:string,when?:string,in?:string,filed?:string}>> Chunks, each keyed by the text's index.
	 */
	private static function split( array $texts ): array {
		$parts = array();
		$n     = 0;
		$size  = 0;
		foreach ( $texts as $i => $item ) {
			$len = mb_strlen( $item['text'] );
			if ( $size && $size + $len > self::CHUNK ) {
				++$n;
				$size = 0;
			}
			$parts[ $n ][ $i ] = $item;
			$size             += $len;
		}
		return $parts;
	}

	/**
	 * Replace every string the map knows, keeping everything else.
	 *
	 * @param mixed                $node Value.
	 * @param array<string,string> $map  Original => new.
	 * @return mixed
	 */
	private static function swap( $node, array $map ) {
		if ( is_string( $node ) ) {
			return $map[ $node ] ?? $node;
		}
		if ( is_array( $node ) ) {
			foreach ( $node as $k => $v ) {
				$node[ $k ] = self::swap( $v, $map );
			}
		}
		return $node;
	}

	/**
	 * Keep each rewritten text that is safe and still fits its place.
	 *
	 * @param array<int,array{text:string,photo:string,when?:string,in?:string,filed?:string}> $part   Texts sent, by index.
	 * @param array<string,mixed>                                                              $answer Decoded answer.
	 * @param array<string,string>                                                             $taken  New text => original, already used.
	 * @param string[]                                                                         $names  Names the idea promised: used as they are, however long the original was.
	 * @return array<string,string> Original => new.
	 */
	public static function check( array $part, array $answer, array $taken = array(), array $names = array() ): array {
		$back = array();
		foreach ( (array) ( $answer['items'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['text'] ) && is_string( $row['text'] ) ) {
				$back[ (string) $row['id'] ] = $row['text'];
			}
		}
		$map = array();
		foreach ( $part as $n => $item ) {
			$new = $back[ 't' . $n ] ?? null;
			if ( null === $new ) {
				continue;
			}
			$old = $item['text'];
			// Plain text only (content is created as the admin, who may post HTML), line breaks kept.
			$new = trim( implode( "\n", array_map( 'sanitize_text_field', explode( "\n", wp_strip_all_tags( $new ) ) ) ) );
			$max = max( 40, (int) ( mb_strlen( $old ) * 2.5 ) );
			if ( '' === $new || ( mb_strlen( $new ) > min( $max, 3000 ) && ! in_array( $new, $names, true ) ) ) {
				continue;
			}
			// Mention tokens ({@3}) and printf placeholders (%s, %1$s) must survive exactly.
			if ( self::tokens( $old ) !== self::tokens( $new ) ) {
				continue;
			}
			// Hashtags only where the original had them: each one becomes a site-wide tag the build must record.
			if ( ! preg_match( '/(^|\s)#\p{L}/u', $old ) && preg_match( '/(^|\s)#\p{L}/u', $new ) ) {
				continue;
			}
			// Two originals must not become one text: categories would merge and names repeat. The later one keeps its
			// original text.
			if ( isset( $taken[ $new ] ) && $taken[ $new ] !== $old ) {
				continue;
			}
			$taken[ $new ] = $old;
			$map[ $old ]   = $new;
		}
		return $map;
	}

	/**
	 * Tokens a text must keep, sorted.
	 *
	 * @param string $s Text.
	 * @return string[]
	 */
	private static function tokens( string $s ): array {
		preg_match_all( '/\{@\d+\}|%(?:\d+\$)?[sd]/', $s, $m );
		$t = $m[0];
		sort( $t );
		return $t;
	}

	/**
	 * Instructions.
	 *
	 * @param array<string,mixed> $brief  The idea the owner picked.
	 * @param bool                $choose Whether the AI chooses each item's photo from our library.
	 */
	private static function system( array $brief, bool $choose = false ): string {
		return 'You rewrite the sample content of a demo website so it fits one specific site. You receive short texts '
			. 'with ids: names, titles, descriptions, posts, replies and bios. Return every id with its new text. Keep each '
			. 'text\'s role and length close to the original (a title stays a short title, a reply stays a short reply, a '
			. 'one-word category stays one or two words). The originals come from a general demo: when one is about something this '
			. 'site would not have, such as a jazz night on a running club\'s site, replace its subject, and every name in it, with '
			. 'something this site really would have. Invented names of clubs, companies and organizers are about the old subject too: rename them. '
			. 'A text with "when" is about something on that weekday, month and time, in that place: never let it say another day, time of day or season, or online for something at a venue. When it names a promised event, the text is about exactly that event. Signed-in members read the pages too: a button never says to create an account, sign up or log in. Write the site\'s name in full or leave it out, never a part of it. Different texts stay different: never give two ids the same new '
			. 'text, ' . ( isset( $brief['city'] ) && '' === $brief['city'] ? 'and give each venue its own. The owner named no place: never name a real town, country, street or neighbourhood' : 'and give each place, street or neighbourhood its own (a site in one city has many)' ) . '. Keep every token like {@3}, %s or %1$s exactly as it appears, '
			. 'in the same text. Add hashtags only to texts that already have hashtags, and make them about the new text. A text with "in" was posted in the group of that name, or the group that id names: it is about what people do in that group. A text with "filed" is about something the site files as that, so name something of that kind: a restaurant stays a place to eat, a park stays a park. Invent its name: use a real place only when the owner was promised it by name. A main heading, such as "Meet people over music, food and good ideas", says who meets here and what they do together, in 4 to 8 words: never only discover, explore or welcome. Write as the real members of this site would: specific, warm, believable, varied voices, '
			. 'no marketing tone, no emoji, no links, no prices or numbers that were not in the original, no real people\'s '
			. 'names. Plain text only, no HTML or Markdown. Write in ' . ( (string) ( $brief['language'] ?? 'English' ) ) . '.'
			. ( '' !== (string) ( $brief['photos'] ?? '' )
				? ' For every item that has a photo, also give "image": 2 to 5 plain English search words for a stock photo that fits '
					. 'the new text and shows what this site is about; name the site\'s main subject in most of them (a place, object, activity or scene; no named people, brands or logos).'
				: ( $choose
					? ' For every item whose photo is "choose", also give "image": the file name from the list of pictures whose description fits that item and the texts after it best. Judge by what the picture shows, never by its file name. Look for the site\'s subject first, then for the kind of moment: people at a table for a social evening, a path for something outdoors, a desk for work. Food only for an item about eating, and the same for music, sport, nature and art. When nothing fits, take one of people together or a desk. Always answer with a file from the list. Use each once; a second use is better only than a picture about another subject. A "photo" that says what it shows, or names another id, is settled: the new text must fit it.'
					: ' When an item has a photo, the new text must still fit what that photo shows (the file name describes it).' ) )
			. ( '' !== Guides::get( 'site' ) ? "\n\nAbout the whole site: " . Guides::get( 'site' ) : '' );
	}

	/**
	 * The request.
	 *
	 * @param Provider                        $provider Provider.
	 * @param array<string,mixed>             $brief    Brief.
	 * @param array<int,array<string,string>> $items    Texts with ids.
	 * @param string[]                        $promised Names items here must get.
	 * @param array<string,string>            $library  Picture files to choose from, each with what it shows.
	 * @param string[]                        $taken    Names other parts of the site have.
	 * @param bool                            $filed    Whether the items are of fixed kinds, so a promised name can wait for one of its kind.
	 */
	private static function prompt( Provider $provider, array $brief, array $items, array $promised = array(), array $library = array(), array $taken = array(), bool $filed = false ): string {
		$guide = Guides::get( $provider->id() );
		$guide = '' !== $guide ? "\n\nWhat good content is here: " . $guide : '';
		if ( in_array( $provider->id(), array( 'careerboard', 'jobmanager' ), true ) ) {
			$guide .= "\n\nThe jobs are listed without pay: no text names an amount or says that the pay is shown.";
		}
		if ( $promised ) {
			$guide .= "\n\nThe owner was promised these by name: \"" . implode( '", "', $promised ) . '". Give each to one id marked "item": "name", the one it suits best, as exactly that text, and write the texts that follow it about that.'
				. ( $filed ? ' Only to an id whose "filed" is the kind of thing the name is: a fort is never a restaurant. Leave out a name that fits none here; more items follow.' : '' );
		}
		if ( $taken ) {
			$guide .= "\n\nOther parts of the site already have these names, so give none of them to an item here: \"" . implode( '", "', $taken ) . '".';
		}
		if ( $library ) {
			$guide .= "\n\nPictures to choose from, each with what it shows:\n" . implode( "\n", array_map( static fn( string $file, string $shows ): string => $file . ': ' . $shows, array_keys( $library ), $library ) );
		}
		return sprintf(
			"The site: %s, \"%s\".\nAbout it: %s\nWho it is for: %s\nTone: %s\nWhat it has: %s\n%s\n\nThese texts are the sample content for %s (%s). Rewrite each one for this site.%s\n\n%s",
			(string) ( $brief['name'] ?? '' ),
			(string) ( $brief['tagline'] ?? '' ),
			(string) ( $brief['description'] ?? '' ),
			(string) ( $brief['audience'] ?? '' ),
			(string) ( $brief['tone'] ?? '' ),
			implode( '; ', (array) ( $brief['highlights'] ?? array() ) ),
			self::parts(),
			$provider->label(),
			wp_strip_all_tags( $provider->summary() ),
			$guide,
			(string) wp_json_encode( $items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT )
		);
	}

	/**
	 * Which parts this site has and has not, so no text sends people to one that is missing.
	 */
	private static function parts(): string {
		$has = (array) ( new State() )->get( 'include' );
		if ( ! $has ) {
			return '';
		}
		$all  = array_keys( Ideas::products() );
		$name = static fn( array $ids ): string => implode( ', ', array_map( array( Understand::class, 'label' ), $ids ) );
		$not  = array_diff( $all, $has, array( 'pages' ) );
		return $not ? 'Its parts: ' . $name( array_diff( array_intersect( $all, $has ), array( 'pages' ) ) ) . '. It does not have these, so no text mentions them or what people do there: ' . $name( $not ) . '.' : '';
	}

	/**
	 * Answer schema (portable keywords only, see Ideas::schema()).
	 *
	 * @param bool $photos Whether to ask for photo search words.
	 * @return array<string,mixed>
	 */
	private static function schema( bool $photos = false ): array {
		$props = array(
			'id'   => array( 'type' => 'string' ),
			'text' => array( 'type' => 'string' ),
		);
		if ( $photos ) {
			$props['image'] = array(
				'type'        => 'string',
				'description' => 'Only for items with a photo, as the instructions say.',
			);
		}
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'items' ),
			'properties'           => array(
				'items' => array(
					'type'        => 'array',
					'description' => 'Every id that was sent, each once.',
					'items'       => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'id', 'text' ),
						'properties'           => $props,
					),
				),
			),
		);
	}
}
