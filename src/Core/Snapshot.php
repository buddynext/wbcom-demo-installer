<?php
/**
 * Before-values of every site option the build changes, so Finish can restore them.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Option snapshot with change detection.
 */
final class Snapshot {

	private const OPTION = 'wbcom_demo_snapshot';

	/**
	 * Remember an option's current value and the value we are about to write, then write it.
	 *
	 * @param string $name    Option name, "theme_mod:<name>" or "post_meta:<post id>:<key>", "post_title:<post id>", "bn_field_options:<field id>".
	 * @param mixed  $value   New value.
	 * @param bool   $setting A product setting (a provider's settings()), restored only after the sample content
	 *                        is gone: content can need it on to be deleted (BuddyPress groups need Groups active).
	 */
	public static function write( string $name, $value, bool $setting = false ): void {
		$snap = self::load();
		$mod  = str_starts_with( $name, 'theme_mod:' );
		if ( $mod && isset( $snap[ $name ]['theme'] ) && get_stylesheet() !== $snap[ $name ]['theme'] ) {
			self::put( $name, $value ); // The owner changed theme since: the record belongs to the one the demo was built on.
			return;
		}
		if ( ! array_key_exists( $name, $snap ) ) {
			$snap[ $name ] = array( 'before' => self::read( $name ) ) + ( $mod ? array( 'theme' => get_stylesheet() ) : array() );
		}
		if ( $setting ) {
			$snap[ $name ]['setting'] = true;
		}
		self::put( $name, $value );
		// Remember the value as WordPress stored it: core sanitises some options on save (blogname escapes &, ' and "),
		// and comparing the raw value with the stored one would read the demo's own write as an owner change.
		$stored                   = self::read( $name );
		$snap[ $name ]['written'] = null === $stored ? $value : $stored;
		update_option( self::OPTION, $snap, false );
	}

	/**
	 * Change one entry of an array the demo wrote, later. Still the demo's own for restore(), unless the owner changed that
	 * entry; what they did to the others stays theirs.
	 *
	 * @param string     $name  Option name, as passed to write().
	 * @param int|string $key   Entry.
	 * @param mixed      $value New value.
	 */
	public static function amend( string $name, $key, $value ): void {
		$snap = self::load();
		$all  = (array) get_option( $name, array() );
		if ( isset( $snap[ $name ]['written'][ $key ] ) && self::normalise( $snap[ $name ]['written'][ $key ] ) === self::normalise( $all[ $key ] ?? null ) ) {
			$snap[ $name ]['written'][ $key ] = $value;
			update_option( self::OPTION, $snap, false );
		}
		$all[ $key ] = $value;
		update_option( $name, $all );
	}

	/**
	 * The value a setting had before the demo first wrote it, or null when the demo has not written it.
	 *
	 * @param string $name Setting name, as passed to write().
	 * @return mixed
	 */
	public static function before( string $name ) {
		$snap = self::load();
		return isset( $snap[ $name ] ) && is_array( $snap[ $name ] ) ? ( $snap[ $name ]['before'] ?? null ) : null;
	}

	/**
	 * Leave these values as they are: something the owner keeps needs them.
	 *
	 * @param string[] $names Names.
	 */
	public static function keep( array $names ): void {
		if ( $names ) {
			update_option( self::OPTION, array_diff_key( self::load(), array_flip( $names ) ), false );
		}
	}

