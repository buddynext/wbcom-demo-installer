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
function wp_date( $format, $time ) {
	return gmdate( $format, $time );
}
function sanitize_title( $s ) {
	return strtolower( str_replace( ' ', '-', $s ) );
}
define( 'DAY_IN_SECONDS', 86400 );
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
// What the idea screen said about an event is what the site has.
$brief  = array(
	'named'      => array( 'eventonomy' => array( 'Saturday First 5K', 'Tuesday Run-Walk', 'Pacing Talk' ) ),
	'when'       => array( 'Saturday First 5K' => 'once sat 09:00 venue', 'Tuesday Run-Walk' => 'weekly tue 18:30 venue', 'Pacing Talk' => 'once thu 19:00 online' ),
	'highlights' => array( 'Saturday First 5K: a steady morning run' ),
);
$own    = array( 'events' => array(
	array( 'title' => 'Webinar', 'day' => 2, 'time' => '13:00-14:00', 'is_virtual' => true ),
	array( 'title' => 'Jazz', 'day' => 3, 'time' => '20:00-23:00', 'venue' => 'Roof', 'city' => 'Austin' ),
	array( 'title' => 'Full', 'day' => 4, 'time' => '20:00-23:00', 'sell_out' => true ),
	array( 'title' => 'Food', 'day' => 5, 'time' => '08:00-09:00', 'venue' => 'Park' ),
	array( 'title' => 'Games', 'day' => 6, 'time' => '18:00-19:00', 'venue' => 'Hall' ),
) );
$given  = $events->ai_promised( $own, $brief );
$at     = static function ( int $n, string $name ) use ( $events, $own, $brief ): array {
	$row = $events->ai_fit( array( 'events' => array( array( 'title' => $name ) + $own['events'][ $n ] ) ), $brief )['events'][0];
	return array( gmdate( 'D', time() + $row['day'] * 86400 ), $row['time'], ! empty( $row['recurring'] ), ! empty( $row['is_virtual'] ), $row['venue'] );
};
$files  = array( 'a.webp', 'b.webp', 'c.webp', 'd.webp' );
$photos = Pack::choose( $files, array( 'a.webp' => 'run.webp', 'b.webp' => 'run.webp', 'c.webp' => 'run.webp', 'd.webp' => 'none' ), array( 'run.webp', 'brunch.jpg', 'coffee-and-friends.jpg' ) );
$tests  = array(
	'a promised name goes to a plain event, never one that is online or full' => array( 'Jazz' => 'Saturday First 5K', 'Food' => 'Tuesday Run-Walk', 'Games' => 'Pacing Talk' ) === $given,
	'a promised morning run is on its day, in the morning, at its venue' => array( 'Sat', '09:00-11:00', false, false, 'Roof' ) === $at( 1, 'Saturday First 5K' ),
	'a promised weekly evening repeats, in the evening' => array( 'Tue', '18:30-19:30', true, false, 'Park' ) === $at( 3, 'Tuesday Run-Walk' ),
	'a promised online talk is online, without a venue' => array( 'Thu', '19:00-20:00', false, true, '' ) === $at( 4, 'Pacing Talk' ),
	'every event has a picture, the same one twice at most' => array( 'run.webp', 'run.webp', 'coffee-and-friends.jpg', 'brunch.jpg' ) === array( $photos['a.webp'], $photos['b.webp'], $photos['c.webp'], $photos['d.webp'] ),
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
