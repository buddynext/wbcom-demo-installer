<?php
/**
 * A members-only answer is never lost: AI off, BuddyNext left out, half way through a removal, real people joined.
 * It builds and removes a demo, so only on a throwaway site: wp eval-file bin/check-access.php --user=1
 *
 * @package WbcomDemo
 */

// phpcs:disable -- command line tool.
use WbcomDemo\Core\{Engine, Finisher, State};
if ( State::IDLE !== ( new State() )->get( 'status' ) ) {
	exit( "Finish the demo on this site first.\n" );
}
$closed = static fn(): bool => (bool) get_option( 'buddynext_private_community' );
$build  = static fn( array $products ) => Engine::start_build( 'community', $products, 'keep', true, '', '', array( 'access' => 'members' ) );
$remove = static function ( string $mode = 'all' ) use ( $closed ): bool {
	$open = false;
	for ( $i = 0, $r = Finisher::start( $mode ); $i < 500 && State::IDLE !== ( new State() )->get( 'status' ); $i++ ) {
		$open = $open || ! $closed(); // Still removing: it must stay closed.
		Finisher::step( new State() );
	}
	return ! $open;
};
$was = get_option( 'buddynext_private_community', null );
delete_option( 'buddynext_private_community' );
$tests = array();

$no = $build( array( 'pages' ) );
$tests['without BuddyNext nothing is built'] = is_wp_error( $no ) && 'wbcom_demo_access' === $no->get_error_code() && State::IDLE === ( new State() )->get( 'status' );

add_filter( 'wbcom_demo_ai_available', '__return_false' );
$build( array( 'buddynext' ) );
$tests['the site closes when the AI is off'] = $closed();
for ( $i = 0; $i < 12; $i++ ) {
	Engine::step();
}
$tests['it stays closed until the removal is over'] = $remove();
$tests['then the old setting is back']              = ! $closed();

$build( array( 'buddynext' ) );
$id = wp_insert_user( array( 'user_login' => 'wdi-check-' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_registered' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ) );
$remove();
$tests['people who joined keep it closed, and it is said'] = $closed() && ! empty( ( new State() )->get( 'report' )['yours']['BuddyNext'] );
delete_option( 'buddynext_private_community' );

$build( array( 'buddynext' ) );
$remove( 'keep' );
Engine::start_build( 'community', array( 'pages' ), 'keep', true );
$remove();
$tests['a later demo does not open the real site'] = $closed();
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $id );

null === $was ? delete_option( 'buddynext_private_community' ) : update_option( 'buddynext_private_community', $was );
foreach ( $tests as $what => $ok ) {
	echo $ok ? 'ok   ' : 'FAIL ', $what, "\n";
}
exit( in_array( false, $tests, true ) ? 1 : 0 );
