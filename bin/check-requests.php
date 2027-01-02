<?php
/**
 * What owners type, as the AI would read it, against what we ask and plan: php bin/check-requests.php
 * The saved answers stand in for the AI; tests/requests.php says what each request must lead to.
 *
 * @package WbcomDemo
 */

// phpcs:disable -- command line tool, WordPress is not loaded.
namespace {
	define( 'ABSPATH', dirname( __DIR__ ) );
	define( 'WBCOM_DEMO_DIR', dirname( __DIR__ ) . '/' );
	function __( $s ) {
		return $s;
	}
	function apply_filters( $hook, $value ) {
		return $value;
	}
	function sanitize_text_field( $s ) {
		return trim( strip_tags( $s ) );
	}
}
namespace WbcomDemo\Core {
	class Registry {
		public static function get( $id ) {
			return null;
		}
	}
}
namespace WbcomDemo\Ai {
	class Ideas {
		public static function products(): array {
			return array_fill_keys( array( 'buddynext', 'mediaverse', 'jetonomy', 'learnomy', 'eventonomy', 'careerboard', 'listora', 'sellservices', 'mediashield', 'gamification', 'memberblog', 'roadmap', 'pages' ), array( 'summary' => '' ) );
		}
	}
}
namespace {
	require ABSPATH . '/src/Core/Recipes.php';
	require ABSPATH . '/src/Ai/Understand.php';
	use WbcomDemo\Ai\Understand;

	$base = array( 'site' => 'a site', 'parts' => array(), 'order_clear' => true, 'specific' => true, 'closed_group' => false, 'access' => 'open', 'access_clear' => false, 'place' => 'unknown', 'city' => '', 'cannot' => array(), 'elsewhere' => array(), 'refuse' => false, 'readable' => true );
	$bad  = array();
	$n    = 0;
	foreach ( require ABSPATH . '/tests/requests.php' as $request => $case ) {
		++$n;
		$u   = Understand::check( array_merge( $base, $case['ai'] ) );
		$got = array(
			'recipe' => Understand::recipe( $u['parts'] ),
			'asks'   => array_column( Understand::questions( $u ), 'id' ),
		);
		foreach ( $case['answers'] ?? array() ? array( 1 ) : array() as $unused ) {
			$u                       = Understand::answer( $u, $case['answers'] );
			$got['recipe']           = Understand::recipe( $u['parts'] );
			$got['asks_after']       = array_column( Understand::questions( $u ), 'id' );
		}
		$got += array( 'site' => $u['site'], 'subject' => $u['subject'], 'parts' => $u['parts'], 'access' => $u['access'], 'city' => $u['city'], 'place' => $u['place'], 'later' => $u['later'], 'notes' => count( Understand::lines( $u )['notes'] ), 'stop' => $u['refuse'] || ! $u['readable'] );
		foreach ( $case['want'] as $key => $value ) {
			if ( $got[ $key ] !== $value ) {
				$bad[] = "\"$request\": $key is " . json_encode( $got[ $key ] ) . ', not ' . json_encode( $value );
			}
		}
		if ( count( $got['asks'] ) > 3 ) {
			$bad[] = "\"$request\": more than three questions";
		}
		// What the wizard sends back is checked again: nothing changes on the second pass.
		if ( Understand::check( $u ) !== $u ) {
			$bad[] = "\"$request\": a second check changes it";
		}
	}
	echo $bad ? 'FAIL ' . implode( "\nFAIL ", $bad ) . "\n" : "$n requests lead to the right questions and plan\n";
	exit( $bad ? 1 : 0 );
}
