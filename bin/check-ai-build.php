<?php
/**
 * An AI build keeps the names the idea promised and puts events in the site's own place: php bin/check-ai-build.php
 *
 * @package WbcomDemo
 */

// phpcs:disable -- command line tool, WordPress is not loaded.
define( 'ABSPATH', dirname( __DIR__ ) );
function wp_timezone_string() {
	return '+00:00';
}
function wp_strip_all_tags( $s ) {
	return strip_tags( $s );
}
function sanitize_text_field( $s ) {
	return trim( $s );
}
foreach ( array( 'Core/Provider', 'Ai/Pack', 'Providers/Eventonomy', 'Providers/Jetonomy' ) as $class ) {
	require ABSPATH . "/src/$class.php";
}
use WbcomDemo\Ai\Pack;
$make   = static fn( string $class ) => ( new ReflectionClass( "WbcomDemo\\Providers\\$class" ) )->newInstanceWithoutConstructor();
$events = $make( 'Eventonomy' );
$rows   = array( 'events' => array(
	array( 'title' => 'Jazz', 'day' => 3, 'city' => 'Austin, TX' ),
	array( 'title' => 'Past', 'day' => -8, 'city' => 'Boston, MA' ),
	array( 'title' => 'Draft', 'day' => 4, 'status' => 'draft', 'city' => '' ),
	array( 'title' => 'Board', 'day' => 5, 'visibility' => 'private' ),
) );
$here   = $events->ai_fit( $rows, array( 'city' => 'Leeds', 'country' => 'GB', 'timezone' => 'Europe/London' ) )['events'];
$none   = $events->ai_fit( $rows, array() )['events'][0];
$spaces = array( 'categories' => array( array( 'title' => 'Group', 'spaces' => array( array( 'title' => 'News' ) ) ), array( 'spaces' => array( array( 'title' => 'Help' ) ) ) ) );
$long   = 'Roundhay Parkrun Meetup for Absolute Beginners';
$part   = array( array( 'text' => 'Jazz', 'photo' => '' ) );
$answer = array( 'items' => array( array( 'id' => 't0', 'text' => $long ) ) );
$tests  = array(
	'only events visitors see take a promised name' => array( 'Jazz' ) === Pack::names( $events, $rows ),
	'forum spaces are found inside their categories' => array( 'News', 'Help' ) === Pack::names( $make( 'Jetonomy' ), $spaces ),
	'events carry the place and time zone of the site' => array( 'Leeds', 'GB', 'Europe/London' ) === array( $here[0]['city'], $here[0]['country'], $here[0]['timezone'] ),
	'an online event gets no town' => '' === $here[2]['city'],
	'without a place nothing claims to be in the US' => array( '', 'UTC', 'Austin, TX' ) === array( $none['country'], $none['timezone'], $none['city'] ),
	'a promised name is used however short the original was' => array( 'Jazz' => $long ) === Pack::check( $part, $answer, array(), array( $long ) ) && ! Pack::check( $part, $answer ),
);
$bad    = array_keys( array_filter( $tests, static fn( $ok ) => ! $ok ) );
echo $bad ? 'FAIL ' . implode( "\nFAIL ", $bad ) . "\n" : count( $tests ) . " AI build checks pass\n";
exit( $bad ? 1 : 0 );
