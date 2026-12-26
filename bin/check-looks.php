<?php
/**
 * Checks content/looks.php on a site running Reign: wp eval-file bin/check-looks.php
 *
 * Fails when a look names a colour or type set that does not exist, a colour set names a Reign palette the theme
 * does not have, a type set names a font Reign does not offer, or a palette's body text, button label or links read
 * below 4.5:1, or a button fill below 3:1 against the page (Night, the dark set, is only reported).
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

( static function (): void {
	$data     = require WBCOM_DEMO_DIR . 'content/looks.php';
	$schemes  = function_exists( 'reign_color_scheme_set' ) ? (array) reign_color_scheme_set() : array();
	$families = function_exists( 'reign_ability_font_families' ) ? reign_ability_font_families() : array();
	$errors   = array();
	$notes    = array();

	$lum   = static function ( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		$hex = 3 === strlen( $hex ) ? preg_replace( '/(.)/', '$1$1', $hex ) : $hex;
		$c   = array_map( static fn( $v ) => ( $v /= 255 ) <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4, array_map( 'hexdec', str_split( $hex, 2 ) ) );
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	};
	$ratio = static function ( string $a, string $b ) use ( $lum ): float {
		$x = array( $lum( $a ), $lum( $b ) );
		return ( max( $x ) + 0.05 ) / ( min( $x ) + 0.05 );
	};

	if ( ! $schemes ) {
		$errors[] = 'Reign is not the active theme.';
	}
	foreach ( $data['colours'] as $id => $c ) {
		$p = $schemes[ $c['reign'] ] ?? null;
		if ( ! $p ) {
			$errors[] = "colour $id: Reign has no palette {$c['reign']}";
			continue;
		}
		$main  = $p['reign_colors_theme'];
		$bg    = $p['reign_site_body_bg_color'];
		$fill  = $p['reign_site_button_bg_color'] ? $p['reign_site_button_bg_color'] : $main;
		$pairs = array(
			'body text'    => array( $p['reign_site_body_text_color'], $bg ),
			'button label' => array( $p['reign_site_button_text_color'] ? $p['reign_site_button_text_color'] : '#ffffff', $fill ),
			'links'        => array( $p['reign_site_link_color'] ? $p['reign_site_link_color'] : $main, $bg ),
		);
		foreach ( $pairs as $what => list( $fg, $on ) ) {
			$r = $ratio( $fg, $on );
			if ( $r < 4.5 ) {
				$errors[] = sprintf( 'colour %s: %s %s on %s is %.2f:1, needs 4.5:1', $id, $what, $fg, $on, $r );
			}
		}
		$r = $ratio( $fill, $bg );
		if ( $r < 3 && 'night' === $id ) {
			$notes[] = sprintf( 'colour %s: button fill %s on page %s is %.2f:1 (advisory: the dark set)', $id, $fill, $bg, $r );
		} elseif ( $r < 3 ) {
			$errors[] = sprintf( 'colour %s: button fill %s on page %s is %.2f:1, needs 3:1', $id, $fill, $bg, $r );
		}
	}
	foreach ( $data['type'] as $id => $t ) {
		foreach ( array( 'body', 'heading' ) as $role ) {
			if ( $families && ! isset( $families[ $t[ $role ] ] ) ) {
				$errors[] = "type $id: Reign offers no font {$t[ $role ]}";
			}
		}
	}
	foreach ( $data['sets'] as $start => $ids ) {
		foreach ( $ids as $look ) {
			list( $c, $t ) = array_pad( explode( '+', $look ), 2, '' );
			if ( ! isset( $data['colours'][ $c ], $data['type'][ $t ] ) ) {
				$errors[] = "set $start: unknown look $look";
			}
		}
	}

	foreach ( $notes as $n ) {
		WP_CLI::log( $n );
	}
	if ( $errors ) {
		WP_CLI::error( implode( "\n", $errors ) );
	}
	WP_CLI::success( sprintf( '%d colour sets, %d type sets, %d starting points checked.', count( $data['colours'] ), count( $data['type'] ), count( $data['sets'] ) ) );
} )();
