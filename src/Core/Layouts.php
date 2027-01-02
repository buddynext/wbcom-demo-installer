<?php
/**
 * Home page layouts (content/layouts.php): which one a site gets, always the same for the same site.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Lists and picks layouts. An id is "starting point/layout".
 */
final class Layouts {

	/**
	 * Every layout by id.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		static $all = null;
		if ( null === $all ) {
			$all = array();
			foreach ( require WBCOM_DEMO_DIR . 'content/layouts.php' as $kind => $set ) {
				foreach ( $set as $id => $layout ) {
					$all[ $kind . '/' . $id ] = $layout + array(
						'steps'   => false,
						'numbers' => false,
					);
				}
			}
		}
		return $all;
	}

	/**
	 * The ids for a starting point.
	 *
	 * @param string $kind Recipe id.
	 * @return string[]
	 */
	public static function of( string $kind ): array {
		return array_values( array_filter( array_keys( self::all() ), static fn( string $id ): bool => str_starts_with( $id, $kind . '/' ) ) );
	}

	/**
	 * The layout to use: the one asked for when it belongs to the starting point, else one the site's name decides.
	 *
	 * @param string $asked Id, or '' for none.
	 * @param string $kind  Recipe id.
	 * @param string $name  Site name.
	 */
	public static function pick( string $asked, string $kind, string $name ): string {
		$ids = self::of( $kind );
		if ( ! $ids || in_array( $asked, $ids, true ) ) {
			return $ids ? $asked : '';
		}
		return $ids[ crc32( $name ) % count( $ids ) ];
	}

	/**
	 * The colour and type set that goes with a layout on this theme, '' when the theme has none of them.
	 *
	 * @param string $id Layout id.
	 */
	public static function look( string $id ): string {
		return (string) current( array_intersect( self::all()[ $id ]['looks'] ?? array(), array_keys( Looks::all() ) ) );
	}
}
