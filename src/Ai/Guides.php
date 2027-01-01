<?php
/**
 * Writing guides: what good sample content is for the whole site and for each product. Pack sends them with the texts
 * it has rewritten, and AI clients read them through the get-writing-guide ability.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

use WbcomDemo\Core\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Guides, from content/guides.php.
 */
final class Guides {

	/**
	 * One guide; empty when a product has none.
	 *
	 * @param string $id Provider id, or 'site' for the one about the whole site.
	 */
	public static function get( string $id ): string {
		static $all = null;
		$all        = $all ?? (array) require WBCOM_DEMO_DIR . 'content/guides.php';
		/**
		 * The AI's writing guide for a product, in English. Return an empty string to send none.
		 *
		 * @param string $guide Guide.
		 * @param string $id    Provider id, or 'site'.
		 */
		return trim( (string) apply_filters( 'wbcom_demo_ai_guide', (string) ( $all[ $id ] ?? '' ), $id ) );
	}

	/**
	 * The guides an AI client needs on this site: the site's, and one per active product that has one.
	 *
	 * @return array{site:string,products:array<int,array{id:string,name:string,guide:string}>}
	 */
	public static function here(): array {
		$products = array();
		foreach ( Registry::all() as $id => $p ) {
			$guide = $p->available() ? self::get( $id ) : '';
			if ( '' !== $guide ) {
				$products[] = array(
					'id'    => (string) $id,
					'name'  => $p->label(),
					'guide' => $guide,
				);
			}
		}
		return array(
			'site'     => self::get( 'site' ),
			'products' => $products,
		);
	}
}
