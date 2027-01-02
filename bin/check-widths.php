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
foreach ( array( 'Core/Provider', 'Core/State', 'Providers/Theme', 'Providers/Learnomy', 'Providers/Jetonomy', 'Providers/BuddyNext', 'Providers/CareerBoard' ) as $file ) {
	require ABSPATH . "/src/$file.php";
}
function widths() {
	$l = ( new WbcomDemo\Providers\Learnomy() )->settings();
	$j = ( new WbcomDemo\Providers\Jetonomy() )->settings()['jetonomy_settings'] ?? array();
	$b = ( new WbcomDemo\Providers\BuddyNext() )->settings();
	$c = ( new WbcomDemo\Providers\CareerBoard() )->settings();
	return array( $l['learnomy_settings']['container_width'] ?? null, $j['padding_preset'] ?? null, $j['container_width_custom'] ?? null, $b['buddynext_container_width_custom'] ?? null, $c['wcb_settings']['container_max_width'] ?? null );
}
$all  = static fn( int $w ): array => array( $w . 'px', 'none', $w, $w, $w );
$look = static function ( string $look ): void { $GLOBALS['options'][ WbcomDemo\Core\State::OPTION ] = array( 'look' => $look ); };
$bad  = array();
$is   = static function ( string $what, array $want ) use ( &$bad ): void { widths() === $want || $bad[] = $what . ' ' . json_encode( widths() ); };
$look( 'demo' );
foreach ( array( 'buddyx-pro', 'buddyx', 'reign-theme' ) as $theme ) {
	$is( "a site we build, $theme", $all( 1440 ) );
}
$mod = '1170px'; // What Reign saves by itself; on another theme the owner typed it.
$is( 'Reign with its own saved width', $all( 1440 ) );
$theme = 'buddyx';
$is( 'the owner chose 1170 on BuddyX', $all( 1170 ) );
$theme = 'reign-theme';
$mod = '1280px';
$is( 'the owner chose 1280', $all( 1280 ) );
if ( 1250 !== WbcomDemo\Providers\Theme::section_width() ) {
	$bad[] = 'page sections do not end where the header does';
}
$mod = '90%'; // Not a pixel width: what the theme starts with.
$is( 'a width in percent', $all( 1170 ) );
$mod = '';
$look( 'keep' );
$is( 'a site that keeps its look', $all( 1170 ) );
$look( 'demo' );
$theme = 'twentytwentyone';
$is( 'another theme', array( null, null, null, null, null ) );
$theme    = 'buddyx';
$options += array( 'learnomy_settings' => array( 'container_width' => '1200px' ), 'jetonomy_settings' => array( 'padding_preset' => 'comfortable' ), 'buddynext_container_width' => 'full', 'wcb_settings' => array( 'container_max_width' => 1200 ) );
$is( 'widths the owner chose in the products', array( null, null, null, null, null ) );
echo $bad ? 'FAIL ' . implode( "\nFAIL ", $bad ) . "\n" : "products are as wide as the theme\n";
exit( $bad ? 1 : 0 );
