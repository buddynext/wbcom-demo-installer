<?php
/**
 * Every picture we ship has a credit, and every picture the demos name is shipped: php bin/check-photos.php
 *
 * @package WbcomDemo
 */

// phpcs:disable WordPress -- command line tool, WordPress is not loaded.
$root    = dirname( __DIR__ );
$credits = array_column( json_decode( file_get_contents( "$root/media/CREDITS.json" ), true )['files'], 'license', 'file' );
$content = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/content", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$content .= file_get_contents( $file );
}
$errors = array();
define( 'ABSPATH', $root );
foreach ( array_diff( array_map( 'basename', glob( "$root/media/photos/*" ) ), array_keys( require "$root/content/pictures.php" ) ) as $name ) {
	$errors[] = "content/pictures.php does not say what photos/$name shows";
}
foreach ( glob( "$root/media/{photos,products,avatars,covers}/*", GLOB_BRACE ) as $file ) {
	$name = basename( dirname( $file ) ) . '/' . basename( $file );
	if ( 'cc0' !== ( $credits[ $name ] ?? '' ) ) {
		$errors[] = "$name has no cc0 entry in media/CREDITS.json";
	}
}
foreach ( array_keys( $credits ) as $name ) {
	if ( ! is_file( "$root/media/$name" ) ) {
		$errors[] = "$name is credited but not shipped";
	}
}
preg_match_all( "/'((?:photos\/|products\/)?[a-z0-9-]+\.jpg)'/", $content, $used );
foreach ( array_unique( $used[1] ) as $name ) {
	if ( ! array_filter( array( $name, "photos/$name", "products/$name" ), static fn( $n ) => is_file( "$root/media/$n" ) ) ) {
		$errors[] = "content names $name, which is not in media";
	}
}
// The few Openverse searches of an AI build cover the site's subject; a shop without one searches each product.
define( 'MB_IN_BYTES', 1048576 );
require "$root/src/Ai/Photos.php";
$yoga = \WbcomDemo\Ai\Photos::searches( array( 'rolled yoga mat by door', 'yoga teacher', 'quiet garden path', 'yoga mat studio' ) );
$shop = \WbcomDemo\Ai\Photos::searches( array( 'ceramic mug on shelf', 'linen apron', 'beeswax candle', 'oak board' ) );
if ( 'yoga' !== $yoga[0] || array( 'yoga', 'yoga mat' ) !== array_slice( $yoga[1], 0, 2 ) || count( $yoga[1] ) > 8 || array( '', array( 'ceramic mug', 'linen apron', 'beeswax candle', 'oak board' ) ) !== $shop ) {
	$errors[] = 'Photos::searches() picks the wrong searches';
}
echo $errors ? implode( "\n", $errors ) . "\n" : count( $credits ) . " pictures credited, every named picture shipped\n";
exit( $errors ? 1 : 0 );
