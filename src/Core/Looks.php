<?php
/**
 * Looks (content/looks.php): the colour and type set a demo wears. Reign only; empty on any other theme.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, picks and applies looks.
 */
final class Looks {

	/**
	 * The data in content/looks.php, loaded once.
	 *
	 * @return array{colours:array<string,array{label:string,reign:string}>,type:array<string,array{label:string,body:string,heading:string}>,sets:array<string,string[]>}
	 */
	public static function data(): array {
		static $data = null;
		if ( null === $data ) {
			$data = require WBCOM_DEMO_DIR . 'content/looks.php';
		}
		return $data;
	}

	/**
	 * Every look this site can wear: "colour+type" => label, main colour, page background. Empty off Reign.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function all(): array {
		if ( ! function_exists( 'reign_color_scheme_set' ) ) {
			return array();
		}
		$data    = self::data();
		$schemes = (array) reign_color_scheme_set();
		$out     = array();
		foreach ( array_merge( ...array_values( $data['sets'] ) ) as $id ) {
			list( $c, $t ) = explode( '+', $id );
			$colours       = $schemes[ $data['colours'][ $c ]['reign'] ?? '' ] ?? null;
			if ( $colours && isset( $data['type'][ $t ] ) ) {
				/* translators: 1: colour set name, 2: type set name. */
				$out[ $id ] = array( sprintf( __( '%1$s, %2$s', 'wbcom-demo-installer' ), $data['colours'][ $c ]['label'], $data['type'][ $t ]['label'] ), (string) $colours['reign_colors_theme'], (string) $colours['reign_site_body_bg_color'] );
			}
		}
		return $out;
	}

	/**
	 * The looks offered for a starting point, the default first.
	 *
	 * @param string $start Gallery demo id or recipe id.
	 * @return string[]
	 */
	public static function offered( string $start ): array {
		$sets = self::data()['sets'];
		return array_values( array_intersect( $sets[ $start ] ?? $sets['community'], array_keys( self::all() ) ) );
	}

	/**
	 * The look to build: the one asked for if this site has it, else the starting point's default ('' off Reign).
	 *
	 * @param string $style Look asked for (wizard, AI idea or --style).
	 * @param string $start Gallery demo id or recipe id.
	 */
	public static function pick( string $style, string $start ): string {
		return isset( self::all()[ $style ] ) ? $style : ( self::offered( $start )[0] ?? '' );
	}

	/**
	 * Wear a look: the Reign palette and fonts, written as the Customizer's pickers write them (reign/apply-color-scheme,
	 * reign/set-typography), through the snapshot so Remove everything puts the owner's colours and fonts back.
	 *
	 * @param string $style Look id.
	 */
	public static function apply( string $style ): void {
		if ( ! isset( self::all()[ $style ] ) ) {
			return;
		}
		$data          = self::data();
		list( $c, $t ) = explode( '+', $style );
		$slug          = $data['colours'][ $c ]['reign'];
		Snapshot::write( 'theme_mod:reign_color_scheme', $slug );
		// A palette replaces a Site Skin, and a saved picker value follows the palette, as in the Customizer.
		if ( '' !== (string) get_theme_mod( 'site_style_variation', '' ) ) {
			Snapshot::write( 'theme_mod:site_style_variation', '' );
		}
		if ( false !== get_theme_mod( 'reign_color_preset', false ) ) {
			Snapshot::write( 'theme_mod:reign_color_preset', 'scheme-' . $slug );
		}
		if ( ! function_exists( 'reign_ability_font_roles' ) || ! class_exists( '\Reign\Customizer_Framework\Field' ) ) {
			return;
		}
		foreach ( reign_ability_font_roles() as $role => $settings ) {
			$family = $data['type'][ $t ][ $role ] ?? null;
			foreach ( null === $family ? array() : $settings as $setting ) {
				$value                = (array) get_theme_mod( $setting, array() );
				$value['font-family'] = $family; // Only the family, as the Typography picker: sizes and weights are kept.
				Snapshot::write( 'theme_mod:' . $setting, \Reign\Customizer_Framework\Field::sanitize_typography( $value ) );
			}
		}
	}
}
