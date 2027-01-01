<?php
/**
 * Home page layouts, fixed here: three per starting point that look clearly different, one for a mixed site. Checked by
 * bin/check-layouts.php. The AI only picks an id; without AI the site's name decides (Core\Layouts::pick()).
 *
 * - hero: 'own' (the main product's first screen: its search, next event or feed beside the words), 'split' (the words
 *   beside a photo) or 'photo' (the words on a photo across the page). Without a fitting photo: 'own', else words only.
 * - steps: how to take part, in three cards. numbers: a row of counts, when there are at least three.
 * - closing: 'photo' or 'band'. footer: 'columns', 'light', 'compact' or 'statement' (Providers\Theme::footer_kind()); a
 *   statement asks people to join on every page, so the pages above it have no closing part.
 * - looks: colour and type sets it goes with (content/looks.php), the first the theme has.
 * - for: what it suits, for the AI. English, like every instruction to it.
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

return array(
	'community'  => array(
		'feed'    => array(
			'hero'    => 'own',
			'closing' => 'photo',
			'footer'  => 'statement',
			'looks'   => array( 'sky+sans' ),
			'for'     => 'an online community whose posts are the attraction',
		),
		'welcome' => array(
			'hero'    => 'photo',
			'steps'   => true,
			'closing' => 'band',
			'footer'  => 'columns',
			'looks'   => array( 'emerald+sans', 'rose+sans' ),
			'for'     => 'a group that meets in person, where newcomers need to feel welcome',
		),
		'network' => array(
			'hero'    => 'split',
			'numbers' => true,
			'closing' => 'band',
			'footer'  => 'columns',
			'looks'   => array( 'ink+system', 'indigo+sans', 'sky+sans' ),
			'for'     => 'a professional network, association or graduates',
		),
	),
	'events'     => array(
		'next'       => array(
			'hero'    => 'own',
			'closing' => 'photo',
			'footer'  => 'columns',
			'looks'   => array( 'sky+sans' ),
			'for'     => 'regular meetups, where the next date matters most',
		),
		'conference' => array(
			'hero'    => 'photo',
			'numbers' => true,
			'closing' => 'band',
			'footer'  => 'columns',
			'looks'   => array( 'night+sans', 'indigo+sans', 'ink+system' ),
			'for'     => 'one big event with a programme, or concerts and nightlife',
		),
		'club'       => array(
			'hero'    => 'split',
			'steps'   => true,
			'closing' => 'photo',
			'footer'  => 'columns',
			'looks'   => array( 'emerald+sans', 'rose+sans' ),
			'for'     => 'a club or studio people join and keep coming back to',
		),
	),
	'learning'   => array(
		'catalog' => array(
			'hero'    => 'own',
			'closing' => 'photo',
			'footer'  => 'light',
			'looks'   => array( 'indigo+editorial', 'sky+sans' ),
			'for'     => 'many courses by several teachers, found by searching',
		),
		'school'  => array(
			'hero'    => 'split',
			'steps'   => true,
			'closing' => 'band',
			'footer'  => 'light',
			'looks'   => array( 'emerald+sans', 'rose+sans' ),
			'for'     => 'one school or teacher guiding beginners',
		),
		'academy' => array(
			'hero'    => 'photo',
			'numbers' => true,
			'closing' => 'band',
			'footer'  => 'light',
			'looks'   => array( 'ink+editorial' ),
			'for'     => 'serious professional training',
		),
	),
	'jobs'       => array(
		'board'    => array(
			'hero'    => 'own',
			'closing' => 'photo',
			'footer'  => 'compact',
			'looks'   => array( 'sky+sans' ),
			'for'     => 'a busy board where people search at once',
		),
		'guild'    => array(
			'hero'    => 'split',
			'numbers' => true,
			'closing' => 'band',
			'footer'  => 'compact',
			'looks'   => array( 'indigo+sans', 'rose+sans' ),
			'for'     => 'one profession that also meets and talks there',
		),
		'employer' => array(
			'hero'    => 'photo',
			'steps'   => true,
			'closing' => 'band',
			'footer'  => 'compact',
			'looks'   => array( 'ink+system' ),
			'for'     => 'local work or one trade, for people new to job sites',
		),
	),
	'directory'  => array(
		'finder' => array(
			'hero'    => 'own',
			'closing' => 'photo',
			'footer'  => 'light',
			'looks'   => array( 'sky+sans' ),
			'for'     => 'finding a place or a professional quickly',
		),
		'guide'  => array(
			'hero'    => 'photo',
			'closing' => 'band',
			'footer'  => 'light',
			'looks'   => array( 'rose+sans', 'emerald+sans' ),
			'for'     => 'food, travel or things to do, browsed for pleasure',
		),
		'local'  => array(
			'hero'    => 'split',
			'steps'   => true,
			'closing' => 'photo',
			'footer'  => 'light',
			'looks'   => array( 'graphite+sans' ),
			'for'     => 'businesses of one town that add their own listing',
		),
	),
	'services'   => array(
		'market' => array(
			'hero'    => 'own',
			'closing' => 'photo',
			'footer'  => 'light',
			'looks'   => array( 'emerald+sans', 'sky+sans' ),
			'for'     => 'many kinds of services found by searching',
		),
		'studio' => array(
			'hero'    => 'split',
			'steps'   => true,
			'closing' => 'band',
			'footer'  => 'light',
			'looks'   => array( 'ink+editorial' ),
			'for'     => 'creative work by a small group',
		),
		'trades' => array(
			'hero'    => 'photo',
			'numbers' => true,
			'closing' => 'band',
			'footer'  => 'light',
			'looks'   => array( 'indigo+sans', 'rose+sans' ),
			'for'     => 'practical help from local people',
		),
	),
	'everything' => array(
		'mixed' => array(
			'hero'    => 'photo',
			'numbers' => true,
			'closing' => 'band',
			'footer'  => 'columns',
			'looks'   => array( 'sky+sans' ),
			'for'     => 'a site with no single subject',
		),
	),
);
