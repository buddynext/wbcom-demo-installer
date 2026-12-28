<?php
/**
 * Photos from an open image source in place of the installer's own library, chosen by the owner on Review.
 *
 * The AI writes search words for each library photo next to the text it rewrites (Pack). The build runs a few searches
 * on what most of those words share (Openverse needs no account but allows 10 searches a day; Pixabay needs the owner's
 * free API key), then gives each photo the best match and stages the file; Context::media() then
 * hands the staged file to whatever would have used the library photo, so it lands in the Media Library through the
 * same path, is recorded in the ledger and goes with Remove everything. Any miss keeps the library photo.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

use WbcomDemo\Core\State;

defined( 'ABSPATH' ) || exit;

/**
 * Open image sources.
 */
final class Photos {

	/**
	 * Option holding the owner's Pixabay API key (saved only when the owner enters one; removed on uninstall).
	 */
	public const KEY_OPTION     = 'wbcom_demo_pixabay_key';
	public const DEFAULT_OPTION = 'wbcom_demo_photo_source';

	/**
	 * Most photos one build fetches; the rest stay library photos.
	 */
	private const MAX = 30;

	/**
	 * Photos fetched per build request.
	 */
	private const BATCH = 4;

	/**
	 * Search results tried per photo before the library photo is kept.
	 */
	private const TRIES = 3;

	/**
	 * Most searches one build makes: Openverse answers 10 a day without an account.
	 */
	private const SEARCHES = 8;

	/**
	 * Largest file used: BuddyNext takes no cover above 2 MB.
	 */
	private const MAX_BYTES = 2 * MB_IN_BYTES;

	/**
	 * Library folders whose photos may be swapped. Avatars stay: stock faces must not stand in for sample people.
	 */
	public const FOLDERS = array( 'photos', 'products', 'covers' );

	/**
	 * The source to use: 'openverse', 'pixabay' (only with a saved key), or '' for the installer's library.
	 *
	 * @param string $asked What the wizard or WP-CLI asked for.
	 */
	public static function source( string $asked ): string {
		if ( 'openverse' === $asked || ( 'pixabay' === $asked && '' !== self::key() ) ) {
			return $asked;
		}
		return '';
	}

	/**
	 * The owner's default photo source for AI builds (Settings), while that source can still be used.
	 */
	public static function default(): string {
		return self::source( (string) get_option( self::DEFAULT_OPTION, '' ) );
	}

