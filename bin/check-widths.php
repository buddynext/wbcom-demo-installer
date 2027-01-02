<?php
/**
 * Products line up with the theme's width, and a width the owner chose stays: php bin/check-widths.php
 *
 * @package WbcomDemo
 */

// phpcs:disable -- command line tool, WordPress is not loaded.
define( 'ABSPATH', dirname( __DIR__ ) );
$options = array();
$theme   = 'buddyx-pro';
$mod     = '';
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function get_theme_mod( $k, $d = false ) { return $GLOBALS['mod'] ?: $d; }
define( 'JETONOMY_VERSION', '2.2.3' );
function get_template() { return $GLOBALS['theme']; }
function wp_is_block_theme() { return false; }
function has_filter() { return false; }
function __( $t ) { return $t; }
foreach ( array( 'Core/Provider', 'Providers/Theme', 'Providers/Learnomy', 'Providers/Jetonomy', 'Providers/BuddyNext' ) as $file ) {
	require ABSPATH . "/src/$file.php";
}
function widths() {
	$l = ( new WbcomDemo\Providers\Learnomy() )->settings();
	$j = ( new WbcomDemo\Providers\Jetonomy() )->settings();
	$b = ( new WbcomDemo\Providers\BuddyNext() )->settings();
	return array( $l['learnomy_settings']['container_width'] ?? null, $j['jetonomy_settings']['padding_preset'] ?? null, $b['buddynext_container_width_custom'] ?? null );
}
$ok = array( '1170px', 'none', 1170 ) === widths();
$mod = '1280px';
$ok  = $ok && array( '1280px', 'none', 1280 ) === widths();
$mod = '90%'; // Not a pixel width: the usual one.
$theme = 'reign-theme';
$ok  = $ok && array( '1170px', 'none', 1170 ) === widths();
$theme = 'twentytwentyone';
$ok  = $ok && array( null, null, null ) === widths();
$theme   = 'buddyx';
$options = array( 'learnomy_settings' => array( 'container_width' => '1200px' ), 'jetonomy_settings' => array( 'padding_preset' => 'comfortable' ), 'buddynext_container_width' => 'full' );
$ok      = $ok && array( null, null, null ) === widths();
echo $ok ? "products are as wide as the theme\n" : 'FAIL ' . json_encode( widths() ) . "\n";
exit( $ok ? 0 : 1 );