	/**
	 * Restore every value the owner has not changed since; report the ones they did.
	 *
	 * @param bool|null $settings Null restores everything; false only the look (logo, menu, home page, name);
	 *                            true only product settings. Restored entries leave the snapshot.
	 * @param string[]  $only     Only these names; empty for every one.
	 * @return string[] Names kept because the owner changed them.
	 */
	public static function restore( ?bool $settings = null, array $only = array() ): array {
		$kept = array();
		$snap = self::load();
		// The owner's own home page needs "a static page" on, the same value the demo wrote: it stays with the page.
		$front = isset( $snap['page_on_front']['written'] ) ? (string) get_option( 'page_on_front' ) : '';
		$owns  = (int) $front > 0 && (string) $snap['page_on_front']['written'] !== $front && 'page' === get_option( 'show_on_front' );
		foreach ( $snap as $name => $entry ) {
			if ( null !== $settings && is_array( $entry ) && ! empty( $entry['setting'] ) !== $settings ) {
				continue;
			}
			if ( $only && ! in_array( $name, $only, true ) ) {
				continue;
			}
			unset( $snap[ $name ] );
			if ( ! is_array( $entry ) || ! array_key_exists( 'written', $entry ) ) {
				continue;
			}
			// A page setting whose page is gone (a demo page removed earlier): nothing to restore, and not the owner's change.
			if ( preg_match( '/^post_(meta|status|title):/', (string) $name ) && ! get_post( (int) explode( ':', (string) $name )[1] ) ) {
				continue;
			}
			// The same for a profile field the owner deleted, or BuddyNext switched off.
			if ( preg_match( '/^bn_field_options:(\d+)$/', (string) $name, $m ) && ! self::field( (int) $m[1] ) ) {
				continue;
			}
			if ( $owns && 'show_on_front' === $name ) {
				continue;
			}
			$theme = (string) ( $entry['theme'] ?? '' ); // A theme's settings go back to that theme, whichever is active now.
			if ( '' !== $theme && ! wp_get_theme( $theme )->exists() ) {
				continue; // Deleted since, and its settings with it.
			}
			$current = self::read( (string) $name, $theme );
			$before  = $entry['before'] ?? null;
			if ( self::normalise( $current ) === self::normalise( $entry['written'] ) ) {
				self::put( (string) $name, $before, $theme );
			} elseif ( self::normalise( $current ) === self::normalise( $before ) ) {
				continue; // Already as it was before the demo (BuddyX clears its own demo offer): nothing to put back or report.
			} elseif ( is_array( $entry['written'] ) && is_array( $current ) && ( null === $before || is_array( $before ) ) ) {
				// A settings array that other code also writes (a product adding its own keys, a theme registering menu
				// locations): put back only the keys the demo wrote, and keep any key someone else changed.
				$changed = false;
				$merged  = self::merge_back( (array) $before, $entry['written'], $current, $changed );
				self::put( (string) $name, null === $before && ! $merged ? null : $merged, $theme );
				if ( $changed ) {
					$kept[] = $name;
				}
			} else {
				$kept[] = $name;
			}
		}
		if ( $snap ) {
			update_option( self::OPTION, $snap, false );
		} else {
			delete_option( self::OPTION );
		}
		return $kept;
	}

	/**
	 * Three-way restore of one array: start from what is there now, return each key the demo wrote to its value
	 * before the demo (or remove it when the demo added it), unless it changed since; bring back keys the demo removed.
	 *
	 * @param array<mixed> $before  Value before the demo.
	 * @param array<mixed> $written Value the demo wrote.
	 * @param array<mixed> $current Value now.
	 * @param bool         $changed Set when a key the demo wrote was changed since (that key is kept as it is).
	 * @return array<mixed>
	 */
	private static function merge_back( array $before, array $written, array $current, bool &$changed ): array {
		$out = $current;
		foreach ( $written as $key => $value ) {
			if ( array_key_exists( $key, $before ) && self::normalise( $before[ $key ] ) === self::normalise( $value ) ) {
				continue; // Carried over unchanged: not the demo's to restore or report (a theme may set it since).
			}
			if ( ! array_key_exists( $key, $current ) ) {
				continue; // Removed since: leave it removed.
			}
			if ( self::normalise( $current[ $key ] ) !== self::normalise( $value ) ) {
				$changed = true;
				continue;
			}
			if ( array_key_exists( $key, $before ) ) {
				$out[ $key ] = $before[ $key ];
			} else {
				unset( $out[ $key ] );
			}
		}
		foreach ( $before as $key => $value ) {
			if ( ! array_key_exists( $key, $written ) && ! array_key_exists( $key, $current ) ) {
				$out[ $key ] = $value; // The demo removed it.
			}
		}
		return $out;
	}

	/**
	 * The stored snapshot, or an empty one when the option was damaged (a string, an object).
	 *
	 * @return array<string,mixed>
	 */
	private static function load(): array {
		$snap = get_option( self::OPTION, array() );
		return is_array( $snap ) ? $snap : array();
	}

