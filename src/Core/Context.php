<?php
/**
 * What a provider gets while building: people, dates, the ledger and the media pack.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Build context handed to every provider step.
 */
final class Context {

	/**
	 * Constructor.
	 *
	 * @param State $state Installer state.
	 */
	public function __construct( public readonly State $state ) {}

	/**
	 * Current build id.
	 */
	public function build_id(): string {
		return (string) $this->state->get( 'build_id' );
	}

	/**
	 * Sample people's user ids, optionally only those with a role tag.
	 *
	 * @param string $role Role tag from content/people.php, e.g. "instructor". '' for everyone.
	 * @return int[]
	 */
	public function people( string $role = '' ): array {
		$out = array();
		foreach ( (array) $this->state->get( 'people' ) as $person ) {
			if ( '' === $role || in_array( $role, $person['roles'], true ) ) {
				$out[] = (int) $person['id'];
			}
		}
		return $out;
	}

	/**
	 * One person by roster index (wraps around).
	 *
	 * @param int    $i    Index.
	 * @param string $role Optional role tag.
	 */
	public function person( int $i, string $role = '' ): int {
		// Resolve by roster slot, not by position among the people made: when a demo login was already taken and
		// its slot skipped, everyone else keeps their own content and only the skipped slot's items move on.
		$slots = '' === $role || 'member' === $role ? array_keys( \WbcomDemo\Providers\People::roster() ) : \WbcomDemo\Providers\People::indexes( $role );
		$made  = array();
		foreach ( (array) $this->state->get( 'people' ) as $person ) {
			$made[ (int) $person['index'] ] = (int) $person['id'];
		}
		$n = count( $slots );
		for ( $k = 0; $k < $n; $k++ ) {
			$slot = $slots[ ( abs( $i ) + $k ) % $n ];
			if ( isset( $made[ $slot ] ) ) {
				return $made[ $slot ];
			}
		}
		return 0;
	}

	/**
	 * Roster entry for a user id (name, headline, roles...).
	 *
	 * @param int $user_id User id.
	 * @return array<string,mixed>
	 */
	public function profile( int $user_id ): array {
		foreach ( (array) $this->state->get( 'people' ) as $person ) {
			if ( (int) $person['id'] === $user_id ) {
				return $person;
			}
		}
		return array();
	}

	/**
	 * A date on the build timeline, spread over the last $days days, oldest first for low $i.
	 *
	 * @param int $i    Position.
	 * @param int $n    Number of positions.
	 * @param int $days Window.
	 * @return string MySQL datetime, UTC.
	 */
	public function date( int $i, int $n, int $days = 60 ): string {
		$n      = max( 1, $n );
		$window = $days * DAY_IN_SECONDS;
		$step   = $window / $n;
		$jitter = ( ( $i * 7919 ) % 97 ) / 97 * $step * 0.8;
		$ts     = time() - $window + (int) ( $i * $step + $jitter );
		return gmdate( 'Y-m-d H:i:s', min( $ts, time() - HOUR_IN_SECONDS ) );
	}

	/**
	 * Position $i of $n in a fixed shuffle that visits every position once, so items written in
	 * content order (grouped by space or type) still spread over the whole timeline.
	 *
	 * @param int $i Index.
	 * @param int $n Count.
	 */
	public function spread( int $i, int $n ): int {
		$n = max( 1, $n );
		$k = 6;
		do {
			++$k;
			for ( $a = $k, $b = $n; $b; ) {
				list( $a, $b ) = array( $b, $a % $b );
			}
		} while ( 1 !== $a );
		return ( $i * $k ) % $n;
	}

	/**
	 * A date some minutes to days after another, never in the future.
	 *
	 * @param string $after MySQL datetime, UTC.
	 * @param int    $seq   Sequence for spread.
	 */
	public function after( string $after, int $seq ): string {
		$base = strtotime( $after . ' UTC' );
		$ts   = $base + ( ( $seq * 2213 ) % 172800 ) + 600;
		return gmdate( 'Y-m-d H:i:s', min( $ts, time() - 300 ) );
	}

	/**
	 * Record a created object in the ledger.
	 *
	 * @param string              $provider Provider id.
	 * @param string              $type     Object type.
	 * @param int                 $id       Object id.
	 * @param string              $kind     'sample' or 'setup'.
	 * @param array<string,mixed> $meta     Removal data.
	 * @param int                 $parent_id   Parent ledger id.
	 * @return int Ledger id.
	 */
	public function record( string $provider, string $type, int $id, string $kind = 'sample', array $meta = array(), int $parent_id = 0 ): int {
		return Ledger::add( $this->build_id(), $provider, $type, $id, $kind, $parent_id, $meta );
	}

