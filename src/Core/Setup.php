<?php
/**
 * Set up products: each product's own setup steps (its get-setup-state ability), plus the tips the owner's
 * AI plan gave for this kind of site, kept until Remove everything.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Setup state across products.
 */
final class Setup {

	public const TIPS = 'wbcom_demo_tips';

	/**
	 * Keep the confirmed plan's tips for the Set up screen (an AI build only; other builds leave them).
	 *
	 * @param array<string,array<int,array<string,string>>> $setup Brief setup: product id => tips.
	 */
	public static function keep_tips( array $setup ): void {
		$tips = array();
		foreach ( $setup as $pid => $list ) {
			foreach ( (array) $list as $tip ) {
				$tips[ (string) $pid ][] = array(
					'label' => (string) ( $tip['label'] ?? '' ),
					'tip'   => (string) ( $tip['tip'] ?? '' ),
					'done'  => false,
				);
			}
		}
		if ( $tips ) {
			update_option( self::TIPS, $tips, false );
		}
	}

	/**
	 * Tick or untick one kept tip.
	 *
	 * @param string $pid   Product id.
	 * @param int    $index Tip position.
	 * @param bool   $done  Done.
	 */
	public static function tick( string $pid, int $index, bool $done ): bool {
		$tips = (array) get_option( self::TIPS, array() );
		if ( ! isset( $tips[ $pid ][ $index ] ) ) {
			return false;
		}
		$tips[ $pid ][ $index ]['done'] = $done;
		update_option( self::TIPS, $tips, false );
		return true;
	}

	/**
	 * Every product that reports its setup, with its kept tips; a product with tips but no setup state is listed too.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function products(): array {
		$tips  = (array) get_option( self::TIPS, array() );
		$owner = array(); // Ability namespace => product id the tips are kept under.
		foreach ( array_keys( $tips ) as $pid ) {
			$p = Registry::get( (string) $pid );
			if ( $p ) {
				$owner[ AbilityDemo::ns( $p ) ? AbilityDemo::ns( $p ) : (string) $pid ] = (string) $pid;
			}
		}
		$out = array();
		foreach ( function_exists( 'wp_get_abilities' ) ? wp_get_abilities() : array() as $ability ) {
			$name = $ability->get_name();
			if ( ! str_ends_with( $name, '/get-setup-state' ) ) {
				continue;
			}
			$res = $ability->execute( array() );
			if ( is_wp_error( $res ) || ! is_array( $res ) ) {
				continue;
			}
			$ns    = substr( $name, 0, -strlen( '/get-setup-state' ) );
			$pid   = $owner[ $ns ] ?? '';
			$out[] = array(
				'id'       => $ns,
				'name'     => self::name( $ns ),
				'complete' => ! empty( $res['complete'] ),
				'steps'    => array_values( array_map( array( self::class, 'step' ), array_filter( (array) ( $res['steps'] ?? array() ), 'is_array' ) ) ),
				'tips'     => self::tips_of( $tips, $pid ),
			);
			unset( $owner[ $ns ] );
		}
		foreach ( $owner as $ns => $pid ) {
			$out[] = array(
				'id'       => $ns,
				'name'     => Registry::get( $pid )->label(),
				'complete' => null,
				'steps'    => array(),
				'tips'     => self::tips_of( $tips, $pid ),
			);
		}
		return $out;
	}

	/**
	 * The product's own name, from its describe ability (products name the key name or plugin).
	 *
	 * @param string $ns Ability namespace.
	 */
	private static function name( string $ns ): string {
		$about = wp_has_ability( $ns . '/describe' ) ? wp_get_ability( $ns . '/describe' ) : null;
		$about = $about ? $about->execute( array() ) : null;
		$name  = is_array( $about ) ? ( $about['name'] ?? $about['plugin'] ?? '' ) : '';
		return is_string( $name ) && '' !== $name ? sanitize_text_field( $name ) : ucwords( str_replace( '-', ' ', $ns ) );
	}

	/**
	 * One product's kept tips, with what the screen needs to tick them.
	 *
	 * @param array<string,mixed> $tips All kept tips.
	 * @param string              $pid  Product id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function tips_of( array $tips, string $pid ): array {
		$out = array();
		foreach ( (array) ( $tips[ $pid ] ?? array() ) as $i => $tip ) {
			$out[] = array(
				'product' => $pid,
				'index'   => (int) $i,
				'label'   => (string) ( $tip['label'] ?? '' ),
				'tip'     => (string) ( $tip['tip'] ?? '' ),
				'done'    => ! empty( $tip['done'] ),
			);
		}
		return $out;
	}

	/**
	 * One step in one shape: products differ in field names (optional or required) and in "where" (a link or words).
	 *
	 * @param array<string,mixed> $s Step as the product gave it.
	 * @return array<string,mixed>
	 */
	private static function step( array $s ): array {
		$where = is_string( $s['where'] ?? null ) ? $s['where'] : '';
		$url   = str_starts_with( $where, admin_url() ) || str_starts_with( $where, home_url( '/' ) ) ? esc_url_raw( $where ) : ''; // Only links into this site.
		return array(
			'label'    => sanitize_text_field( (string) ( $s['label'] ?? '' ) ),
			'done'     => ! empty( $s['done'] ),
			'missing'  => sanitize_text_field( is_scalar( $s['missing'] ?? null ) ? (string) $s['missing'] : '' ),
			'url'      => $url,
			'where'    => $url || preg_match( '#^https?://#', $where ) ? '' : sanitize_text_field( $where ),
			'optional' => ! empty( $s['optional'] ) || ( array_key_exists( 'required', $s ) && ! $s['required'] ),
		);
	}
}