	/**
	 * Save the default photo source; one that cannot be used now is refused.
	 *
	 * @param string $source '', openverse or pixabay.
	 * @return true|\WP_Error
	 */
	public static function save_default( string $source ) {
		if ( '' !== $source && self::source( $source ) !== $source ) {
			return new \WP_Error( 'wbcom_demo_photo_source', __( 'Save a Pixabay API key first.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		'' === $source ? delete_option( self::DEFAULT_OPTION ) : update_option( self::DEFAULT_OPTION, $source, false );
		return true;
	}

	/**
	 * The saved Pixabay key.
	 */
	private static function key(): string {
		return (string) get_option( self::KEY_OPTION, '' );
	}

	/**
	 * Save or clear the Pixabay key. Pixabay keys are letters, digits and dashes.
	 *
	 * @param string $key Key; '' removes it.
	 * @return bool|\WP_Error
	 */
	public static function save_key( string $key ) {
		$key = trim( $key );
		if ( '' === $key ) {
			delete_option( self::KEY_OPTION );
			return true;
		}
		if ( ! preg_match( '/^[A-Za-z0-9-]{10,64}$/', $key ) ) {
			return new \WP_Error( 'wbcom_demo_pixabay_key', __( 'That does not look like a Pixabay API key. Copy it from pixabay.com/api/docs while signed in.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		update_option( self::KEY_OPTION, $key, false );
		return true;
	}

	/**
	 * What the wizard shows about the sources. The key itself is never sent back.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function sources(): array {
		return array(
			array(
				'id'    => '',
				'label' => __( 'Installer photos', 'wbcom-demo-installer' ),
				'about' => __( 'The photos that come with the installer. Nothing is downloaded.', 'wbcom-demo-installer' ),
				'ready' => true,
			),
			array(
				'id'    => 'openverse',
				'label' => __( 'Openverse', 'wbcom-demo-installer' ),
				'about' => __( 'Openly licensed photos from WordPress.org\'s Openverse that match your site. No account needed; each photo keeps its credit in its caption.', 'wbcom-demo-installer' ),
				'ready' => true,
				'url'   => 'https://openverse.org',
			),
			array(
				'id'     => 'pixabay',
				'label'  => __( 'Pixabay', 'wbcom-demo-installer' ),
				'about'  => __( 'Free photos from Pixabay that match your site. Needs a free Pixabay account: sign up, then copy your API key from the API documentation page.', 'wbcom-demo-installer' ),
				'ready'  => '' !== self::key(),
				'url'    => 'https://pixabay.com/api/docs/',
				'signup' => 'https://pixabay.com/accounts/register/',
			),
		);
	}

	/**
	 * Note the AI's search words for library photos (Pack calls this with each answered chunk).
	 *
	 * @param array<string,string> $queries File name => search words.
	 * @param State                $state   Build state.
	 */
	public static function want( array $queries, State $state ): void {
		$all = (array) $state->get( 'photo_queries' );
		foreach ( $queries as $file => $words ) {
			$file  = basename( (string) $file );
			$words = mb_substr( trim( sanitize_text_field( (string) $words ) ), 0, 80 );
			if ( '' === $words || isset( $all[ $file ] ) || count( $all ) >= self::MAX || ! self::swappable( $file ) ) {
				continue;
			}
			$all[ $file ] = $words;
		}
		$state->set( 'photo_queries', $all );
	}

	/**
	 * Whether a library file name belongs to a folder whose photos may be swapped.
	 *
	 * @param string $file File name.
	 */
	private static function swappable( string $file ): bool {
		foreach ( self::FOLDERS as $folder ) {
			if ( is_file( WBCOM_DEMO_DIR . 'media/' . $folder . '/' . $file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fetch the next few photos. True while more are left, so the engine runs the step again.
	 *
	 * @param State $state Build state.
	 */
	public static function step( State $state ): bool {
		$source = (string) ( ( (array) $state->get( 'brief' ) )['photos'] ?? '' );
		$map    = (array) $state->get( 'photo_map' );
		$tried  = (array) $state->get( 'photo_tried' );
		$todo   = array_diff_key( (array) $state->get( 'photo_queries' ), $map, array_flip( $tried ) );
		if ( '' === $source ) {
			return false;
		}
		list( $subject, $searches ) = self::searches( (array) $state->get( 'photo_queries' ) );
		$pool                       = (array) $state->get( 'photo_pool' );
		$asked                      = (int) $state->get( 'photo_asked' );
		if ( $todo && $asked < count( $searches ) ) {
			foreach ( array_slice( $searches, $asked, self::BATCH ) as $words ) {
				$hits = 'pixabay' === $source ? self::pixabay( $words ) : self::openverse( $words );
				++$asked;
				if ( null === $hits ) {
					$asked = count( $searches ); // Refused: every other search would be too.
					$state->set( 'photo_limit', true );
					break;
				}
				foreach ( $hits as $hit ) {
					$pool += array( $hit['series'] => $hit ); // One of a numbered series, or the site shows the same scene ten times.
				}
			}
			$state->set( 'photo_pool', $pool )->set( 'photo_asked', $asked );
			return true;
		}
		foreach ( array_slice( $todo, 0, self::BATCH, true ) as $file => $words ) {
			$tried[] = $file;
			$got     = self::fetch( (string) $words, '' !== $subject, $pool, (string) $file, (string) $state->get( 'build_id' ) );
			if ( $got ) {
				$map[ $file ] = $got + array( 'words' => (string) $words );
			}
		}
		$state->set( 'photo_pool', count( $todo ) > self::BATCH ? $pool : array() );
		$state->set( 'photo_map', $map )->set( 'photo_tried', $tried );
		$more = count( $todo ) > self::BATCH;
		$miss = count( $tried ) - count( $map );
		if ( ! $more && $miss > 0 && $state->get( 'photo_limit' ) ) {
			$state->set(
				'notes',
				array_merge(
					(array) $state->get( 'notes' ),
					array( 'pixabay' === $source ? __( 'Pixabay stopped answering: too many searches in a short time. Build again in a few minutes for more photos.', 'wbcom-demo-installer' ) : __( 'Openverse stopped answering: it allows 10 searches a day from one site. Build again tomorrow for more photos, or use Pixabay.', 'wbcom-demo-installer' ) )
				)
			);
		}
		if ( ! $more && $miss > 0 ) {
			$state->set(
				'notes',
				array_merge(
					(array) $state->get( 'notes' ),
					/* translators: 1: number of photos, 2: photo source name. */
					array( sprintf( _n( '%1$d photo could not be fetched from %2$s, so the installer\'s own photo is used there.', '%1$d photos could not be fetched from %2$s, so the installer\'s own photos are used there.', $miss, 'wbcom-demo-installer' ), $miss, 'pixabay' === $source ? 'Pixabay' : 'Openverse' ) )
				)
			);
		}
		return $more;
	}

	/**
	 * The words worth searching for in a photo's search words.
	 *
	 * @param string $words Search words.
	 * @return string[]
	 */
	private static function words( string $words ): array {
		preg_match_all( '/\p{L}{3,}/u', mb_strtolower( $words ), $m );
		return array_values( array_unique( array_diff( $m[0], array( 'and', 'the', 'with', 'for', 'near', 'from', 'over', 'into', 'their', 'person', 'people' ) ) ) );
	}

	/**
	 * The few searches that cover every photo: the word most of them share (the site's subject), alone and with each of
	 * the next most used words. Without a shared word (a shop's products), the start of each photo's own words.
	 *
	 * @param array<string,string> $queries File name => search words.
	 * @return array{0:string,1:string[]} Subject ('' when there is none) and searches.
	 */
	public static function searches( array $queries ): array {
		$sets  = array_map( array( self::class, 'words' ), array_map( 'strval', $queries ) );
		$count = array_count_values( array_merge( array(), ...array_values( $sets ) ) );
		arsort( $count );
		$subject = (string) array_key_first( $count );
		if ( '' !== $subject && $count[ $subject ] >= 2 && $count[ $subject ] * 3 >= count( $queries ) ) {
			$list = array( $subject );
			foreach ( array_slice( array_keys( $count ), 1 ) as $word ) {
				$list[] = $subject . ' ' . $word;
			}
		} else {
			$subject = '';
			$list    = array_map( static fn( array $w ): string => implode( ' ', array_slice( $w, 0, 2 ) ), array_values( $sets ) );
		}
		return array( $subject, array_slice( array_values( array_unique( array_filter( $list ) ) ), 0, self::SEARCHES ) );
	}

	/**
	 * Stage the pool photo that fits these words best, and take it out of the pool.
	 *
	 * @param string                                                                  $words    Search words.
	 * @param bool                                                                    $any      Every pool photo shows the site's subject, so one that shares no word still fits.
	 * @param array<string,array{url:string,credit:string,text:string,series:string}> $pool Photos found.
	 * @param string                                                                  $file     Library file name it replaces.
	 * @param string                                                                  $build_id Build id (staging folder).
	 * @return array{path:string,credit:string,url:string}|null
	 */
	private static function fetch( string $words, bool $any, array &$pool, string $file, string $build_id ): ?array {
		$want  = self::words( $words );
		$score = array_map( static fn( array $hit ): int => count( array_filter( $want, static fn( string $w ): bool => str_contains( $hit['text'], $w ) ) ), $pool );
		arsort( $score ); // Equal scores keep the search's own order.
		// The best match is often gone or slow at its own site: try the next ones too.
		foreach ( array_slice( $any ? $score : array_filter( $score ), 0, self::TRIES, true ) as $series => $n ) {
			$got = self::stage( $pool[ $series ], $file, $build_id );
			unset( $pool[ $series ] );
			if ( $got ) {
				return $got;
			}
		}
		return null;
	}

	/**
	 * Download one search result into the build's staging folder.
	 *
	 * @param array{url:string,credit:string} $hit      Result.
	 * @param string                          $file     Library file name it replaces.
	 * @param string                          $build_id Build id (staging folder).
	 * @return array{path:string,credit:string,url:string}|null
	 */
	private static function stage( array $hit, string $file, string $build_id ): ?array {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = download_url( $hit['url'], 10 );
		if ( is_wp_error( $tmp ) ) {
			return null;
		}
		$mime = (string) wp_get_image_mime( $tmp );
		$ext  = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		)[ $mime ] ?? '';
		$dir  = self::dir( $build_id );
		if ( '' === $ext || wp_filesize( $tmp ) > self::MAX_BYTES || ! wp_mkdir_p( $dir ) ) {
			wp_delete_file( $tmp );
			return null;
		}
		$path = $dir . '/' . pathinfo( $file, PATHINFO_FILENAME ) . '.' . $ext;
		if ( ! copy( $tmp, $path ) ) {
			wp_delete_file( $tmp );
			return null;
		}
		wp_delete_file( $tmp );
		return array(
			'path'   => $path,
			'credit' => $hit['credit'],
			'url'    => $hit['url'],
		);
	}

	/**
	 * Openverse search: openly licensed photos that allow commercial use and changes.
	 *
	 * @param string $words Search words.
	 * @return array<int,array{url:string,credit:string,text:string,series:string}>|null Null when it refuses more searches.
	 */
	private static function openverse( string $words ): ?array {
		$data = self::get(
			'https://api.openverse.org/v1/images/?' . http_build_query(
				array(
					'q'            => $words,
					'license_type' => 'commercial,modification',
					'mature'       => 'false',
					'category'     => 'photograph',
					'size'         => 'medium',
					'aspect_ratio' => 'wide',
					'page_size'    => 20,
				)
			)
		);
		if ( null === $data ) {
			return null;
		}
		$out = array();
		foreach ( (array) ( $data['results'] ?? array() ) as $r ) {
			if ( empty( $r['url'] ) ) {
				continue;
			}
			$lic   = strtolower( (string) ( $r['license'] ?? '' ) );
			$lic   = 'cc0' === $lic ? 'CC0' : ( 'pdm' === $lic ? 'Public Domain Mark' : 'CC ' . strtoupper( self::text( $lic ) ) );
			$out[] = array(
				'url'    => (string) $r['url'],
				'text'   => mb_strtolower( self::text( ( $r['title'] ?? '' ) . ' ' . implode( ' ', array_column( (array) ( $r['tags'] ?? array() ), 'name' ) ) ) ),
				'series' => self::series( $r['title'] ?? '', (string) $r['url'] ),
				/* translators: 1: photo title, 2: photographer, 3: licence, e.g. "CC BY 2.0", 4: page link. */
				'credit' => sprintf( __( '"%1$s" by %2$s, %3$s, via Openverse: %4$s', 'wbcom-demo-installer' ), self::text( $r['title'] ?? '' ), self::text( $r['creator'] ?? __( 'unknown', 'wbcom-demo-installer' ) ), trim( $lic . ' ' . self::text( $r['license_version'] ?? '' ) ), self::link( $r['foreign_landing_url'] ?? '' ) ),
			);
		}
		return $out;
	}

	/**
	 * Pixabay search.
	 *
	 * @param string $words Search words.
	 * @return array<int,array{url:string,credit:string,text:string,series:string}>|null Null when it refuses more searches.
	 */
	private static function pixabay( string $words ): ?array {
		$data = self::get(
			'https://pixabay.com/api/?' . http_build_query(
				array(
					'key'         => self::key(),
					'q'           => mb_substr( $words, 0, 100 ),
					'image_type'  => 'photo',
					'safesearch'  => 'true',
					'orientation' => 'horizontal',
					'per_page'    => 20,
				)
			)
		);
		if ( null === $data ) {
			return null;
		}
		$out = array();
		foreach ( (array) ( $data['hits'] ?? array() ) as $r ) {
			if ( is_array( $r ) && ! empty( $r['largeImageURL'] ) ) {
				$out[] = array(
					'url'    => (string) $r['largeImageURL'],
					'text'   => mb_strtolower( self::text( $r['tags'] ?? '' ) ),
					'series' => self::series( '', (string) $r['largeImageURL'] ),
					/* translators: 1: photographer, 2: page link. */
					'credit' => sprintf( __( 'Photo by %1$s on Pixabay: %2$s', 'wbcom-demo-installer' ), self::text( $r['user'] ?? '' ), self::link( $r['pageURL'] ?? '' ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * A key shared by the photos of one series ("Park concert (7)", "Park concert (8)").
	 *
	 * @param mixed  $title Title.
	 * @param string $url   Photo link, the key when there is no title.
	 */
	private static function series( $title, string $url ): string {
		$name = trim( (string) preg_replace( '/[^\p{L}]+/u', ' ', mb_strtolower( self::text( $title ) ) ) );
		return '' !== $name ? $name : $url;
	}

	/**
	 * A remote field as plain text (it becomes a caption, which an admin's save does not filter).
	 *
	 * @param mixed $v Value.
	 */
	private static function text( $v ): string {
		return mb_substr( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ), 0, 120 );
	}

	/**
	 * A remote page link, http or https only.
	 *
	 * @param mixed $v Value.
	 */
	private static function link( $v ): string {
		return esc_url_raw( is_scalar( $v ) ? (string) $v : '', array( 'http', 'https' ) );
	}

	/**
	 * GET a JSON answer.
	 *
	 * @param string $url URL.
	 * @return array<string,mixed>|null Null when the source refuses more requests (HTTP 429).
	 */
	private static function get( string $url ): ?array {
		$res = wp_safe_remote_get( $url, array( 'timeout' => 15 ) );
		if ( 429 === (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}
		return (array) json_decode( wp_remote_retrieve_body( $res ), true );
	}

	/**
	 * Staging folder of a build.
	 *
	 * @param string $build_id Build id.
	 */
	private static function dir( string $build_id ): string {
		return wp_upload_dir()['basedir'] . '/wbcom-demo-photos/' . sanitize_key( $build_id );
	}

	/**
	 * Delete every staged photo (the Media Library keeps its own copies). Runs when a build ends.
	 */
	public static function clean_up(): void {
		$root = wp_upload_dir()['basedir'] . '/wbcom-demo-photos';
		foreach ( (array) glob( $root . '/*/*' ) as $f ) {
			wp_delete_file( (string) $f );
		}
		foreach ( (array) glob( $root . '/*', GLOB_ONLYDIR ) as $d ) {
			rmdir( (string) $d ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own emptied folder.
		}
		if ( is_dir( $root ) ) {
			rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}
