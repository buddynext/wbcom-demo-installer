<?php
/**
 * Layouts: every starting point has three that look different, on every theme: php bin/check-layouts.php
 *
 * @package WbcomDemo
 */

// phpcs:disable -- command line tool, WordPress is not loaded.
define( 'ABSPATH', dirname( __DIR__ ) );
define( 'WBCOM_DEMO_DIR', dirname( __DIR__ ) . '/' );
function __( $s ) {
	return $s;
}
require ABSPATH . '/src/Core/Layouts.php';
use WbcomDemo\Core\Layouts;
$looks  = require ABSPATH . '/content/looks.php';
$errors = array();
foreach ( require ABSPATH . '/content/layouts.php' as $kind => $set ) {
	if ( 'everything' !== $kind && count( $set ) !== 3 ) {
		$errors[] = "$kind has " . count( $set ) . ' layouts, not 3';
	}
	$heroes = array_column( $set, 'hero' );
	if ( $heroes !== array_unique( $heroes ) ) {
		$errors[] = "$kind has two layouts with one hero";
	}
	foreach ( array( 'reign', 'bx', 'bxp' ) as $theme ) {
		$worn = array();
		foreach ( $set as $id => $l ) {
			$has = array_filter( $l['looks'], static fn( $x ) => isset( $looks['colours'][ explode( '+', $x )[0] ][ $theme ], $looks['type'][ explode( '+', $x )[1] ] ) );
			if ( ! $has ) {
				$errors[] = "$kind/$id has no colours on $theme";
				continue;
			}
			$worn[ $id ] = explode( '+', current( $has ) )[0];
		}
		if ( $worn !== array_unique( $worn ) ) {
			$errors[] = "$kind: two layouts with the same colours on $theme: " . json_encode( $worn );
		}
	}
	foreach ( $set as $id => $l ) {
		if ( array_diff( $l['looks'], array_merge( ...array_values( $looks['sets'] ) ) ) ) {
			$errors[] = "$kind/$id names a look no starting point offers";
		}
		if ( ! in_array( $l['hero'], array( 'own', 'split', 'photo' ), true ) || ! in_array( $l['closing'], array( 'photo', 'band' ), true ) || ! in_array( $l['footer'], array( 'dark', 'light' ), true ) || '' === $l['for'] ) {
			$errors[] = "$kind/$id has an unknown or missing part";
		}
	}
	if ( ! is_readable( dirname( __DIR__ ) . "/media/brand/marks/$kind.png" ) ) {
		$errors[] = "$kind has no placeholder logo in media/brand/marks";
	}
	$got = array();
	for ( $i = 0; $i < 60; $i++ ) {
		$got[ Layouts::pick( '', $kind, "Site $i" ) ] = true;
	}
	if ( count( $got ) !== count( $set ) || Layouts::pick( '', $kind, 'Elm' ) !== Layouts::pick( 'jobs/none', $kind, 'Elm' ) ) {
		$errors[] = "$kind: a name does not reach every layout, or not always the same one";
	}
}
echo $errors ? implode( "\n", $errors ) . "\n" : count( Layouts::all() ) . " layouts, each starting point's look different on every theme\n";
exit( $errors ? 1 : 0 );