	/**
	 * A value as the options table gives it back: true is "1", false is "", numbers are strings.
	 * Strict comparison of these keeps an owner's change ("yes" is not the demo's true).
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function normalise( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( self::class, 'normalise' ), $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}
		return is_object( $value ) ? self::normalise( get_object_vars( $value ) ) : $value;
	}

	/**
	 * Forget the snapshot (owner keeps the demo look).
	 */
	public static function forget(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Read an option or theme mod.
	 *
	 * @param string $name  Name.
	 * @param string $theme Theme folder a theme mod belongs to; '' for the active theme.
	 * @return mixed
	 */
	private static function read( string $name, string $theme = '' ) {
		if ( str_starts_with( $name, 'theme_mod:' ) ) {
			if ( '' !== $theme && get_stylesheet() !== $theme ) {
				return ( (array) get_option( 'theme_mods_' . $theme, array() ) )[ substr( $name, 10 ) ] ?? null;
			}
			return get_theme_mod( substr( $name, 10 ), null );
		}
		if ( str_starts_with( $name, 'post_meta:' ) ) {
			list( , $id, $key ) = explode( ':', $name, 3 );
			return metadata_exists( 'post', (int) $id, $key ) ? get_post_meta( (int) $id, $key, true ) : null;
		}
		if ( str_starts_with( $name, 'post_status:' ) ) {
			$status = get_post_status( (int) substr( $name, 12 ) );
			return false === $status ? null : $status;
		}
		if ( str_starts_with( $name, 'post_title:' ) ) {
			return get_post( (int) substr( $name, 11 ) )->post_title ?? null;
		}
		if ( str_starts_with( $name, 'bn_field_options:' ) ) {
			return self::field( (int) substr( $name, 17 ) )['options'] ?? null;
		}
		return get_option( $name, null );
	}

	/**
	 * A BuddyNext profile field's stored row, or null when it or BuddyNext is not there.
	 *
	 * @param int $id Field id.
	 * @return array<string,mixed>|null
	 */
	private static function field( int $id ): ?array {
		return class_exists( '\BuddyNext\Profile\ProfileService' ) ? ( new \BuddyNext\Profile\ProfileService() )->get_field( $id ) : null;
	}

	/**
	 * Write an option or theme mod (null deletes).
	 *
	 * @param string $name  Name.
	 * @param mixed  $value Value.
	 * @param string $theme See read().
	 */
	private static function put( string $name, $value, string $theme = '' ): void {
		if ( str_starts_with( $name, 'post_meta:' ) ) {
			list( , $id, $key ) = explode( ':', $name, 3 );
			null === $value ? delete_post_meta( (int) $id, $key ) : update_post_meta( (int) $id, $key, $value );
			return;
		}
		if ( preg_match( '/^post_(status|title):(\d+)$/', $name, $m ) ) {
			$id = (int) $m[2];
			if ( null === $value || ! get_post( $id ) ) {
				return;
			}
			if ( 'status' === $m[1] ) {
				// Not wp_update_post(): putting the owner's post back is not publishing it, and would announce it (feed post, points, emails).
				global $wpdb;
				$wpdb->update( $wpdb->posts, array( 'post_status' => (string) $value ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above; the cache is cleared next.
				clean_post_cache( $id );
				foreach ( get_object_taxonomies( (string) get_post_type( $id ) ) as $tax ) {
					wp_update_term_count( wp_get_object_terms( $id, $tax, array( 'fields' => 'tt_ids' ) ), $tax );
				}
				return;
			}
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => wp_slash( (string) $value ),
				)
			);
			return;
		}
		if ( str_starts_with( $name, 'bn_field_options:' ) ) {
			if ( class_exists( '\BuddyNext\Profile\ProfileService' ) ) {
				( new \BuddyNext\Profile\ProfileService() )->update_field( (int) substr( $name, 17 ), array( 'options' => $value ) );
			}
			return;
		}
		if ( str_starts_with( $name, 'theme_mod:' ) && '' !== $theme && get_stylesheet() !== $theme ) {
			$mods = (array) get_option( 'theme_mods_' . $theme, array() ); // WordPress sets and removes mods of the active theme only.
			unset( $mods[ substr( $name, 10 ) ] );
			update_option( 'theme_mods_' . $theme, $mods + ( null === $value ? array() : array( substr( $name, 10 ) => $value ) ) );
			return;
		}
		if ( str_starts_with( $name, 'theme_mod:' ) ) {
			null === $value ? remove_theme_mod( substr( $name, 10 ) ) : set_theme_mod( substr( $name, 10 ), $value );
			if ( class_exists( '\Reign_Theme_Structure' ) && method_exists( '\Reign_Theme_Structure', 'clear_inline_css_cache' ) ) {
				\Reign_Theme_Structure::instance()->clear_inline_css_cache(); // Reign keeps its colours for a day and only the Customizer clears them.
			}
			return;
		}
		null === $value ? delete_option( $name ) : update_option( $name, $value );
	}
}
