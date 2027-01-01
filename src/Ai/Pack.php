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
	private const SKIP_KEYS = array( 'slug', 'image', 'file', 'login', 'type', 'icon', 'difficulty', 'roles', 'parent', 'space', 'category', 'url', 'site' );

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
		return $map ? self::swap( $content, $map ) : $content;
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
	 * @return string Empty when the chunk was used, else why it was not (for the build's warnings).
	 */
	public static function write( Provider $provider, int $chunk, State $state ): string {
		$parts = self::split( self::texts( $provider->id() ) );
		$part  = $parts[ $chunk ] ?? array();
		if ( ! $part ) {
			return '';
		}
		$map = self::ask( $provider, $part, $state );
		if ( is_string( $map ) ) {
			return $map;
		}
		$maps                    = (array) $state->get( 'ai_maps' );
		$maps[ $provider->id() ] = array_merge( (array) ( $maps[ $provider->id() ] ?? array() ), $map );
		$state->set( 'ai_maps', $maps );
		self::$maps = $maps;
		$provider->forget_content(); // WP-CLI runs every step in one process: the next read must see the pack.
		return '';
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
		self::collect( $content, array_merge( self::SKIP_KEYS, $provider->ai_skip_keys() ), array_flip( $provider->ai_keep() ), '', $found );
		$todo = array_values( array_filter( $found, static fn( array $t ): bool => ! isset( $known[ $t['text'] ] ) && ! in_array( $t['text'], $known, true ) ) );
		foreach ( self::split( $todo ) as $part ) {
			$map = self::ask( $provider, $part, $state, false );
			if ( is_string( $map ) ) {
				$state->set( 'notes', array_values( array_unique( array_merge( (array) $state->get( 'notes' ), array( $provider->label() . ': ' . $map ) ) ) ) );
				return; // The product's own text is used for the rest.
			}
			$known       = array_merge( $known, $map );
			$maps[ $id ] = $known; // Saved per chunk, so the next chunk's check sees what is taken.
			$state->set( 'ai_maps', $maps );
			self::$maps = $maps;
		}
	}

	/**
	 * Ask the AI to rewrite one chunk; the checked map, or why it was not used.
	 *
	 * @param Provider                                   $provider Provider.
	 * @param array<int,array{text:string,photo:string}> $part     Texts, by index.
	 * @param State                                      $state    Build state.
	 * @param bool                                       $swap     Whether these texts' photos can be replaced; a product's own cannot.
	 * @return array<string,string>|string
	 */
	private static function ask( Provider $provider, array $part, State $state, bool $swap = true ) {
		$brief = (array) $state->get( 'brief' );
		if ( ! $swap ) {
			unset( $brief['photos'] ); // No search words, and the text keeps fitting the product's own picture.
		}
		$replace = '' !== (string) ( $brief['photos'] ?? '' );
		$items   = array();
		foreach ( $part as $n => $item ) {
			$items[] = array_filter(
				array(
					'id'    => 't' . $n,
					'text'  => $item['text'],
					// A photo that is replaced is only flagged: its file name would lead the AI to describe the old picture.
					'photo' => $replace && '' !== $item['photo'] ? 'yes' : $item['photo'],
				)
			);
		}
		$ask    = static fn() => Assistant::json( self::system( $brief ), self::prompt( $provider, $brief, $items ), self::schema( '' !== (string) ( $brief['photos'] ?? '' ) ), 8000 );
		$answer = $ask();
		if ( is_wp_error( $answer ) ) {
			$answer = $ask(); // Once more: a model can fail its output format on one try and pass on the next.
		}
		if ( is_wp_error( $answer ) ) {
			return $answer->get_error_message();
		}
		// New texts this product already uses, so a later chunk cannot reuse one for a different original.
		$map = self::check( $part, $answer, array_flip( (array) ( ( (array) $state->get( 'ai_maps' ) )[ $provider->id() ] ?? array() ) ) );
		if ( count( $map ) < 0.6 * count( $part ) ) {
			return __( 'the AI text did not pass the check, so the sample text was used', 'wbcom-demo-installer' );
		}
		if ( '' !== (string) ( $brief['photos'] ?? '' ) ) {
			$queries = array();
			foreach ( (array) ( $answer['items'] ?? array() ) as $row ) {
				$n    = is_array( $row ) ? (int) substr( (string) ( $row['id'] ?? '' ), 1 ) : -1;
				$file = (string) ( $part[ $n ]['photo'] ?? '' );
				if ( '' !== $file && is_string( $row['image'] ?? null ) ) {
					$queries[ $file ] = $row['image'];
				}
			}
			Photos::want( $queries, $state );
		}
		return $map;
	}

	/**
	 * Every distinct human text in a provider's curated content, in a stable order, each with the photo shown
	 * beside it (so a caption still describes its picture).
	 *
	 * @param string $id Provider id.
	 * @return array<int,array{text:string,photo:string}>
	 */
	public static function texts( string $id ): array {
		$provider = Registry::get( $id );
		if ( ! $provider ) {
			return array();
		}
		$file = WBCOM_DEMO_DIR . 'content/' . $id . '.php';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		self::$raw = true;
		/** This filter is documented in src/Core/Provider.php */
		$content   = (array) apply_filters( 'wbcom_demo_content', (array) require $file, $id );
		self::$raw = false;
		if ( '' !== \WbcomDemo\Core\AbilityDemo::ns( $provider ) ) {
			$content = array( 'home' => $content['home'] ?? array() ); // The product writes the rest itself.
		}
		$skip  = array_merge( self::SKIP_KEYS, $provider->ai_skip_keys() );
		$keep  = array_flip( $provider->ai_keep() );
		$found = array();
		self::collect( $content, $skip, $keep, '', $found );
		return array_values( $found );
	}

	/**
	 * Walk the content and collect human text.
	 *
	 * @param mixed                                         $node  Value.
	 * @param string[]                                      $skip  Keys never rewritten.
	 * @param array<string,int>                             $keep  Values never rewritten.
	 * @param string                                        $photo Photo of the row this value sits in.
	 * @param array<string,array{text:string,photo:string}> $found Text => item.
	 */
	private static function collect( $node, array $skip, array $keep, string $photo, array &$found ): void {
		if ( is_string( $node ) ) {
			if ( ! isset( $found[ $node ] ) && ! isset( $keep[ $node ] ) && self::is_text( $node ) ) {
				$found[ $node ] = array(
					'text'  => $node,
					'photo' => $photo,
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
		foreach ( $node as $key => $value ) {
			if ( is_string( $key ) && in_array( $key, $skip, true ) ) {
				continue;
			}
			self::collect( $value, $skip, $keep, $photo, $found );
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
	 * @param array<int,array{text:string,photo:string}> $texts Texts.
	 * @return array<int,array<int,array{text:string,photo:string}>> Chunks, each keyed by the text's index.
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
	 * @param array<int,array{text:string,photo:string}> $part   Texts sent, by index.
	 * @param array<string,mixed>                        $answer Decoded answer.
	 * @param array<string,string>                       $taken  New text => original, already used.
	 * @return array<string,string> Original => new.
	 */
	public static function check( array $part, array $answer, array $taken = array() ): array {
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
			if ( '' === $new || mb_strlen( $new ) > min( $max, 3000 ) ) {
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
	 * @param array<string,mixed> $brief The idea the owner picked.
	 */
	private static function system( array $brief ): string {
		return 'You rewrite the sample content of a demo website so it fits one specific site. You receive short texts '
			. 'with ids: names, titles, descriptions, posts, replies and bios. Return every id with its new text. Keep each '
			. 'text\'s role and length close to the original (a title stays a short title, a reply stays a short reply, a '
			. 'one-word category stays one or two words). Different texts stay different: never give two ids the same new '
			. 'text, and give each place, street or neighbourhood its own (a site in one city has many). Keep every token like {@3}, %s or %1$s exactly as it appears, '
			. 'in the same text. Add hashtags only to texts that already have hashtags. Write as the real members of this site would: specific, warm, believable, varied voices, '
			. 'no marketing tone, no emoji, no links, no prices or numbers that were not in the original, no real people\'s '
			. 'names. Plain text only, no HTML or Markdown. Write in ' . ( (string) ( $brief['language'] ?? 'English' ) ) . '.'
			. ( '' !== (string) ( $brief['photos'] ?? '' )
				? ' For every item that has a photo, also give "image": 2 to 5 plain English search words for a stock photo that fits '
					. 'the new text and shows what this site is about; name the site\'s main subject in most of them (a place, object, activity or scene; no named people, brands or logos).'
				: ' When an item has a photo, the new text must still fit what that photo shows (the file name describes it).' )
			. ( '' !== Guides::get( 'site' ) ? "\n\nAbout the whole site: " . Guides::get( 'site' ) : '' );
	}

	/**
	 * The request.
	 *
	 * @param Provider                        $provider Provider.
	 * @param array<string,mixed>             $brief    Brief.
	 * @param array<int,array<string,string>> $items    Texts with ids.
	 */
	private static function prompt( Provider $provider, array $brief, array $items ): string {
		$guide = Guides::get( $provider->id() );
		return sprintf(
			"The site: %s, \"%s\".\nAbout it: %s\nWho it is for: %s\nTone: %s\nWhat it has: %s\n\nThese texts are the sample content for %s (%s). Rewrite each one for this site.%s\n\n%s",
			(string) ( $brief['name'] ?? '' ),
			(string) ( $brief['tagline'] ?? '' ),
			(string) ( $brief['description'] ?? '' ),
			(string) ( $brief['audience'] ?? '' ),
			(string) ( $brief['tone'] ?? '' ),
			implode( '; ', (array) ( $brief['highlights'] ?? array() ) ),
			$provider->label(),
			wp_strip_all_tags( $provider->summary() ),
			'' !== $guide ? "\n\nWhat good content is here: " . $guide : '',
			(string) wp_json_encode( $items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT )
		);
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
				'description' => 'Only for items with a photo: search words for a matching stock photo.',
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
