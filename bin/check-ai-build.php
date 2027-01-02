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
function __( $s ) {
	return $s;
}
function sanitize_key( $s ) {
	return strtolower( $s );
}
function do_action() {}
function is_wp_error( $x ) {
	return $x instanceof WP_Error;
}
function wp_json_encode( $x, $flags = 0 ) {
	return json_encode( $x, $flags );
}
function get_option( $key, $default = false ) {
	return $GLOBALS['options'][ $key ] ?? $default;
}
function update_option( $key, $value ) {
	$GLOBALS['options'][ $key ] = $value;
}
function apply_filters( $hook, $value, ...$args ) {
	return 'wbcom_demo_ai_pre_json' === $hook ? $GLOBALS['ai']( $args[0] ) : $value;
}
class WP_Error {
	public function __construct( private $code, private $message = '' ) {}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
}
define( 'DAY_IN_SECONDS', 86400 );
define( 'WBCOM_DEMO_DIR', ABSPATH . '/' );
spl_autoload_register( static function ( $class ) {
	$file = ABSPATH . '/src/' . str_replace( array( 'WbcomDemo\\', '\\' ), array( '', '/' ), $class ) . '.php';
	is_readable( $file ) && require $file;
} );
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
$photos = Pack::choose( $files, array( 'a.webp' => 'run.webp', 'b.webp' => 'run.webp', 'c.webp' => 'run.webp', 'd.webp' => 'none' ), array( 'run.webp', 'cafe-friends.jpg', 'coffee-and-friends.jpg' ) );
// An AI whose answers hold six texts at most, and one text it never finishes.
$sent   = array();
$write  = static function ( array $texts, callable $ai ) use ( $make, &$sent ): \WbcomDemo\Core\State {
	$sent               = array();
	$GLOBALS['options'] = array();
	$GLOBALS['ai']      = static function ( string $prompt ) use ( $ai, &$sent ) {
		$items  = json_decode( substr( $prompt, strrpos( $prompt, "\n\n[" ) ), true );
		$sent[] = count( $items );
		return $ai( $items ) ?? array( 'items' => array_map( static fn( $i ) => array( 'id' => $i['id'], 'text' => 'New ' . $i['text'] ), $items ) );
	};
	$state = new \WbcomDemo\Core\State();
	( new ReflectionMethod( Pack::class, 'ask' ) )->invoke( null, $make( 'Jetonomy' ), array_map( static fn( $t ) => array( 'text' => $t, 'photo' => '' ), $texts ), $state, array(), null );
	return $state;
};
$texts  = array_map( static fn( $n ) => "Text $n", range( 1, 20 ) );
$long_a = $write( $texts, static fn( $items ) => count( $items ) > 6 ? new WP_Error( 'wbcom_demo_ai_long', 'too long' ) : null );
$sizes  = $sent;
$long_b = $write( $texts, static fn( $items ) => in_array( 'Text 1', array_column( $items, 'text' ), true ) ? new WP_Error( 'wbcom_demo_ai_long', 'too long' ) : null );
$off    = $write( $texts, static fn() => new WP_Error( 'wbcom_demo_ai_failed', 'no answer' ) );
$tries  = $sent;
$any    = static fn( $st ) => ( new WbcomDemo\Core\Context( $st->set( 'brief', array( 'name' => 'Circle' ) ) ) )->any_subject( 'jetonomy' );
$free   = $events->ai_fit( $rows, array( 'name' => 'Circle', 'city' => '', 'country' => '' ) )['events'][0];
$both   = WbcomDemo\Providers\Eventonomy::on_its_day( array( 'title' => 'Cleanup Morning and Shared Lunch', 'day' => 3, 'time' => '10:00-13:00' ) );
$found  = array();
( new ReflectionMethod( Pack::class, 'collect' ) )->invokeArgs( null, array( array( 'posts' => array( array( 4, 'trail-runners', 'A long run today.' ), array( 2, '', 'Hello to all.' ) ) ), array(), array(), '', &$found, '', array( 'trail-runners' => 'Trail Runners' ) ) );
$stock  = ( new ReflectionMethod( Pack::class, 'library' ) )->invoke( null, array( 'startup-pitch-night.webp' ), array( 'pages' => array( 'photos/a.jpg' => 'photos/laptop-on-wood.jpg' ) ) );
$style  = array( \WbcomDemo\Providers\Theme::class, 'button_style' );
$tests  = array(
	'an answer that is too long is asked again in halves, never the same request twice' => array( 20, 10, 5, 5, 10, 5, 5 ) === $sizes && 20 === count( $long_a->get( 'ai_maps' )['jetonomy'] ) && ! $long_a->get( 'ai_sampled' ) && ! $long_a->get( 'notes' ),
	'only the part that still fails keeps sample text, and the finish screen says so' => 15 === count( $long_b->get( 'ai_maps' )['jetonomy'] ) && array( 'jetonomy' ) === $long_b->get( 'ai_sampled' ) && str_starts_with( Pack::note( $long_b ), 'The AI did not write all your texts' ) && '' === Pack::note( $long_a ) && ! $long_b->get( 'warnings' ),
	'an AI that does not answer is asked twice, not in halves' => array( 20, 20 ) === $tries && array( 'jetonomy' ) === $off->get( 'ai_sampled' ),
	'an AI that wrote nothing: one note, and the texts that fit any subject' => str_starts_with( Pack::note( $off ), 'The AI could not write your texts' ) && $any( $off ) && ! $any( $long_b ),
	'a name of another product is not used again, a text that mentions it may' => array( 'Help' => 'Race Day', 'Say' => 'Pacing Talk' ) === Pack::own_names( array( 'News' => 'pacing talk', 'Help' => 'Race Day', 'Say' => 'Pacing Talk' ), array( 'News', 'Help' ), array( 'Pacing Talk' ) ),
	'the sign-in links leave room for the whole site name on a phone' => array( 'text-button', 'only-text', '', '' ) === array_map( $style, array( 'Leeds Run', 'First Mile Bristol', 'The Back of the Pack', 'Streetwalkers Club' ) ),
	'a promised name goes to a plain event, never one that is online or full' => array( 'Jazz' => 'Saturday First 5K', 'Food' => 'Tuesday Run-Walk', 'Games' => 'Pacing Talk' ) === $given,
	'a promised morning run is on its day, in the morning, at its venue' => array( 'Sat', '09:00-11:00', false, false, 'Roof' ) === $at( 1, 'Saturday First 5K' ),
	'a promised weekly evening repeats, in the evening' => array( 'Tue', '18:30-19:30', true, false, 'Park' ) === $at( 3, 'Tuesday Run-Walk' ),
	'a promised online talk is online, without a venue' => array( 'Thu', '19:00-20:00', false, true, '' ) === $at( 4, 'Pacing Talk' ),
	'every event has a picture, the same one twice at most' => array( 'run.webp', 'run.webp', 'coffee-and-friends.jpg', 'cafe-friends.jpg' ) === array( $photos['a.webp'], $photos['b.webp'], $photos['c.webp'], $photos['d.webp'] ),
	'only events visitors see take a promised name' => array( 'Jazz' ) === Pack::names( $events, $rows ),
	'forum spaces are found inside their categories' => array( 'News', 'Help' ) === Pack::names( $make( 'Jetonomy' ), $spaces ),
	'events carry the place and time zone of the site' => array( 'Leeds', 'GB', 'Europe/London' ) === array( $here[0]['city'], $here[0]['country'], $here[0]['timezone'] ),
	'the owner named no place: no event names a town' => '' === $free['city'],
	'a morning that ends with lunch stays in the morning' => '10:00-13:00' === $both['time'],
	'a post knows the group it is in' => array( 'Trail Runners', null ) === array( $found['A long run today.']['in'] ?? null, $found['Hello to all.']['in'] ?? null ),
	'the AI reads what a picture shows, and one already used comes last' => str_contains( $stock['brunch.jpg'], 'salmon' ) && str_contains( $stock['startup-pitch-night.webp'], 'speaker' ) && 'laptop-on-wood.jpg' === array_key_last( $stock ),
	'an online event gets no town' => '' === $here[2]['city'],
	'without a place nothing claims to be in the US' => array( '', 'UTC', 'Austin, TX' ) === array( $none['country'], $none['timezone'], $none['city'] ),
	'a promised name is used however short the original was' => array( 'Jazz' => $long ) === Pack::check( $part, $answer, array(), array( $long ) ) && ! Pack::check( $part, $answer ),
);
$bad    = array_keys( array_filter( $tests, static fn( $ok ) => ! $ok ) );
// A home picture is picked only for a product the home page can open with.
$lead = static function ( string $id, array $about ) use ( $make ): bool {
	$st = ( new ReflectionClass( WbcomDemo\Core\State::class ) )->newInstanceWithoutConstructor();
	foreach ( $about + array( 'include' => array( 'buddynext', 'eventonomy' ) ) as $k => $v ) {
		$st->set( $k, $v );
	}
	return WbcomDemo\Providers\Theme::can_lead( $make( $id ), $st );
};
$rows = array(
	'companies' => array( array( 7, 'Roastworks', 'Coffee', 'retail', '11-50', 'Berlin, DE', 'https://roastworks.example' ), array( 15, 'Crumb', 'Stock software', 'technology', '1-10', 'Kochi, IN', 'https://crumb.example' ) ),
	'jobs'      => array( array( 0, 'Lead', 'Support', 'Part-time', 'Remote', 'Mid Level', 30000, 38000, true, 'Help.', 'EUR' ), array( 1, 'Developer', 'Engineering', 'Full-time', 'Kochi, IN', 'Mid Level', 1800000, 2600000, false, 'Join.', 'INR' ) ),
	'logos'     => array( 'logos/roastworks.webp', 'logos/crumb.webp' ),
);
$now = $rows;
$now['companies'][0][1] = 'Irwell Park Hospital';
$now['companies'][0][5] = 'Manchester';
$fit                    = Pack::new_jobs( $rows, $now );
$tests['jobs'] = true;
if ( array( '', '', 'Manchester', '' ) !== array_slice( $fit['companies'][0], 3 ) || isset( $fit['logos'][0] ) || array( '', '', true, 'Help.', '' ) !== array_slice( $fit['jobs'][0], 6 ) ) {
	$bad[] = 'a company the AI named keeps the trade, size, website, logo or pay of the sample';
}
if ( $rows['companies'][1] !== $fit['companies'][1] || $rows['jobs'][1] !== $fit['jobs'][1] || 'logos/crumb.webp' !== $fit['logos'][1] || $rows !== Pack::new_jobs( $rows, $rows ) ) {
	$bad[] = 'a company that stayed the sample lost its details';
}
$tests['home picture'] = true;
if ( $lead( 'Eventonomy', array( 'lead' => 'community' ) ) || ! $lead( 'BuddyNext', array( 'lead' => 'community' ) ) ) {
	$bad[] = 'home picture picked for a product the page does not open with';
}
// "First Saturday" is on one: the day found is that weekday, in the first seven days of its month.
$month = static function ( int $day, string $name ): int {
	return ( new ReflectionMethod( WbcomDemo\Providers\Eventonomy::class, 'in_month' ) )->invoke( null, $day, $name );
};
$tests['in month'] = true;
foreach ( range( 2, 8 ) as $day ) {
	$date  = static fn( string $name ): array => array_map( 'intval', explode( ' ', wp_date( 'w j t', time() + $month( $day, $name ) * DAY_IN_SECONDS ) ) );
	$w     = (int) wp_date( 'w', time() + $day * DAY_IN_SECONDS );
	$first = $date( 'First Saturday Chai' );
	$last  = $date( 'Last Friday Social' );
	if ( $first[0] !== $w || $first[1] > 7 || $last[0] !== $w || $last[1] + 7 <= $last[2] || $month( $day, 'Saturday First 5K' ) !== $day ) {
		$bad[] = "a first or last weekday of the month, from day $day";
	}
}
require_once ABSPATH . '/src/Ai/Assistant.php';
$tests['failure'] = true;
$kind = static fn( string $message ): string => WbcomDemo\Ai\Assistant::failure( $message )->get_error_code();
if ( array( 'wbcom_demo_ai_shape', 'wbcom_demo_ai_declined', 'wbcom_demo_ai_long', 'wbcom_demo_ai_failed' ) !== array_map( $kind, array( 'Unexpected Anthropic API response: Invalid "stop_reason" key: Invalid stop reason "schema_enforcement_failed".', 'Unexpected Anthropic API response: missing the "content" key', 'Token limit reached', 'cURL error 28' ) ) ) {
	$bad[] = 'what an error of the AI connector means';
}
$tests['no answer'] = true;
$words = static fn( string $message ): string => substr( WbcomDemo\Ai\Assistant::failure( $message )->get_error_message(), 0, 20 );
if ( array( 'The AI service is no', 'The AI service is no', 'Your AI connector is', 'The AI connector did', 'The AI connector did' ) !== array_map( $words, array( 'Overloaded (529) - Overloaded', 'Network error occurred: cURL error 28: Operation timed out', 'Unauthorized (401) - invalid x-api-key', 'Bad Request (400) - Your credit balance is too low', 'Too Many Requests (429) - You exceeded your current quota' ) ) ) {
	$bad[] = 'the next step when the AI gives no answer';
}
// The writer's name is above every post; in the text the AI takes it for somebody else.
$people          = array_column( require ABSPATH . '/content/people.php', 'name' );
$tests['writer'] = true;
foreach ( array( 'content/buddynext.php', 'content/niches/store/buddynext.php' ) as $file ) {
	preg_match_all( "/array\( (\d+), '[a-z-]+', (['\"])(.+?)\\2 \)/", (string) file_get_contents( ABSPATH . '/' . $file ), $posts, PREG_SET_ORDER );
	foreach ( $posts as $p ) {
		if ( isset( $people[ (int) $p[1] ] ) && preg_match( '/\b' . strtok( $people[ (int) $p[1] ], ' ' ) . '\b/', $p[3] ) ) {
			$bad[] = "$file: a post names its own writer: $p[3]";
		}
	}
	$posts || $bad[] = "$file: no posts found";
}
// A member's line reads right with a town, without one, and in any language; a renamed forum or group takes its address from its name.
$tests['bio'] = true;
$person       = array( 'job' => 'Forscherin', 'location' => 'Lisbon, PT', 'note' => 'ökologie und Segeln' );
$bio          = static fn( array $brief ): string => WbcomDemo\Providers\People::bio( $person, $brief );
if ( array( 'Forscherin · Leeds · Ökologie und Segeln', 'Forscherin · Ökologie und Segeln', 'Forscherin based in Lisbon, PT. Into ökologie und Segeln.' ) !== array_map( $bio, array( array( 'city' => 'Leeds' ), array( 'city' => '' ), array( 'style' => 'night' ) ) ) ) {
	$bad[] = 'the line about a sample person';
}
in_array( 'location', $make( 'People' )->ai_skip_keys(), true ) || $bad[] = 'the AI rewrites where a sample person lives';
// A black or navy main button turns white on a photo; a colour that stands out there, or an unknown one, stays.
$tests['photo button'] = true;
if ( array( true, true, false, false, false, false ) !== array_map( array( WbcomDemo\Core\Looks::class, 'lost_on_photo' ), array( '#18181b', '#1e3a8a', '#4338ca', '#0f5fe0', '#be185d', '' ) ) ) {
	$bad[] = 'the main button on a photo';
}
$tests['address'] = true;
$slug             = static fn( string $name ): string => WbcomDemo\Core\Context::named_slug( $name, 'help-and-questions', array( 'Help & Questions' => 'Feedback Requests' ) );
if ( array( sanitize_title( 'Feedback Requests' ), 'help-and-questions' ) !== array( $slug( 'Feedback Requests' ), $slug( 'Help & Questions' ) ) ) {
	$bad[] = 'the address of a renamed forum';
}
// A directory is in the site's own town, with what the AI wrote and nothing of the New York sample.
$tests['directory'] = true;
$nyc   = array(
	'title'      => 'Seoul Garden',
	'type'       => 'restaurant',
	'categories' => array( 'Casual' ),
	'tags'       => array( 'korean' ),
	'features'   => array( 'wifi' ),
	'services'   => array( array( 'Party tray', 85 ) ),
	'content'    => 'Korean barbecue in Queens.',
	'address'    => array( 'city' => 'Queens' ),
	'meta'       => array( 'address' => array( 'city' => 'Queens', 'lat' => 40.7 ), 'phone' => '(718) 555-0100', 'cuisine' => array( 'korean' ), 'price_range' => '$$', 'salary_min' => 9, 'booking_url' => 'https://x.nyc', 'takeout' => true ),
	'reviews'    => array( array( 5, 'Best in NYC', 'Great ribs.' ), array( 4, 'Calm', 'Good for children.' ) ),
);
$three = array( 'listings' => array( 3 => array( 'title' => 'Chai Corner', 'content' => 'Tea and toys.' ) + $nyc, 4 => array( 'title' => 'Amber Fort', 'content' => 'A fort on a hill.' ) + $nyc, 5 => $nyc ) );
$place = array( 'city' => 'Jaipur', 'country' => 'IN', 'timezone' => 'Asia/Kolkata', 'lat' => 26.91, 'lng' => 75.79, 'named' => array( 'listora' => array( 'Amber Fort' ) ), 'renamed' => array( 'Chai Corner', 'Tea and toys.', 'Amber Fort', 'A fort on a hill.', 'Calm', 'Good for children.' ) );
$dir   = $make( 'Listora' )->ai_fit( $three, $place )['listings'];
$point = $dir[3]['meta']['address'] ?? array();
if ( array( 3, 4 ) !== array_keys( $dir ) || array( array( 4, 'Calm', 'Good for children.' ) ) !== $dir[3]['reviews'] || array( 'takeout', 'address' ) !== array_keys( $dir[3]['meta'] ) || $dir[3]['services'] || $dir[3]['tags'] || $dir[3]['address'] || 'restaurant, Casual' !== $dir[3]['filed_as'] || 'Asia/Kolkata' !== $dir[3]['timezone'] ) {
	$bad[] = 'a directory keeps something of the New York sample';
}
if ( 'Jaipur' !== $point['city'] || abs( $point['lat'] - 26.91 ) > 0.021 || abs( $point['lng'] - 75.79 ) > 0.021 || isset( $dir[4]['meta']['address']['lat'] ) ) {
	$bad[] = 'a listing is not in the town, or a place promised by name has a made-up point';
}
$dir = $make( 'Listora' )->ai_fit( $three, array( 'city' => '', 'country' => '', 'lat' => 0.0, 'lng' => 0.0 ) + $place )['listings'][3];
if ( isset( $dir['meta']['address'] ) ) {
	$bad[] = 'a directory without a place has an address';
}
if ( array( 'wifi' ) !== $dir['features'] ) {
	$bad[] = 'an invented listing lost its features';
}
// A place promised by name may be real: none of our facts about it. The kind named first is never outnumbered.
$real = $make( 'Listora' )->ai_fit( $three, $place )['listings'][4];
if ( $real['features'] || array( 'address' ) !== array_keys( $real['meta'] ) ) {
	$bad[] = 'a real place has our sample facts';
}
if ( array( 'place' => 8, 'restaurant' => 8 ) !== WbcomDemo\Ai\Plan::first_leads( array( 'place' => 8, 'hotel' => 0, 'restaurant' => 20 ) ) || array( 'restaurant' => 20, 'hotel' => 4 ) !== WbcomDemo\Ai\Plan::first_leads( array( 'restaurant' => 20, 'hotel' => 4 ) ) || array() !== WbcomDemo\Ai\Plan::first_leads( array() ) ) {
	$bad[] = 'the kind named first is outnumbered';
}
// The AI is told what each listing is filed as.
$filed = array();
( new ReflectionMethod( Pack::class, 'collect' ) )->invokeArgs( null, array( array( array( 'title' => 'Chai Corner', 'filed_as' => 'restaurant, Casual' ) ), array( 'filed_as' ), array(), '', &$filed ) );
if ( array( 'Chai Corner' => array( 'text' => 'Chai Corner', 'photo' => '', 'filed' => 'restaurant, Casual' ) ) !== $filed ) {
	$bad[] = 'the AI does not know what kind of place it names';
}
// Every picture of Listora has words, so the AI can choose it.
$words = require ABSPATH . '/content/pictures.php';
foreach ( (array) glob( ABSPATH . '/../wb-listora/demo/images/*.webp' ) as $file ) {
	isset( $words[ basename( $file ) ] ) || $bad[] = 'no words for the picture ' . basename( $file );
}
echo $bad ? 'FAIL ' . implode( "\nFAIL ", $bad ) . "\n" : count( $tests ) . " AI build checks pass\n";
exit( $bad ? 1 : 0 );