	/**
	 * Absolute path of a media pack file.
	 *
	 * @param string $rel Path under media/.
	 */
	public function media( string $rel ): string {
		if ( str_starts_with( $rel, WP_PLUGIN_DIR . '/' ) && 0 === validate_file( $rel ) ) {
			return $rel; // A picture of a product's own demo (Provider::ai_pictures()).
		}
		if ( str_starts_with( $rel, get_temp_dir() . 'placeholder-logo' ) && 0 === validate_file( $rel ) ) {
			return $rel; // Drawn during the build (Theme::mark()).
		}
		$rel = ltrim( $rel, '/' );
		$hit = $this->photo( $rel );
		return $hit ? $hit['path'] : WBCOM_DEMO_DIR . 'media/' . $rel;
	}

	/**
	 * The open-source photo staged for a library photo, when the owner chose one (Ai\Photos).
	 *
	 * @param string $rel Path under media/.
	 * @return array{path:string,credit:string,words:string}|null
	 */
	private function photo( string $rel ): ?array {
		if ( ! in_array( strtok( $rel, '/' ), \WbcomDemo\Ai\Photos::FOLDERS, true ) ) {
			return null;
		}
		$hit = ( (array) $this->state->get( 'photo_map' ) )[ basename( $rel ) ] ?? null;
		return is_array( $hit ) && is_readable( (string) ( $hit['path'] ?? '' ) ) ? $hit : null;
	}

