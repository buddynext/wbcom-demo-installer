<?php
/**
 * Looks: a colour set and a type set a demo wears, offered on Reign. Checked by bin/check-looks.php
 * (every colour set names a Reign palette, and its text, button label and links read at 4.5:1).
 *
 * - colours: id => label and the Reign palette it applies (Customize > Color Options > Color Palette).
 * - type: id => label and the theme.json font family slugs for body and headings; the fonts ship with Reign,
 *   so no outside font service is asked for them.
 * - sets: starting point (gallery demo id, else recipe id) => looks offered, "colour+type", the first is the default: the one that sits with the product's logo.
 *
 * Not offered: Reign's ectoplasm (three hues, button 2.2:1), sunrise (main colour 1.9:1) and coffee
 * (button 1.3 to 1.7:1) palettes.
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

return array(
	'colours' => array(
		'sky'      => array(
			'label' => __( 'Sky', 'wbcom-demo-installer' ),
			'reign' => 'reign_clean',
		),
		'emerald'  => array(
			'label' => __( 'Emerald', 'wbcom-demo-installer' ),
			'reign' => 'reign_emerald',
		),
		'indigo'   => array(
			'label' => __( 'Indigo', 'wbcom-demo-installer' ),
			'reign' => 'reign_indigo',
		),
		'ink'      => array(
			'label' => __( 'Ink', 'wbcom-demo-installer' ),
			'reign' => 'reign_minimal',
		),
		'rose'     => array(
			'label' => __( 'Rose', 'wbcom-demo-installer' ),
			'reign' => 'reign_dating',
		),
		'graphite' => array(
			'label' => __( 'Graphite', 'wbcom-demo-installer' ),
			'reign' => 'reign_default',
		),
		'night'    => array(
			'label' => __( 'Night', 'wbcom-demo-installer' ),
			'reign' => 'reign_dark',
		),
	),
	'type'    => array(
		'sans'      => array(
			'label'   => __( 'Clean sans', 'wbcom-demo-installer' ),
			'body'    => 'inter',
			'heading' => 'inter',
		),
		'system'    => array(
			'label'   => __( 'Device fonts', 'wbcom-demo-installer' ),
			'body'    => 'system',
			'heading' => 'system',
		),
		'editorial' => array(
			'label'   => __( 'Editorial serif headings', 'wbcom-demo-installer' ),
			'body'    => 'inter',
			'heading' => 'source-serif-4',
		),
	),
	'sets'    => array(
		'community' => array( 'sky+sans', 'emerald+sans', 'night+sans' ),
		'learning'  => array( 'indigo+editorial', 'sky+sans', 'ink+editorial' ),
		'events'    => array( 'emerald+sans', 'rose+sans', 'night+sans' ),
		'jobs'      => array( 'sky+sans', 'indigo+sans', 'ink+system' ),
		'directory' => array( 'rose+sans', 'emerald+sans', 'night+sans' ),
		'services'  => array( 'emerald+sans', 'indigo+sans', 'ink+editorial' ),
		'shop'      => array( 'ink+editorial', 'emerald+sans', 'graphite+sans' ),
	),
);
