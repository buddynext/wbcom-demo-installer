<?php
/**
 * The step engine: builds and finishes run one small step per call, from the wizard or WP-CLI.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

use WbcomDemo\Providers\People;

defined( 'ABSPATH' ) || exit;

/**
 * Build and Finish.
 *
 * The wizard calls step() repeatedly over REST; WP-CLI calls it in a loop. All state lives in
 * the State option, so closing the browser mid-way loses nothing: the next call resumes.
 */
final class Engine {

	/**
	 * Queue step that applies a provider's settings().
	 */
	private const SETTINGS_STEP = '__settings';

	private const LOCK = 'wbcom_demo_lock';

	/**
	 * Queue step prefix that writes one chunk of a provider's text with AI ("__ai:0").
	 */
	private const AI_STEP = '__ai:';

	/**
	 * Queue step that fetches open-source photos for the text the AI wrote (Ai\Photos), a few per request.
	 */
	private const PHOTO_STEP = '__photos';

	/**
	 * The brief kept in the state, plain text only.
	 *
	 * @param array<string,mixed> $raw Idea and description from the wizard or WP-CLI.
	 * @return array<string,mixed>
	 */
	private static function brief( array $raw ): array {
		$text  = static fn( $v, int $max ): string => mb_substr( trim( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ) ), 0, $max );
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$all   = 'en_US' === get_locale() ? array() : wp_get_available_translations();
		$named = array();
		foreach ( array_slice( (array) ( $raw['named'] ?? array() ), 0, 10, true ) as $id => $names ) {
			$named[ sanitize_key( (string) $id ) ] = array_values( array_filter( array_map( static fn( $n ) => $text( $n, 50 ), array_slice( (array) $names, 0, 6 ) ) ) );
		}
		$when = array();
		foreach ( array_slice( (array) ( $raw['when'] ?? array() ), 0, 6, true ) as $name => $facts ) {
			$when[ $text( $name, 50 ) ] = $text( $facts, 40 );
		}
		return array(
			'description' => $text( $raw['description'] ?? '', 600 ),
			'name'        => $text( $raw['name'] ?? '', 60 ),
			'tagline'     => $text( $raw['tagline'] ?? '', 120 ),
			'audience'    => $text( $raw['audience'] ?? '', 160 ),
			'tone'        => $text( $raw['tone'] ?? '', 60 ),
			'highlights'  => array_slice( array_filter( array_map( static fn( $h ) => $text( $h, 120 ), (array) ( $raw['highlights'] ?? array() ) ) ), 0, 6 ),
			'named'       => $named, // Items the idea promised by name, by product.
			'when'        => $when, // When and where a promised event happens, by its name (Ideas::schema()).
			'parts'       => array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) ( $raw['parts'] ?? array() ), 'is_string' ) ), static fn( string $id ): bool => null !== Registry::get( $id ) ) ), // What the owner asked for, in their order.
			'language'    => (string) ( $all[ get_locale() ]['english_name'] ?? 'English' ),
			// Where photos come from: the installer's own library unless the owner chose an open image source.
			'photos'      => \WbcomDemo\Ai\Photos::source( (string) ( $raw['photos'] ?? '' ) ),
		) + \WbcomDemo\Ai\Plan::clean( $raw ); // Checked again: the wizard sends the plan back.
	}

	/**
	 * Signs that people already use this site: members other than the admin and sample people, blog posts
	 * beyond "Hello world!", comments. The installer is made for a fresh demonstration site, so a build here
	 * needs the admin's explicit consent.
	 *
	 * @return string[] Readable findings, empty for a fresh site.
	 */
	public static function live_signals(): array {
		$found  = array();
		$sample = ( new \WP_User_Query(
			array(
				'meta_key' => People::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one count, wizard only.
			'fields'       => 'ID',
			'number'       => 1,
			'count_total'  => true,
			)
		) )->get_total();
		$others = (int) count_users()['total_users'] - (int) $sample - 1;
		if ( $others > 0 ) {
			/* translators: %d: number of members. */
			$found[] = sprintf( _n( '%d other member', '%d other members', $others, 'wbcom-demo-installer' ), $others );
		}
		// A fresh install has "Hello world!" (post 1) and its comment (comment 1): discount them only while they exist.
		$hello = get_post( 1 );
		$posts = (int) wp_count_posts( 'post' )->publish - ( $hello && 'post' === $hello->post_type && 'publish' === $hello->post_status ? 1 : 0 );
		if ( $posts > 0 ) {
			/* translators: %d: number of blog posts. */
			$found[] = sprintf( _n( '%d blog post', '%d blog posts', $posts, 'wbcom-demo-installer' ), $posts );
		}
		$first    = get_comment( 1 );
		$comments = (int) wp_count_comments()->approved - ( $first && '1' === (string) $first->comment_approved ? 1 : 0 );
		if ( $comments > 0 ) {
			/* translators: %d: number of comments. */
			$found[] = sprintf( _n( '%d comment', '%d comments', $comments, 'wbcom-demo-installer' ), $comments );
		}
		return $found;
	}

	/**
	 * What the site looks like now (wizard site check).
	 *
	 * @return array<string,mixed>
	 */
	public static function site(): array {
		$theme    = wp_get_theme();
		$products = array();
		foreach ( Registry::all() as $id => $p ) {
			// A provider with nothing to build (guide only, e.g. Woo Sell Services) is not offered in the wizard.
			if ( in_array( $id, array( 'people', 'theme' ), true ) || ! $p->available() || ! $p->build_plan() ) {
				continue;
			}
			$products[] = array(
				'id'        => $id,
				'label'     => $p->label(),
				'version'   => $p->version(),
				'supported' => $p->supported(),
				'summary'   => $p->summary(),
				'pro'       => $p->pro_label(),
				'icon'      => $p->icon(),
				'plan'      => $p->build_plan(),
			);
		}
		$users          = count_users();
		$posts          = (int) wp_count_posts( 'post' )->publish + (int) wp_count_posts( 'page' )->publish;
		$theme_provider = Registry::get( 'theme' );
		$links          = array();
		$manage         = array();
		$state          = new State();
		foreach ( Registry::all() as $id => $p ) {
			if ( ! in_array( $id, (array) $state->get( 'include' ), true ) || ! $p->available() ) {
				continue;
			}
			// Where the owner manages it: the first owner step of its guide (its own admin screen).
			$owner = (array) ( $p->guide()['owner'] ?? array() );
			$first = reset( $owner );
			if ( is_array( $first ) && ! empty( $first['url'] ) ) {
				$manage[] = array(
					'title' => $p->label(),
					'url'   => (string) $first['url'],
				);
			}
			foreach ( $p->menu_items() as $item ) {
				$url = ! empty( $item['page_id'] ) ? get_permalink( (int) $item['page_id'] ) : ( $item['url'] ?? '' );
				if ( $url ) {
					$links[] = array(
						'title' => $item['title'],
						'url'   => $url,
					);
				}
			}
		}
		$guide = get_posts(
			array(
				'post_type'   => 'page',
				'meta_key'    => '_wbcom_demo_guide', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One page, for an administrator.
				'numberposts' => 1,
			)
		);
		return array(
			'guide'       => $guide ? array(
				'title' => get_the_title( $guide[0] ),
				'url'   => get_permalink( $guide[0] ),
			) : null,
			'links'       => $links,
			'manage'      => $manage,
			'theme'       => array(
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'adapter' => $theme_provider ? $theme_provider->label() : '',
				'family'  => \WbcomDemo\Providers\Theme::theme_family(),
			),
			'products'    => $products,
			'recipes'     => Recipes::available(),
			'users'       => (int) $users['total_users'] - count( (array) ( new State() )->get( 'people' ) ),
			'posts'       => $posts,
			'leftovers'   => self::other_demos(),
			'live'        => State::IDLE === $state->get( 'status' ) ? self::live_signals() : array(),
			'people'      => count( People::roster() ),
			'catalog'     => Installer::overview(),
			// The Starting point gallery: demos for the active theme and what each needs.
			'demos'       => Demos::overview(),
			'memory'      => self::memory(),
			// Plain permalinks: community, forum and event pages have no address of their own.
			'plain_links' => '' === (string) get_option( 'permalink_structure' ),
			'uploads'     => self::uploads_problem(),
			'ai'          => \WbcomDemo\Ai\Assistant::overview(),
			'photos'      => \WbcomDemo\Ai\Photos::sources(),
			'photo_def'   => \WbcomDemo\Ai\Photos::default(),
			// Looks by starting point (default first) and each look's name and swatch colours.
			'looks'       => array(
				'all'  => Looks::all(),
				'sets' => array_map( array( Looks::class, 'offered' ), array_combine( array_keys( Looks::data()['sets'] ), array_keys( Looks::data()['sets'] ) ) ),
			),
			// What each amount in an AI idea counts, by product and kind ("Earned points"), for its plan card.
			'kinds'       => array_map( static fn( array $p ): array => array_map( static fn( array $k ): string => $k['label'], $p['kinds'] ), \WbcomDemo\Ai\Plan::products() ),
			// Names of every starting point, also those whose product is not installed yet (AI ideas name them).
			'all_recipes' => array_map(
				static fn( array $r ): array => array(
					'name'  => $r['name'],
					'desc'  => $r['desc'],
					'needs' => $r['needs'],
				),
				Recipes::all()
			),
			'identity'    => array(
				'name'    => (string) get_option( 'blogname' ),
				'tagline' => (string) get_option( 'blogdescription' ),
			),
		);
	}

	/**
	 * What a build of these products would create, by the build's own plan. Every build makes the sample people first.
	 *
	 * @param string[] $ids Product ids.
	 * @return array<int,array<string,mixed>> The sample people, then the products of site(), with their plan.
	 */
	public static function preview( array $ids ): array {
		$products = array_values( array_filter( self::site()['products'], static fn( array $p ): bool => in_array( $p['id'], $ids, true ) ) );
		$people   = Registry::get( 'people' );
		if ( $products && $people ) {
			array_unshift(
				$products,
				array(
					'id'    => 'people',
					'label' => $people->label(),
					'plan'  => $people->build_plan(),
				)
			);
		}
		return $products;
	}

	/**
	 * PHP memory for the build. The wizard runs each step over REST, so this request's limit is the one the steps
	 * get. With all products active WordPress itself needs about 165 MB before a step starts (card 10487106723),
	 * so under 256 MB a step can stop the request.
	 *
	 * @return array{limit:int,used:int,low:bool}
	 */
	public static function memory(): array {
		$limit = (int) wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 && false !== get_cfg_var( 'memory_limit' ) ) {
			// Some WP-CLI launches lift the runtime limit to -1 while PHP's own setting stays lower: report that one.
			$limit = (int) wp_convert_hr_to_bytes( (string) get_cfg_var( 'memory_limit' ) );
		}
		return array(
			'limit' => $limit,
			'used'  => (int) memory_get_peak_usage(),
			'low'   => $limit > 0 && $limit < 256 * MB_IN_BYTES,
		);
	}

	/**
	 * Why pictures cannot be saved on this site, with what to do about it; empty when they can. Every demo adds some.
	 */
	public static function uploads_problem(): string {
		$dir = wp_upload_dir();
		if ( empty( $dir['error'] ) && wp_is_writable( $dir['basedir'] ) && wp_is_writable( $dir['path'] ) ) {
			return '';
		}
		$path = empty( $dir['error'] ) && wp_is_writable( $dir['basedir'] ) ? $dir['path'] : $dir['basedir'];
		/* translators: %s: folder, e.g. "wp-content/uploads". */
		return sprintf( __( 'The folder %s is not writable, so the demo would have no pictures. Ask your host to make it writable for WordPress (usually permission 755, owned by the web server), then reload this page.', 'wbcom-demo-installer' ), str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $path ) ) );
	}

	/**
	 * Demo data left by a product's own demo tool (they would mix with ours).
	 *
	 * @return string[]
	 */
	private static function other_demos(): array {
		$found = array();
		$map   = array(
			'bn_demo_manifest'             => 'BuddyNext',
			'jetonomy_demo_data'           => 'Jetonomy',
			'learnomy_demo_data'           => 'Learnomy',
			'wcb_sample_data_ids'          => 'WP Career Board',
			'wb_listora_pro_demo_manifest' => 'WB Listora Pro',
			'learnomy_pro_demo_manifest'   => 'Learnomy Pro',
		);
		foreach ( $map as $option => $label ) {
			if ( get_option( $option ) ) {
				$found[] = $label;
			}
		}
		return (array) apply_filters( 'wbcom_demo_other_demos', $found );
	}

	/**
	 * Start a build.
	 *
	 * @param string              $recipe  Recipe id.
	 * @param string[]            $products Provider ids.
	 * @param string              $look    'demo' to set home page, menu and logo; 'keep' to leave them.
	 * @param bool                $consent The admin confirmed a build on a site that already has members or content.
	 * @param string              $name    Site name typed on Review; empty takes the demo's brand, or keeps the current one.
	 * @param string              $tagline Tagline typed on Review; empty the same.
	 * @param array<string,mixed> $brief The AI idea the owner picked (description, name, tagline, audience,
	 *                          tone, highlights); empty builds with the curated text.
	 * @param string              $demo    Gallery demo id it was chosen from; empty when none.
	 * @return array<string,mixed>|\WP_Error Status.
	 */
	public static function start_build( string $recipe, array $products, string $look, bool $consent = false, string $name = '', string $tagline = '', array $brief = array(), string $demo = '' ) {
		$state = new State();
		if ( State::IDLE !== $state->get( 'status' ) ) {
			return new \WP_Error( 'wbcom_demo_exists', __( 'A demo is already on this site. Finish it before building another.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
		}
		$live = self::live_signals();
		if ( $live && ! $consent ) {
			return new \WP_Error(
				'wbcom_demo_live_site',
				/* translators: %s: what the site already has, e.g. "3 other members, 12 blog posts". */
				sprintf( __( 'This site already has %s. The demo is made for a fresh site; confirm that you want sample content added here.', 'wbcom-demo-installer' ), implode( ', ', $live ) ),
				array( 'status' => 409 )
			);
		}
		$uploads = self::uploads_problem();
		if ( '' !== $uploads ) {
			return new \WP_Error( 'wbcom_demo_uploads', $uploads, array( 'status' => 409 ) );
		}
		if ( ! isset( Recipes::available()[ $recipe ] ) ) {
			return new \WP_Error( 'wbcom_demo_recipe', __( 'Choose one of the starting points shown on this site.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		$choosable = Registry::choosable();
		$products  = array_values( array_filter( $products, static fn( $id ) => isset( $choosable[ $id ] ) && $choosable[ $id ]->supported() ) );
		if ( ! $products ) {
			return new \WP_Error( 'wbcom_demo_nothing', __( 'Choose at least one product.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		// The owner's answer, kept apart from the AI's brief: it holds whether or not the AI can still be reached.
		$access = 'members' === ( $brief['access'] ?? '' ) ? 'members' : '';
		if ( '' !== $access && ! in_array( 'buddynext', $products, true ) ) {
			return new \WP_Error( 'wbcom_demo_access', __( 'A members-only site needs BuddyNext, which closes the pages to visitors. Add BuddyNext, or choose a site anyone can look around.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		$demo = Demos::builds( $demo, $products ) ? $demo : '';
		$state->set( 'status', State::BUILDING )
			->set( 'access', $access )
			->set( 'build_id', wp_generate_uuid4() )
			->set( 'recipe', sanitize_key( $recipe ) )
			->set( 'include', $products )
			->set( 'demo', (string) ( Demos::all()[ $demo ]['name'] ?? '' ) ) // The gallery demo it was built from, for the ready screen.
			->set( 'demo_id', isset( Demos::all()[ $demo ] ) ? $demo : '' )
			->set( 'niche', sanitize_key( (string) ( Demos::all()[ $demo ]['niche'] ?? '' ) ) ) // Whose sample content (content/niches).
			->set( 'lead', Demos::lead( $demo ) ) // Whose hero opens the home page.
			->set( 'look', 'keep' === $look ? 'keep' : 'demo' )
			->set( 'errors', array() )
			->set( 'warnings', array() )
			->set( 'reused', array() )
			->set( 'notes', array() )
			->set( 'fresh_site', (string) get_option( 'fresh_site', '0' ) )
			->set( 'started_at', current_time( 'mysql', true ) )
			->set( 'failed', array() )
			->set( 'people', array() )
			->set( 'refs', array() )
			->save();
		// Providers read their content (the niche's, if the demo has one) from the saved state: drop what they read
		// before, or a WP-CLI build would keep the base set for the whole run.
		foreach ( Registry::all() as $p ) {
			$p->forget_content();
		}

		// The name and tagline, through the snapshot so Remove everything puts the old ones back: the owner's own, or
		// those of the demo's brand. The brand's logo goes only with the brand's name.
		$name    = trim( sanitize_text_field( $name ) );
		$tagline = trim( sanitize_text_field( $tagline ) );
		$brand   = 'keep' === $look ? array() : Demos::brand( (string) $state->get( 'demo_id' ) );
		$name    = '' === $name ? ( $brand['name'] ?? '' ) : $name;
		$tagline = '' === $tagline ? ( $brand['tagline'] ?? '' ) : $tagline;
		$state->set( 'brand', $brand && $brand['name'] === $name ? $brand['slug'] : '' );
		// A name or tagline that came with the demo or the AI idea, not the owner's own: Start my real site puts the old one back.
		$borrowed = array();
		foreach ( array(
			'blogname'        => array( 'name', $name ),
			'blogdescription' => array( 'tagline', $tagline ),
		) as $option => list( $part, $used ) ) {
			if ( '' !== $used && in_array( $used, array( $brand[ $part ] ?? '', trim( sanitize_text_field( (string) ( $brief[ $part ] ?? '' ) ) ) ), true ) ) {
				$borrowed[] = $option;
			}
		}
		$state->set( 'borrowed', $borrowed );
		if ( '' !== $name && get_option( 'blogname' ) !== $name ) {
			Snapshot::write( 'blogname', $name );
			$state->set( 'own_name', true ); // Other products' copies of the site title follow it (Sell Services).
		}
		if ( '' !== $tagline && get_option( 'blogdescription' ) !== $tagline ) {
			Snapshot::write( 'blogdescription', $tagline );
		}
		// The look comes with or without AI: the one the owner or the idea picked, else the starting point's default.
		// A gallery demo keeps the page it is known for; any other site gets one of its starting point's layouts.
		$layout = '' === $demo ? Layouts::pick( (string) ( $brief['layout'] ?? '' ), $recipe, '' !== $name ? $name : (string) get_option( 'blogname' ) ) : '';
		$style  = (string) ( $brief['style'] ?? '' );
		$state->set( 'layout', $layout );
		$state->set( 'style', 'demo' === $look ? Looks::pick( '' !== $style ? $style : Layouts::look( $layout ), '' !== $demo ? $demo : $recipe ) : '' );
		unset( $brief['style'] );
		$brief = $brief && \WbcomDemo\Ai\Assistant::available() ? self::brief( $brief ) : array();
		$state->set( 'brief', $brief )->set( 'ai_maps', array() );
		if ( '' !== ( $brief['timezone'] ?? '' ) && ! get_option( 'timezone_string' ) && ! (float) get_option( 'gmt_offset' ) ) {
			// Still WordPress's default: the site keeps the time of its place, or an evening event is on the next day in the calendar.
			Snapshot::write( 'timezone_string', $brief['timezone'] );
		}
		if ( '' !== $access ) {
			Snapshot::write( 'buddynext_private_community', 1, true ); // BuddyNext closes every product's pages to guests. A product setting: it goes back last, once the content is gone.
		}
		$ctx   = new Context( $state );
		$queue = array();
		if ( $brief ) {
			// The text is written first, so every content step already reads it.
			foreach ( Registry::all() as $id => $p ) {
				// A product that seeds itself writes its own demo from the brief; only our home section is rewritten here (Pack::texts).
				if ( ( 'people' === $id || in_array( $id, $products, true ) ) && $p->available() ) {
					for ( $n = 0, $chunks = \WbcomDemo\Ai\Pack::chunks( $id ); $n < $chunks; $n++ ) {
						$queue[] = array( $id, self::AI_STEP . $n );
					}
				}
			}
			if ( '' !== $brief['photos'] ) {
				// After the text (which names each photo's search words), before any content uses a photo.
				$queue[] = array( 'people', self::PHOTO_STEP );
				$state->set( 'photo_queries', array() )->set( 'photo_map', array() )->set( 'photo_tried', array() )->set( 'photo_pool', array() )->set( 'photo_asked', 0 )->set( 'photo_limit', false );
			}
		}
		foreach ( Registry::all() as $id => $p ) {
			if ( 'people' !== $id && 'theme' !== $id && ! in_array( $id, $products, true ) ) {
				continue;
			}
			if ( 'theme' === $id && 'keep' === $state->get( 'look' ) ) {
				continue;
			}
			if ( $p->available() && ( $p->settings() || $p->activation_redirects() ) ) {
				$queue[] = array( $id, self::SETTINGS_STEP );
			}
			foreach ( $p->build_steps( $ctx ) as $step ) {
				$queue[] = array( $id, $step );
			}
		}
		// Members share the products' new items on the feed, once they all exist.
		if ( in_array( 'buddynext', $products, true ) ) {
			$queue[] = array( 'buddynext', 'shares' );
		}
		// Product pages without a sidebar, also when the owner keeps their own home page and menu.
		$queue[] = array( 'theme', 'pages' );
		$state->set( 'queue', $queue )->set( 'total', count( $queue ) )->set( 'done', 0 )
			->set( 'order', array_values( array_unique( array_column( $queue, 0 ) ) ) ) // For the build screen's checklist.
			->save();
		return self::status();
	}

	/**
	 * Add products to a demo that is already built: their steps run on the same build and ledger, so Finish removes
	 * them with the rest. The original build window is kept, so a provider can find what that build stamped.
	 *
	 * @param string[] $products Provider ids.
	 * @return array<string,mixed>|\WP_Error Status.
	 */
	public static function add_products( array $products ) {
		$state = new State();
		if ( State::BUILT !== $state->get( 'status' ) ) {
			return new \WP_Error( 'wbcom_demo_not_built', __( 'There is no finished demo to add to. Build one first.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
		}
		$current   = (array) $state->get( 'include' );
		$choosable = Registry::choosable();
		$new       = array_values( array_filter( array_unique( $products ), static fn( $id ) => isset( $choosable[ $id ] ) && $choosable[ $id ]->supported() && ! in_array( $id, $current, true ) ) );
		if ( ! $new ) {
			return new \WP_Error( 'wbcom_demo_nothing', __( 'Every product named is already in the demo or not available here.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		$state->set( 'include', array_merge( $current, $new ) );
		$ctx   = new Context( $state );
		$queue = array();
		foreach ( Registry::all() as $id => $p ) {
			if ( ! in_array( $id, $new, true ) || ! $p->available() ) {
				continue;
			}
			if ( $p->settings() || $p->activation_redirects() ) {
				$queue[] = array( $id, self::SETTINGS_STEP );
			}
			foreach ( $p->build_steps( $ctx ) as $step ) {
				$queue[] = array( $id, $step );
			}
		}
		$queue[] = array( 'theme', 'pages' );
		$state->set( 'status', State::BUILDING )
			->set( 'queue', $queue )
			->set( 'total', count( $queue ) )
			->set( 'done', 0 )
			->set( 'errors', array() )
			->set( 'warnings', array() )
			->set( 'failed', array() )
			->save();
		return self::status();
	}

	/**
	 * Run the next build or finish step.
	 *
	 * @return array<string,mixed> Status after the step.
	 */
	public static function step(): array {
		// The lock holds "<time>|<token>": only the request that owns the token releases it, and a lock older
		// than two minutes belongs to a request that died, so it is taken over.
		$token = wp_generate_uuid4();
		$mine  = time() . '|' . $token;
		if ( ! add_option( self::LOCK, $mine, '', false ) ) {
			wp_cache_delete( self::LOCK, 'options' );
			$held = (string) get_option( self::LOCK );
			if ( time() - (int) strtok( $held, '|' ) < 120 ) {
				return self::status() + array( 'busy' => true );
			}
			update_option( self::LOCK, $mine, false );
		}
		$release = static function () use ( $mine ): void {
			wp_cache_delete( self::LOCK, 'options' );
			if ( get_option( self::LOCK ) === $mine ) {
				delete_option( self::LOCK );
			}
		};
		// A fatal error (memory, a product bug) skips finally; shutdown still runs, so the next request is not held.
		register_shutdown_function( $release );
		try {
			QuietMode::on();
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			// A step with several large products active (a store, a marketplace, an LMS) can pass 128 MB; WordPress
			// raises admin work to WP_MAX_MEMORY_LIMIT (256 MB by default), and a build step is admin work.
			wp_raise_memory_limit( 'admin' );
			$state = new State();
			if ( State::BUILDING === $state->get( 'status' ) ) {
				self::build_step( $state );
			} elseif ( State::FINISHING === $state->get( 'status' ) ) {
				Finisher::step( $state );
			}
		} finally {
			$release();
		}
		return self::status();
	}

	/**
	 * Apply a provider's presentation settings through the snapshot.
	 *
	 * @param Provider $provider Provider.
	 */
	private static function apply_settings( Provider $provider ): void {
		$provider->clear_redirects();
		foreach ( $provider->settings() as $name => $value ) {
			// A one-time activation redirect is only cleared: bringing it back on Remove everything would bounce the admin.
			if ( str_starts_with( $name, 'transient:' ) ) {
				delete_transient( substr( $name, 10 ) );
				continue;
			}
			if ( is_array( $value ) && ! str_contains( $name, ':' ) ) {
				// Merge into the current list only when it is one: a never-saved option ('' or false) cast to an array
				// becomes array( 0 => '' ) and would drop the product's own defaults.
				$current = get_option( $name, array() );
				$value   = array_merge( is_array( $current ) ? $current : array(), $value );
			}
			Snapshot::write( $name, $value, true );
		}
	}

	/**
	 * Run one build step.
	 *
	 * @param State $state State.
	 */
	private static function build_step( State $state ): void {
		$queue = (array) $state->get( 'queue' );
		$ctx   = new Context( $state );
		foreach ( Registry::all() as $p ) {
			$p->boot( $ctx );
		}
		$item = array_shift( $queue );
		if ( $item ) {
			list( $id, $step ) = $item;
			$provider          = Registry::get( $id );
			$failed            = (array) $state->get( 'failed' );
			// A request that dies inside a step (memory, a fatal error) never returns, so the same step would
			// run again forever. Count attempts on the queue head; the third ends that product's build.
			$trying   = (array) $state->get( 'trying' );
			$attempts = ( $trying['item'] ?? null ) === $item ? (int) $trying['n'] + 1 : 1;
			if ( $provider && $attempts > 2 && ! in_array( $id, $failed, true ) ) {
				$failed[] = $id;
				$errors   = (array) $state->get( 'errors' );
				/* translators: %s: product name. */
				$errors[] = sprintf( __( '%s: a step stopped the request twice (often the PHP memory limit), so the rest of this product was skipped.', 'wbcom-demo-installer' ), $provider->label() );
				$state->set( 'failed', $failed )->set( 'errors', $errors );
			}
			$state->set(
				'trying',
				array(
					'item' => $item,
					'n'    => $attempts,
				)
			)->save();
			if ( $provider && ! in_array( $id, $failed, true ) ) {
				try {
					if ( str_starts_with( (string) $step, self::AI_STEP ) ) {
						// AI never stops a build: a chunk that fails keeps the curated text and says so.
						$why = \WbcomDemo\Ai\Pack::write( $provider, (int) substr( (string) $step, strlen( self::AI_STEP ) ), $state );
						if ( '' !== $why ) {
							$warnings   = (array) $state->get( 'warnings' );
							$warnings[] = sprintf( '%s: %s', $provider->label(), $why );
							$state->set( 'warnings', array_values( array_unique( $warnings ) ) );
						}
					} elseif ( self::PHOTO_STEP === $step ) {
						if ( \WbcomDemo\Ai\Photos::step( $state ) ) {
							array_unshift( $queue, $item ); // More photos to fetch: same step next request.
							$state->set( 'done', (int) $state->get( 'done' ) - 1 );
						}
					} elseif ( self::SETTINGS_STEP === $step ) {
						self::apply_settings( $provider );
						// WP-CLI runs the build in one process: tell it to carry on in a fresh one (Cli\Command::run_steps()).
						if ( defined( 'WP_CLI' ) && WP_CLI && $provider->reload_after_settings() && array() !== $provider->settings() ) {
							$state->set( 'reload', true );
						}
					} else {
						// Each step starts with no date or parent, whatever an earlier step in this process left set.
						Clock::reset();
						if ( $provider->build_run( $step, $ctx ) ) {
							// The product has more to seed: run the same step again next request.
							array_unshift( $queue, $item );
							$state->set( 'done', (int) $state->get( 'done' ) - 1 );
						}
					}
				} catch ( \Throwable $e ) {
					$failed[] = $id;
					$errors   = (array) $state->get( 'errors' );
					$errors[] = sprintf( '%s: %s', $provider->label(), $e->getMessage() );
					$state->set( 'failed', $failed )->set( 'errors', $errors );
				} finally {
					// WP-CLI runs every step in one process: a provider's Clock must not date the next provider's items.
					Clock::reset();
				}
			}
			$state->set( 'queue', $queue )->set( 'done', (int) $state->get( 'done' ) + 1 )->set( 'trying', array() );
		}
		if ( ! $queue ) {
			$state->set( 'status', State::BUILT )->set( 'built_at', current_time( 'mysql', true ) );
			Setup::keep_tips( (array) ( ( (array) $state->get( 'brief' ) )['setup'] ?? array() ) );
			/**
			 * A demo build finished.
			 *
			 * @param string $build_id Build id.
			 */
			do_action( 'wbcom_demo_built', $state->get( 'build_id' ) );
		}
		$state->save();
	}

	/**
	 * What the owner asked for, and where it is on the finished site.
	 *
	 * @param State $state State.
	 * @return array<int,array{label:string,url:string}> An empty url: it is not there.
	 */
	private static function asked( State $state ): array {
		$brief = (array) $state->get( 'brief' );
		$out   = array();
		foreach ( (array) ( $brief['parts'] ?? array() ) as $id ) {
			$p     = Registry::get( (string) $id );
			$link  = $p && $p->available() && in_array( $id, (array) $state->get( 'include' ), true ) ? ( $p->menu_items()[0] ?? array() ) : array();
			$out[] = array(
				'label' => \WbcomDemo\Ai\Understand::label( (string) $id ),
				'url'   => (string) ( ! empty( $link['page_id'] ) ? get_permalink( (int) $link['page_id'] ) : ( $link['url'] ?? '' ) ),
			);
		}
		if ( 'members' === $state->get( 'access' ) ) {
			$out[] = array(
				'label' => __( 'Only members see what is inside', 'wbcom-demo-installer' ),
				'url'   => get_option( 'buddynext_private_community' ) ? admin_url( 'admin.php?page=buddynext-settings' ) : '',
			);
		}
		return $out;
	}

	/**
	 * Current status for the wizard and CLI.
	 *
	 * @return array<string,mixed>
	 */
	public static function status(): array {
		Finisher::settle();
		$state = new State();
		$queue = (array) $state->get( 'queue' );
		$next  = $queue[0] ?? null;
		$label = '';
		if ( $next ) {
			$p     = Registry::get( $next[0] );
			$label = $p ? $p->label() : $next[0];
			if ( str_starts_with( (string) $next[1], self::AI_STEP ) ) {
				/* translators: %s: product name. */
				$label = sprintf( __( 'the text for %s', 'wbcom-demo-installer' ), $label );
			}
			if ( self::PHOTO_STEP === $next[1] ) {
				$label = __( 'photos for your site', 'wbcom-demo-installer' );
			}
		}
		$counts = array();
		foreach ( Ledger::counts() as $row ) {
			if ( AbilityDemo::BUILD === $row->object_type ) {
				continue; // Internal: stands for the product's whole demo.
			}
			$counts[] = array(
				'provider' => $row->provider,
				'type'     => $row->object_type,
				'kind'     => $row->kind,
				'count'    => $row->n,
				'label'    => self::type_label( $row->provider, $row->object_type ),
				'product'  => Registry::get( $row->provider ) ? Registry::get( $row->provider )->label() : $row->provider,
			);
		}
		$done  = (int) $state->get( 'done' );
		$total = (int) $state->get( 'total' );
		if ( State::FINISHING === $state->get( 'status' ) ) {
			$f     = (array) $state->get( 'finish' );
			$done  = (int) ( $f['removed'] ?? 0 );
			$total = max( $done, (int) ( $f['total'] ?? 0 ) );
			$label = __( 'sample content', 'wbcom-demo-installer' );
		}
		return array(
			'asked'            => State::BUILT === $state->get( 'status' ) ? self::asked( $state ) : array(),
			'status'           => $state->get( 'status' ),
			'recipe'           => $state->get( 'recipe' ),
			'include'          => $state->get( 'include' ),
			'look'             => $state->get( 'look' ),
			'demo'             => (string) $state->get( 'demo' ),
			'front_page'       => 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0,
			'done'             => $done,
			'total'            => $total,
			'current'          => $label,
			'current_provider' => $next[0] ?? '',
			// The build screen ticks off each product: in build order, with what is still in the queue.
			'order'            => array_map(
				static fn( string $id ): array => array(
					'id'    => $id,
					'label' => Registry::get( $id ) ? Registry::get( $id )->label() : $id,
				),
				array_values( array_map( 'strval', (array) $state->get( 'order' ) ) )
			),
			'remaining'        => array_values( array_unique( array_map( 'strval', array_column( $queue, 0 ) ) ) ),
			'errors'           => $state->get( 'errors' ),
			'warnings'         => (array) $state->get( 'warnings' ),
			'reused'           => (array) $state->get( 'reused' ),
			'notes'            => (array) $state->get( 'notes' ), // What the products said about their own demo.
			// Where to set each product up for this kind of site, from the AI plan the owner confirmed.
			'setup'            => array_values(
				array_filter(
					array_map(
						static fn( $pid, $tips ) => Registry::get( (string) $pid ) ? array(
							'product' => Registry::get( (string) $pid )->label(),
							'tips'    => (array) $tips,
						) : null,
						array_keys( (array) ( ( (array) $state->get( 'brief' ) )['setup'] ?? array() ) ),
						(array) ( ( (array) $state->get( 'brief' ) )['setup'] ?? array() )
					)
				)
			),
			'built_at'         => $state->get( 'built_at' ),
			'cannot_pay'       => State::BUILT === $state->get( 'status' ) && in_array( 'woocommerce', (array) $state->get( 'include' ), true ) && \WbcomDemo\Providers\WooCommerce::cannot_pay(),
			'ledger'           => $counts,
			'report'           => $state->get( 'report' ),
		);
	}

	/**
	 * Human label of an object type.
	 *
	 * @param string $provider Provider id.
	 * @param string $type     Object type.
	 */
	public static function type_label( string $provider, string $type ): string {
		$p = Registry::get( $provider );
		if ( ! $p ) {
			return $type;
		}
		$labels = $p->type_labels() + array(
			// Types a provider records without a plan row on this site (a category that already existed, a reused
			// image): plain words on the Finish screen, never the raw type.
			'term'       => __( 'categories', 'wbcom-demo-installer' ),
			'attachment' => __( 'images', 'wbcom-demo-installer' ),
			'page'       => __( 'pages', 'wbcom-demo-installer' ),
			'user'       => __( 'accounts', 'wbcom-demo-installer' ),
			'currency'   => __( 'store currency setting', 'wbcom-demo-installer' ),
			'comment'    => __( 'comments', 'wbcom-demo-installer' ),
		);
		return $labels[ $type ] ?? str_replace( '_', ' ', $type );
	}
}
