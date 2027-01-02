<?php
/**
 * Theme settings go back to the theme they were written to, also after a theme switch: php bin/check-snapshot.php
 *
 * @package WbcomDemo
 */

// phpcs:disable -- command line tool, WordPress is not loaded.
define( 'ABSPATH', dirname( __DIR__ ) );
$options = array( 'stylesheet' => 'one', 'theme_mods_one' => array( 'style' => 'mine' ), 'theme_mods_two' => array( 'style' => 'owner', 'size' => 'big' ) );
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['options'][ $k ] = $v; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); }
function get_stylesheet() { return get_option( 'stylesheet' ); }
function get_theme_mod( $k, $d = false ) { return get_option( 'theme_mods_' . get_stylesheet(), array() )[ $k ] ?? $d; }
function set_theme_mod( $k, $v ) { $GLOBALS['options'][ 'theme_mods_' . get_stylesheet() ][ $k ] = $v; }
function remove_theme_mod( $k ) { unset( $GLOBALS['options'][ 'theme_mods_' . get_stylesheet() ][ $k ] ); }
function wp_get_theme( $t ) { return new class( $t ) { public function __construct( private $t ) {} public function exists() { return 'gone' !== $this->t; } }; }
require ABSPATH . '/src/Core/Snapshot.php';
use WbcomDemo\Core\Snapshot;
Snapshot::write( 'theme_mod:style', 'demo' );
Snapshot::write( 'theme_mod:size', 'compact' );
Snapshot::write( 'blogname', 'Demo' );
update_option( 'stylesheet', 'two' );
$kept = Snapshot::restore();
$ok   = array() === $kept && array( 'style' => 'mine' ) === get_option( 'theme_mods_one' ) && array( 'style' => 'owner', 'size' => 'big' ) === get_option( 'theme_mods_two' ) && false === get_option( 'blogname' ) && false === get_option( 'wbcom_demo_snapshot' );
// The same theme, as before.
Snapshot::write( 'theme_mod:size', 'compact' );
$ok = $ok && 'compact' === get_theme_mod( 'size' ) && array() === Snapshot::restore() && 'big' === get_theme_mod( 'size' );
// A theme deleted since has nothing to put back, and nothing to report.
update_option( 'stylesheet', 'gone' );
Snapshot::write( 'theme_mod:style', 'demo' );
update_option( 'stylesheet', 'two' );
$ok = $ok && array() === Snapshot::restore();
// What the theme cleared itself is as it was before the demo: nothing to report. A change the owner made is.
Snapshot::write( 'offer', 'dismissed' );
Snapshot::write( 'tagline', 'Demo line' );
delete_option( 'offer' );
update_option( 'tagline', 'My own line' );
$ok = $ok && array( 'tagline' ) === Snapshot::restore() && false === get_option( 'offer' ) && 'My own line' === get_option( 'tagline' );
// A site that showed its latest posts goes back to them, unless the owner chose a home page of their own, new or one picked long ago.
foreach ( array( array( 7, 'posts', false ), array( 9, 'page', 9 ), array( 5, 'page', 5, 5 ) ) as $case ) {
	list( $chosen, $show, $page ) = $case;
	update_option( 'show_on_front', 'posts' );
	isset( $case[3] ) ? update_option( 'page_on_front', $case[3] ) : delete_option( 'page_on_front' );
	Snapshot::write( 'show_on_front', 'page' );
	Snapshot::write( 'page_on_front', 7 );
	update_option( 'page_on_front', $chosen );
	Snapshot::restore();
	$ok = $ok && $show === get_option( 'show_on_front' ) && $page === get_option( 'page_on_front' );
}
// A footer block changed later is still the demo's; the owner's own block, and one of the demo's they edited, stay.
update_option( 'blocks', array( 2 => 'mine' ) );
Snapshot::write( 'blocks', array( 2 => 'mine', 3 => 'footer', 4 => 'other' ) );
Snapshot::amend( 'blocks', 3, 'footer without the mark' );
update_option( 'blocks', array( 2 => 'mine', 3 => 'footer without the mark', 4 => 'edited', 5 => 'new' ) );
Snapshot::amend( 'blocks', 4, 'edited, and amended' );
$ok = $ok && array( 'blocks' ) === Snapshot::restore() && array( 2 => 'mine', 4 => 'edited, and amended', 5 => 'new' ) === get_option( 'blocks' );
echo $ok ? "theme settings go back to their own theme\n" : 'FAIL ' . json_encode( array( $kept, $options ) ) . "\n";
exit( $ok ? 0 : 1 );