	/**
	 * Copy a media pack file to a temp file (uploaders may move or delete their input). The copy keeps the file's
	 * own extension: wp_tempnam() names it .tmp, and an uploader that asks WordPress's image editor about the file
	 * (WPMediaVerse 2.8 does) refuses a .tmp file as unreadable.
	 *
	 * @param string $rel Path under media/.
	 * @return string Temp path, '' on failure.
	 */
	public function temp_copy( string $rel ): string {
		$src = $this->media( $rel );
		if ( ! is_readable( $src ) ) {
			return '';
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( basename( $src ) );
		$ext = pathinfo( $src, PATHINFO_EXTENSION );
		if ( $tmp && $ext && rename( $tmp, $tmp . '.' . $ext ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- our own empty temp file.
			$tmp .= '.' . $ext;
		}
		return ( $tmp && copy( $src, $tmp ) ) ? $tmp : '';
	}

	/**
	 * Add a media pack image to the Media Library as an attachment and record it.
	 *
	 * @param string $rel      Path under media/.
	 * @param int    $author   Owner user id.
	 * @param string $provider Provider that owns the attachment in the ledger.
	 * @param string $kind     'sample' or 'setup'.
	 * @param string $type     Ledger object type: a setup image used by a kept page or term gets its own type, so the plan and Finish list it apart.
	 * @return int Attachment id, 0 on failure.
	 */
	public function attachment( string $rel, int $author, string $provider, string $kind = 'sample', string $type = 'attachment' ): int {
		$tmp = $this->temp_copy( $rel );
		if ( ! $tmp ) {
			$this->warn_photo( $provider, $rel );
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$photo = $this->photo( $rel );
		$id    = media_handle_sideload(
			array(
				'name'     => basename( $photo ? $photo['path'] : $rel ), // A staged photo keeps its own file type.
				'tmp_name' => $tmp,
			),
			0,
			null,
			array_filter(
				array(
					'post_author'  => $author,
					'post_title'   => $photo ? sanitize_text_field( ucfirst( $photo['words'] ) ) : '', // Not the title embedded in the photo.
					'post_excerpt' => $photo ? sanitize_text_field( $photo['credit'] ) : '', // The photographer's credit, as the licence asks.
				)
			)
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			$this->warn_photo( $provider, $rel, $id );
			return 0;
		}
		update_post_meta( $id, '_wbcom_demo', $this->build_id() );
		// Every image needs alt text for screen readers: the curated file names describe the photos.
		update_post_meta( $id, '_wp_attachment_image_alt', $photo ? ucfirst( $photo['words'] ) : self::alt_text( $rel ) );
		$this->record( $provider, $type, (int) $id, $kind );
		return (int) $id;
	}

	/**
	 * Say in the build report that a picture could not be added.
	 *
	 * @param string $provider Provider id.
	 * @param string $rel      Path under media/.
	 * @param mixed  $error    WP_Error, or nothing when the file could not be copied.
	 */
	public function warn_photo( string $provider, string $rel, $error = null ): void {
		/* translators: %s: picture name, e.g. "Sunlit forest trail". */
		$this->warn( $provider, sprintf( __( 'picture "%s"', 'wbcom-demo-installer' ), self::alt_text( $rel ) ), is_wp_error( $error ) ? $error : __( 'the file could not be copied', 'wbcom-demo-installer' ) );
	}

	/**
	 * Alt text for a media file: its file name in words ("photos/sunlit-forest-trail.jpg" becomes "Sunlit forest trail").
	 *
	 * @param string $rel Path under media/.
	 */
	public static function alt_text( string $rel ): string {
		return ucfirst( str_replace( array( '-', '_', '.' ), ' ', (string) preg_replace( '/\.[a-z0-9]+$/i', '', basename( $rel ) ) ) );
	}

	/**
	 * Run a product call and record any terms it created in the given taxonomies as setup.
	 * For products that create terms as a side effect (locations from an address, and so on).
	 *
	 * @param string   $provider   Provider id.
	 * @param string[] $taxonomies Taxonomies to watch.
	 * @param callable $callback         The product call.
	 * @return mixed What the call returned.
	 */
	public function watch_terms( string $provider, array $taxonomies, callable $callback ) {
		$before = array();
		foreach ( $taxonomies as $tax ) {
			$before[ $tax ] = taxonomy_exists( $tax ) ? get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			) : array();
		}
		$result = $callback();
		foreach ( $taxonomies as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			$after = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			foreach ( array_diff( (array) $after, (array) $before[ $tax ] ) as $term_id ) {
				$this->record( $provider, 'term', (int) $term_id, 'setup', array( 'taxonomy' => $tax ) );
			}
		}
		return $result;
	}

	/**
	 * Provider reference store.
	 *
	 * @param string $provider Provider id.
	 * @param string $key      Key.
	 * @param mixed  $value    Value.
	 */
	public function set( string $provider, string $key, $value ): void {
		$this->state->ref_set( $provider, $key, $value );
	}

	/**
	 * Read a provider reference.
	 *
	 * @param string $provider Provider id.
	 * @param string $key      Key.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	public function get( string $provider, string $key, $fallback = null ) {
		return $this->state->ref( $provider, $key, $fallback );
	}

	/**
	 * Note something a provider could not create (shown in the wizard and CLI, never fatal).
	 *
	 * @param string           $provider Provider id.
	 * @param string           $what     What was being created.
	 * @param \WP_Error|string $error    Error.
	 */
	public function warn( string $provider, string $what, $error ): void {
		$list   = (array) $this->state->get( 'warnings' );
		$detail = is_string( $error ) ? $error : '';
		if ( is_wp_error( $error ) ) {
			$data   = $error->get_error_data();
			$detail = $error->get_error_message() . ( is_array( $data ) && ! empty( $data['errors'] ) ? ' ' . wp_json_encode( $data['errors'] ) : '' );
		}
		$list[] = sprintf( '%s: %s (%s)', $provider, $what, $detail );
		$this->state->set( 'warnings', array_slice( $list, -100 ) );
	}

	/**
	 * The web address of an item: from its name when the AI gave it a new one, else the sample's own.
	 *
	 * @param string               $name    Name.
	 * @param string               $slug    The sample's slug.
	 * @param array<string,string> $renamed Texts the AI wrote, original => new.
	 */
	public static function named_slug( string $name, string $slug, array $renamed ): string {
		return in_array( $name, $renamed, true ) && '' !== sanitize_title( $name ) ? sanitize_title( $name ) : $slug;
	}

	/**
	 * A web address from a name that nothing on the site uses yet.
	 *
	 * @param string   $name Name.
	 * @param callable $find Finds the item that has a slug; empty when it is free.
	 */
	public static function free_slug( string $name, callable $find ): string {
		$base = sanitize_title( $name );
		$slug = $base;
		$n    = 2;
		while ( $find( $slug ) ) {
			$slug = $base . '-' . ( $n++ );
		}
		return $slug;
	}

	/**
	 * Note something the build reused instead of making again (a page or menu kept from an earlier demo).
	 * Shown beside the warnings, but it is not a problem.
	 *
	 * @param string $title What was reused, as the owner sees it.
	 */
	public function reused( string $title ): void {
		$list   = (array) $this->state->get( 'reused' );
		$list[] = $title;
		$this->state->set( 'reused', array_values( array_unique( $list ) ) );
	}

	/**
	 * Whether a provider is part of this build.
	 *
	 * @param string $id Provider id.
	 */
	public function includes( string $id ): bool {
		return in_array( $id, (array) $this->state->get( 'include' ), true );
	}

	/**
	 * Whether a product shows only what fits any subject: its sample texts are about design and code, and this site is
	 * about something else. So is an AI site for which the AI wrote nothing.
	 *
	 * @param string $id Provider id.
	 */
	public function any_subject( string $id ): bool {
		return $this->state->get( 'brief' )
			? ! in_array( $id, (array) $this->state->get( 'ai_wrote' ), true )
			: in_array( $this->state->get( 'recipe' ), array( 'learning', 'events', 'jobs', 'directory', 'services' ), true );
	}

	/**
	 * The line for this kind of site, when a product shows only what fits any subject; '' otherwise.
	 *
	 * @param string               $id    Provider id.
	 * @param array<string,string> $lines Lines by starting point, 'community' for the rest.
	 */
	public function any_subject_line( string $id, array $lines ): string {
		return $this->any_subject( $id ) ? (string) ( $lines[ (string) $this->state->get( 'recipe' ) ] ?? $lines['community'] ?? '' ) : '';
	}
}
