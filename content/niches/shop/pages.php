<?php
/**
 * About, account, FAQ and blog for a store with no community: the keys of content/pages.php it replaces.
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

return array(
	'about'      => array(
		'title'  => 'About us',
		'image'  => 'photos/creative-studio-portrait.jpg',
		'intro'  => 'We are a small store for everyday things made to last. We pick every product ourselves, write honest descriptions and answer every question a customer sends.',
		'values' => array(
			array( 'Made to last', 'We stock things we would use every day for years, and we say what each one is made of.' ),
			array( 'Honest descriptions', 'Real photos, real sizes and the reviews customers leave, good or not.' ),
			array( 'People, not tickets', 'A person reads every message and answers within a working day.' ),
		),
		'quote'  => array( 'The mug I bought three winters ago still goes camping with me every month.', 2 ),
	),
	'join'       => array(
		'title'   => 'Create your account',
		'image'   => 'photos/cafe-friends.jpg',
		'intro'   => 'An account keeps your addresses, your orders and your reviews in one place. It is free and takes a minute.',
		'steps'   => array(
			array( 'Create your account', 'Your email and a password. Nothing else is needed.' ),
			array( 'Save your address', 'Checkout fills it in for you next time.' ),
			array( 'Follow your orders', 'See where each order is and download your receipts.' ),
		),
		'button'  => 'Create your account',
		'closing' => 'One account for every order.',
	),
	'faq'        => array(
		'title' => 'Questions and answers',
		'menu'  => 'FAQ',
		'intro' => 'The questions customers ask most. Cannot find yours? Write to us and a person will answer within a working day.',
		'items' => array(
			array( 'How long does delivery take?', 'Orders leave within two working days. Most arrive three to five days after that.' ),
			array( 'Can I return something?', 'Yes, within 30 days, unused and in its packaging. We refund the price as soon as it arrives back.' ),
			array( 'Do I need an account to order?', 'No. An account only saves your address and keeps your orders in one place.' ),
			array( 'Is the sale price for everyone?', 'Yes. A sale price shows on the product and applies to every customer until the date it ends.' ),
			array( 'Which payment methods do you take?', 'The checkout page shows every payment method this store takes, before you place your order.' ),
			array( 'Can I change my order?', 'Write to us the same day and we will change it before it leaves.' ),
		),
	),
	'blog'       => array(
		'title' => 'Blog',
		'intro' => 'Care guides, the stories behind what we stock and news about what is coming next.',
	),
	'categories' => array(
		'news'    => array( 'Store news', 'photos/abstract-light.jpg' ),
		'guides'  => array( 'Care guides', 'photos/open-books.jpg' ),
		'stories' => array( 'Behind the products', 'photos/matcha-latte.jpg' ),
	),
	'posts'      => array(
		array(
			'author'   => 0,
			'category' => 'news',
			'title'    => 'New this season: homewares for slow mornings',
			'image'    => 'photos/matcha-latte.jpg',
			'excerpt'  => 'Mugs, a linen apron and a pour-over set: what we added to the shop this season and why.',
			'body'     => array(
				array( '', 'We tried a lot of kitchen things this season and kept only a few. Here is what made it into the shop.' ),
				array( 'The enamel mug', 'It goes from the stove to the campfire to the dishwasher, and it is still the one we reach for first.' ),
				array( 'A linen apron', 'Washed linen, two pockets and long ties. It softens with every wash.' ),
			),
		),
		array(
			'author'   => 0,
			'category' => 'guides',
			'title'    => 'Three small habits for better coffee at home',
			'image'    => 'photos/coffee-and-friends.jpg',
			'excerpt'  => 'Fresh beans, a warm mug and a clean brewer: three habits that make a bigger difference than a new machine.',
			'body'     => array(
				array( '', 'You do not need a new machine for a better cup. Most of the difference comes from what you do before you pour.' ),
				array( 'Buy less, more often', 'Beans taste best in the first few weeks after roasting. A small bag every fortnight beats a big one that goes stale.' ),
				array( 'Warm the mug first', 'Fill it with hot water while the coffee brews. An enamel mug warms up in seconds and keeps the first half hot.' ),
				array( 'Rinse the brewer every time', 'Old coffee oil turns bitter overnight. Hot water and a soft cloth are enough.' ),
			),
		),
		array(
			'author'   => 0,
			'category' => 'stories',
			'title'    => 'Where our field guide comes from',
			'image'    => 'photos/misty-coniferous-forest-on-a-slope.jpg',
			'excerpt'  => 'Two years of weekend walks became a pocket book. The story of how it was written and printed.',
			'body'     => array(
				array( '', 'The field guide started as notes on a phone during weekend walks. Two years later it is a book you can carry in a pocket.' ),
				array( 'Printed nearby', 'A small printer an hour away made the first run, on paper that survives the rain.' ),
			),
		),
		array(
			'author'   => 0,
			'category' => 'news',
			'title'    => 'Free returns, now for 30 days',
			'image'    => 'photos/abstract-light.jpg',
			'excerpt'  => 'You now have 30 days to change your mind, and returns are free inside the country.',
			'body'     => array(
				array( '', 'We doubled the return window. If something is not right, send it back within 30 days and we refund the price.' ),
			),
		),
	),
);
