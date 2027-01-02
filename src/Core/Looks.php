<?php
/**
 * Looks (content/looks.php): the colour and type set a demo wears. On Reign, BuddyX and BuddyX Pro; empty on any other.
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
	 * @return array{colours:array<string,array{label:string,reign:string,bx?:string,bxp?:string,dark?:string}>,type:array<string,array{label:string,body:string,heading:string}>,sets:array<string,string[]>}
	 */
	public static function data(): array {
		static $data = null;
		if ( null === $data ) {
			$data = require WBCOM_DEMO_DIR . 'content/looks.php';
		}
		return $data;
	}

	/**
	 * Every look this site can wear: "colour+type" => label, main colour, page background. Empty on a theme without palettes.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function all(): array {
		$data    = self::data();
		$theme   = self::theme();
		$schemes = self::palettes( $theme );
		$out     = array();
		foreach ( array_merge( ...array_values( $data['sets'] ) ) as $id ) {
			list( $c, $t ) = explode( '+', $id );
			$colours       = $schemes[ $data['colours'][ $c ][ $theme ] ?? '' ] ?? null;
			if ( $colours && isset( $data['type'][ $t ] ) ) {
				$label = $data['colours'][ $c ]['label'];
				if ( 'reign' === $theme ) {
					/* translators: 1: colour set name, 2: type set name. */
					$label = sprintf( __( '%1$s, %2$s', 'wbcom-demo-installer' ), $label, $data['type'][ $t ]['label'] );
				}
				$out[ $id ] = array( $label, $colours[0], $data['colours'][ $c ]['dark'] ?? $colours[1] );
			}
		}
		return $out;
	}

	/**
	 * Key of the active theme's palettes in content/looks.php, '' for a theme without them.
	 */
	private static function theme(): string {
		return array(
			'Reign'      => 'reign',
			'BuddyX'     => 'bx',
			'BuddyX Pro' => 'bxp',
		)[ \WbcomDemo\Providers\Theme::theme_family() ] ?? '';
	}

	/**
	 * The theme's ready-made palettes: slug => main colour, page background. Empty when this version has none.
	 *
	 * @param string $theme Key, see theme().
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function palettes( string $theme ): array {
		$out = array();
		if ( 'reign' === $theme && function_exists( 'reign_color_scheme_set' ) ) {
			foreach ( (array) reign_color_scheme_set() as $slug => $p ) {
				$out[ $slug ] = array( (string) $p['reign_colors_theme'], (string) $p['reign_site_body_bg_color'] );
			}
		} elseif ( in_array( $theme, array( 'bx', 'bxp' ), true ) ) {
			foreach ( self::data()['colours'] as $colour ) {
				$slug = (string) ( $colour[ $theme ] ?? '' );
				$p    = '' !== $slug ? self::preset( $theme, $slug ) : array();
				if ( ! empty( $p['site_primary_color'] ) && ! empty( $p['body_background_color'] ) ) {
					$out[ $slug ] = array( (string) $p['site_primary_color'], (string) $p['body_background_color'] );
				}
			}
		}
		return $out;
	}

	/**
	 * The settings a Style Preset of BuddyX or BuddyX Pro fills in, or none when this version does not say.
	 *
	 * @param string $theme 'bx' or 'bxp'.
	 * @param string $slug  Preset.
	 * @return array<string,mixed>
	 */
	private static function preset( string $theme, string $slug ): array {
		$read = 'bx' === $theme ? 'buddyx_ability_palette_values' : 'buddyxpro_ability_palette_values';
		return function_exists( $read ) ? (array) $read( $slug ) : array();
	}

	/**
	 * Wear a Style Preset: it and the colours that come with it, as the Customizer saves them.
	 *
	 * @param string $theme 'bx' or 'bxp'.
	 * @param string $slug  Preset.
	 */
	private static function apply_preset( string $theme, string $slug ): void {
		Snapshot::write( 'bx' === $theme ? 'theme_mod:site_style_variation' : 'theme_mod:color_scheme_preset', $slug );
		foreach ( self::preset( $theme, $slug ) as $setting => $value ) {
			if ( preg_match( '/^(.+)\[color\]$/', (string) $setting, $m ) ) { // A colour kept inside a font setting.
				$setting = $m[1];
				$value   = array( 'color' => $value ) + (array) get_theme_mod( $setting, array() );
			}
			Snapshot::write( 'theme_mod:' . $setting, $value );
		}
	}

	/**
	 * The colour of this site's main buttons: the look being built, else the owner's own. '' when it is not known.
	 */
	private static function button(): string {
		$look  = self::all()[ (string) ( new State() )->get( 'style' ) ] ?? null;
		$theme = self::theme();
		if ( $look || '' === $theme ) {
			return (string) ( $look[1] ?? '' );
		}
		if ( 'reign' !== $theme ) {
			$own = (string) get_theme_mod( 'site_buttons_background_color', '' );
			return '' !== $own ? $own : (string) get_theme_mod( 'site_primary_color', '' );
		}
		$slug = (string) get_theme_mod( 'reign_color_scheme', 'reign_default' );
		$own  = (string) get_theme_mod( $slug . '-reign_site_button_bg_color', '' );
		return '' !== $own ? $own : (string) ( self::palettes( $theme )[ $slug ][0] ?? '' );
	}

	/**
	 * Whether a button of this colour is lost on a darkened photo: under 1.8:1 against near-black.
	 *
	 * @param string|null $colour #rrggbb; null for this site's buttons.
	 */
	public static function lost_on_photo( ?string $colour = null ): bool {
		$rgb = sscanf( $colour ?? self::button(), '#%2x%2x%2x' );
		if ( 3 !== count( array_filter( (array) $rgb, 'is_int' ) ) ) {
			return false;
		}
		$lum = static function ( array $c ): float {
			$c = array_map( static fn( int $v ): float => $v <= 10 ? $v / 255 / 12.92 : ( ( $v / 255 + 0.055 ) / 1.055 ) ** 2.4, $c );
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2] + 0.05;
		};
		return $lum( $rgb ) / $lum( array( 38, 38, 38 ) ) < 1.8;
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
	 * The look to build: the one asked for if this site has it, else the starting point's default ('' on a theme without palettes).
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
		$theme         = self::theme();
		$slug          = $data['colours'][ $c ][ $theme ];
		if ( 'reign' !== $theme ) {
			self::apply_preset( $theme, $slug );
		}
		if ( isset( $data['colours'][ $c ]['dark'] ) ) {
			Snapshot::write( 'theme_mod:site_color_mode', 'dark' ); // After the preset, which says light.
		}
		if ( 'reign' !== $theme ) {
			return;
		}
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
