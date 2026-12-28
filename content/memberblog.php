<?php
/**
 * WB Member Blog: words for the home page and the "Try the demo" page. The posts are the plugin's own demo.
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

return array(
	'home'  => array(
		'posts' => array( 'Written by members', 'Stories, tips and news from the people here.' ),
	),
	// "Try the demo" page: text only; the provider adds the links (Provider::guide()).
	'guide' => array(
		'name'       => 'WB Member Blog',
		'tab'        => 'Blog',
		'roles'      => array(
			'writer' => array( 'Writer', array( 'Posts live on the blog', 'Comments from readers', 'A page to write the next one' ) ),
		),
		'member'     => array(
			'read'  => array( 'book', 'Read a member\'s post', 'A post with a photo, its topic and comments.', 'Read the post' ),
			'write' => array( 'plus', 'Write a post', 'Add a title, text and a picture without opening wp-admin.', 'Write a post' ),
		),
		'owner'      => array(
			'review'   => array( 'list', 'Review new posts', 'Posts that wait for your yes before they go live.', 'Open the queue' ),
			'settings' => array( 'settings', 'Choose who can write', 'Pick the roles, and whether posts go live at once or after review.', 'Open Member Blog' ),
		),
		'highlights' => array(
			array( 'book', 'Members write', 'A blog written by the community, with topics, photos and comments.' ),
			array( 'check', 'You approve', 'Hold posts for review, or let trusted roles publish at once.' ),
		),
	),
);
