<?php
/**
 * Theme adapter: logo, site icon, front page and menu. The only code that writes these during a demo.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Guide;
use WbcomDemo\Core\Installer;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;
use WbcomDemo\Core\Registry;
use WbcomDemo\Core\Snapshot;
use WbcomDemo\Core\State;

defined( 'ABSPATH' ) || exit;

/**
 * Works with BuddyX, BuddyX Pro, Reign and any classic theme with nav menu locations.
 * Every option it changes goes through Snapshot so "Remove everything" can put it back.
 */
final class Theme extends Provider {

	/** Post meta on the designed home page: its layout and the core-block parts Wbcom Essential blocks replace. */
	private const HOME_META = '_wbcom_demo_home';

	/**
	 * Term meta on the menu a demo made, so a retried step or a later build finds it instead of making "Main menu 2".
	 */
	private const MENU_META = '_wbcom_demo_menu';

	/**
	 * What a demo's brand changes on the site (names as Snapshot::write() takes them).
	 */
	public const BRAND = array( 'blogname', 'blogdescription', 'site_icon', 'theme_mod:custom_logo', 'theme_mod:reign_dark_mode_logo', 'theme_mod:dark_mode_logo', 'theme_mod:display_header_text', 'theme_mod:header_textcolor' );

	/** Post meta on the designed home page: the products and site it was made for (see made_for()). */
	private const FOR_META = '_wbcom_demo_for';

	/** Class on a home page count that came from the sample (a category tile's "4 products"), removed on keep. */
	public const SAMPLE_COUNT = 'wdi-sample-count';

	/** Blocks the home page fills with sample ids, and the source each shows once the sample is gone (empty: it has no such setting). */
	private const PICKED = array(
		'learnomy/course-grid'       => 'latest',
		'buddynext/members-showcase' => 'newest',
		'llms/courses'               => '',
	);

	/** Blocks that show one person by id: they go when that person does. */
	private const ONE_PERSON = array( 'buddynext/member-card', 'wpss/seller-card' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'theme';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return self::theme_family();
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return __( 'Logo, home page and menu', 'wbcom-demo-installer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 1000;
	}

	/**
	 * Which adapter applies.
	 */
	public static function theme_family(): string {
		$template = get_template();
		return match ( true ) {
			str_starts_with( $template, 'buddyx-pro' ), 'buddyxpro' === $template => 'BuddyX Pro',
			str_starts_with( $template, 'buddyx' ) => 'BuddyX',
			str_starts_with( $template, 'reign' ) => 'Reign',
			wp_is_block_theme() => __( 'Block theme', 'wbcom-demo-installer' ),
			default => __( 'Classic theme', 'wbcom-demo-installer' ),
		};
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		$home = (bool) array_filter( Registry::all(), static fn( Provider $p ): bool => $p->available() && $p->offers_home() );
		$plan = array(
			'menu'  => array( 1, 'setup', __( 'menu', 'wbcom-demo-installer' ) ),
			// Try the demo switches into sample people, so it goes with the sample content when the owner keeps their setup.
			'guide' => array( 1, 'sample', __( 'Try the demo page', 'wbcom-demo-installer' ) ),
		);
		if ( $home ) {
			$plan['page'] = array( 1, 'setup', __( 'home page', 'wbcom-demo-installer' ) );
		}
		// The logo of a gallery demo's brand is named on Review by the wizard: this plan is the same for every demo.
		if ( $home ) {
			$plan = array( 'attachment' => array( 1, 'setup', __( 'home page photo', 'wbcom-demo-installer' ) ) ) + $plan;
		}
		return $plan;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		return array_merge( '' !== (string) $ctx->state->get( 'style' ) ? array( 'look' ) : array(), array( 'logo', 'home', 'guide', 'menu' ) );
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		match ( $step ) {
			'logo'    => $this->logo( $ctx ),
			'home'    => $this->home_step( $ctx ),
			'guide'   => $this->guide_step( $ctx ),
			'menu'    => $this->menu( $ctx ),
			'pages'   => $this->pages( $ctx ),
			'look'    => \WbcomDemo\Core\Looks::apply( (string) $ctx->state->get( 'style' ) ),
			default   => null,
		};
	}

	/**
	 * The demo's own brand, as the normal WordPress site logo and icon the owner changes in the usual place. Nothing
	 * when the owner typed their own site name: the header shows that.
	 *
	 * @param Context $ctx Context.
	 */
	private function logo( Context $ctx ): void {
		$slug = (string) $ctx->state->get( 'brand' );
		if ( '' === $slug ) {
			return;
		}
		$admin = (int) get_current_user_id();
		foreach ( array(
			'theme_mod:custom_logo' => 'logo',
			'site_icon'             => 'icon',
		) as $setting => $file ) {
			$id = $ctx->attachment( 'brand/' . $slug . '-' . $file . '.png', $admin, $this->id(), 'setup' );
			if ( $id ) {
				Snapshot::write( $setting, $id );
			}
		}
		$theme = self::theme_family();
		if ( ! in_array( $theme, array( 'Reign', 'BuddyX', 'BuddyX Pro' ), true ) ) {
			return;
		}
		$dark = $ctx->attachment( 'brand/' . $slug . '-logo-dark.png', $admin, $this->id(), 'setup' );
		if ( $dark ) {
			Snapshot::write( 'Reign' === $theme ? 'theme_mod:reign_dark_mode_logo' : 'theme_mod:dark_mode_logo', (string) wp_get_attachment_url( $dark ) );
		}
		// The logo carries the name. BuddyX and BuddyX Pro print the site title beside it too, which left no room for the menu.
		if ( 'Reign' !== $theme && get_theme_mod( 'custom_logo' ) ) {
			if ( 'BuddyX' === $theme ) {
				Snapshot::write( 'theme_mod:display_header_text', false );
			} else {
				Snapshot::write( 'theme_mod:header_textcolor', 'blank' ); // WordPress's own "Display Site Title and Tagline", unticked.
			}
		}
	}

	/**
	 * Front page: the first included product that offers one.
	 *
	 * @param Context $ctx Context.
	 */
	private function home_step( Context $ctx ): void {
		$page = $this->designed_home( $ctx );
		foreach ( $page ? array() : $this->included( $ctx ) as $p ) {
			$page = $p->front_page();
			if ( $page ) {
				break;
			}
		}
		if ( $page ) {
			Snapshot::write( 'show_on_front', 'page' );
			Snapshot::write( 'page_on_front', $page );
		}
	}

	/**
	 * The designed home page: a hero from the site's main product, its numbers, one section per product, the
	 * community's members, and a closing call to action, in core and product blocks the owner can edit.
	 * Full width. Returns the page id, or 0 when no included product offers a part of it.
	 *
	 * @param Context $ctx Context.
	 */
	private function designed_home( Context $ctx ): int {
		// One home page per site and set of products: made before a retry of this step, or kept by the owner from an earlier demo
		// of the same (adopted). A kept page made for another site or other products stays as it is and a new one is made.
		$found = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'meta_key'    => self::FOR_META, // phpcs:ignore WordPress.DB.SlowDBQuery -- one page, read once per build.
				'meta_value'  => $this->made_for( $ctx ), // phpcs:ignore WordPress.DB.SlowDBQuery -- same.
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		if ( $found ) {
			if ( ! Ledger::has( $this->id(), 'page', (int) $found[0] ) ) {
				$ctx->reused( get_the_title( (int) $found[0] ) );
			}
			return (int) $found[0];
		}
		$hero     = array();
		$fallback = array();
		$stats    = array();
		$crowd    = array();
		$sections = array();
		$people   = array();
		$parts    = array();
		$lead     = -1;
		foreach ( array_values( $this->included( $ctx ) ) as $p ) {
			$part = $p->home( $ctx );
			if ( $part ) {
				$parts[] = array( $p, $part );
			}
		}
		// A community demo: the community's hero, numbers and members first. A build that is no gallery demo (an AI
		// idea, the owner's own mix) is one when no other product brings a hero: nothing else could lead the page.
		$lead_as  = (string) $ctx->state->get( 'lead' );
		$by_crowd = 'community' === $lead_as || ( '' === (string) $ctx->state->get( 'demo_id' )
			&& ! array_filter( $parts, static fn( array $x ): bool => ! $x[0]->community() && ! empty( $x[1]['hero'] ) ) );
		foreach ( $parts as $n => list( $p, $part ) ) {
			if ( ! empty( $part['hero'] ) ) {
				if ( $p->community() !== $by_crowd ) {
					$fallback = $fallback ? $fallback : $part['hero'];
				} elseif ( ! $hero || ( empty( $parts[ $lead ][1]['lead'] ) && ! empty( $part['lead'] ) ) ) { // Jobs with their own opening go before a forum without one.
					$hero = $part['hero'];
					$lead = $n;
				}
			}
		}
		if ( $lead > 0 ) {
			array_unshift( $parts, $parts[ $lead ] ); // The product the hero is about leads its numbers and sections too.
			unset( $parts[ $lead + 1 ] );
		}
		// The product the site is about can bring its own first screen and order of sections (Provider::home(), 'lead'): then
		// no photo with text and no numbers row, so a job board does not open like a course site.
		$own     = $lead >= 0 ? (array) ( $parts[ array_key_first( $parts ) ][1]['lead'] ?? array() ) : array();
		$opening = (string) ( $own['opening'] ?? '' );
		if ( '' !== $opening ) {
			$parts[ array_key_first( $parts ) ][1]['sections'] = (array) ( $own['sections'] ?? array() );
			unset( $parts[ array_key_first( $parts ) ][1]['more'] );
			$parts = array_filter( $parts, static fn( array $x ): bool => ! in_array( $x[0]->id(), (array) ( $own['skip'] ?? array() ), true ) );
		}
		foreach ( $parts as list( $p, $part ) ) {
			if ( $p->community() ) {
				$crowd  = array_merge( $crowd, (array) ( $part['stats'] ?? array() ) );
				$people = array_merge( $people, (array) ( $part['sections'] ?? array() ) );
			} else {
				$stats = array_merge( $stats, (array) ( $part['stats'] ?? array() ) );
				// The product the site is about shows more of itself; the others one section each.
				$more     = $lead >= 0 && $p === $parts[ array_key_first( $parts ) ][0] ? (array) ( $part['more'] ?? array() ) : array();
				$sections = array_merge( $sections, (array) ( $part['sections'] ?? array() ), $more );
			}
		}
		if ( ! $sections && ! $people ) {
			return 0;
		}
		$hero  = $hero ? $hero : $fallback;
		$stats = $by_crowd ? array_merge( $crowd, $stats ) : array_merge( $stats, $crowd ); // The lead's numbers first.
		if ( $by_crowd ) {
			$sections = array_merge( $people, $sections ); // The members section opens a community demo's page.
			$people   = array();
		}
		$admin   = (int) get_current_user_id();
		$numbers = '';
		$body    = '';
		$photo   = 0;
		if ( $hero ) {
			// The same photo header as About and Join (Pages provider): one look for every page, built here on every path.
			$inner = Blocks::heading( (string) $hero['title'], 1, true ) . Blocks::paragraph( (string) $hero['text'] ) . ( ! empty( $hero['buttons'] ) ? Blocks::buttons( $hero['buttons'] ) : '' );
			$photo = ! empty( $hero['image'] ) ? $ctx->attachment( (string) $hero['image'], $admin, $this->id(), 'setup' ) : 0;
			$body .= '' !== $opening ? Blocks::section( $opening, true ) : ( $photo ? Blocks::cover( $photo, $inner ) : Blocks::section( $inner ) );
		}
		if ( $stats && '' === $opening ) {
			// The four that matter most: products list theirs first, the community's follow.
			$numbers = Blocks::section( Blocks::numbers( array_slice( $stats, 0, 4 ) ) );
			$body   .= $numbers;
		}
		foreach ( array_merge( $sections, $people ) as $n => $section ) {
			$body .= Blocks::section( (string) $section, (int) ( '' !== $opening ) === $n % 2 ); // Every second one is a band, and so is an own opening.
		}
		if ( $hero && ! empty( $hero['buttons'] ) ) {
			$cta   = ! empty( $hero['cta'] ) ? $hero['cta'] : $hero['buttons'][0];
			$last  = Blocks::heading( (string) ( $hero['closing'] ?? $hero['title'] ), 2, (bool) $photo, true ) . Blocks::buttons( array( $cta ) );
			$body .= $photo ? Blocks::cover( $photo, $last, 280 ) : Blocks::section( $last ); // The photo that opened the page closes it.
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Home', 'wbcom-demo-installer' ),
				'post_name'    => 'home',
				'post_content' => $body,
				'post_author'  => $admin,
				// With the page itself, so a retried step finds it (above); drop_home_numbers() removes the numbers row.
				'meta_input'   => array(
					self::HOME_META => array( 'parts' => array( 'stats' => $numbers ) ),
					self::FOR_META  => $this->made_for( $ctx ),
				),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			$ctx->warn( $this->id(), 'home page', $id );
			return 0;
		}
		$ctx->record( $this->id(), 'page', (int) $id, 'setup' );
		self::no_sidebar( (int) $id, true );
		self::hide_title( (int) $id );
		return (int) $id;
	}

	/**
	 * Remove the numbers row (members, spaces, discussions...) from the designed home page once sample content is
	 * removed and the page is kept: its counts were the sample's. Both forms go, the core columns built here and
	 * the Wbcom Essential stats counter older versions swapped in, and so does every count marked SAMPLE_COUNT (a
	 * category tile's "4 products"); the hero, sections and closing stay. Runs only on our own home page, and
	 * never touches a page the owner edited past recognition (no match, no change).
	 */
	public static function drop_home_numbers(): void {
		$id   = (int) get_option( 'page_on_front' );
		$data = $id ? get_post_meta( $id, self::HOME_META, true ) : '';
		if ( ! is_array( $data ) ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', $id );
		$out     = ! empty( $data['parts']['stats'] ) ? str_replace( (string) $data['parts']['stats'], '', $content ) : $content;
		$blocks  = parse_blocks( $out );
		$drop    = static function ( array $blocks ) use ( &$drop ): array {
			$kept = array();
			foreach ( $blocks as $b ) {
				if ( isset( self::PICKED[ $b['blockName'] ] ) ) {
					// It listed the sample's own courses or people by id: from now on, the site's newest.
					$b['attrs'] = array_merge(
						array_diff_key(
							$b['attrs'],
							array(
								'id'      => 1,
								'ids'     => 1,
								'userIds' => 1,
							)
						),
						array_filter( array( 'source' => self::PICKED[ $b['blockName'] ] ) )
					);
				}
				if ( ( 'wbcom-essential/stats-counter' === $b['blockName'] && 'wdihomestats' === ( $b['attrs']['uniqueId'] ?? '' ) )
					|| ( 'core/paragraph' === $b['blockName'] && self::SAMPLE_COUNT === ( $b['attrs']['className'] ?? '' ) ) ) {
					continue;
				}
				if ( self::person_gone( $b ) ) {
					continue;
				}
				if ( str_contains( (string) ( $b['attrs']['className'] ?? '' ), Blocks::SECTION ) && self::is_empty_section( $b ) ) {
					continue; // A heading over nothing: its products have nothing to show until the owner adds some.
				}
				if ( $b['innerBlocks'] ) {
					// A block's own HTML has one null slot per inner block: rebuild both lists together.
					$inner   = array();
					$content = array();
					$i       = 0;
					foreach ( $b['innerContent'] as $piece ) {
						if ( null !== $piece ) {
							$content[] = $piece;
							continue;
						}
						$child = $drop( array( $b['innerBlocks'][ $i++ ] ) );
						if ( $child ) {
							$inner[]   = $child[0];
							$content[] = null;
						}
					}
					$b['innerBlocks']  = $inner;
					$b['innerContent'] = $content;
					if ( ! $inner && in_array( $b['blockName'], array( 'core/columns', 'core/column' ), true ) ) {
						continue;
					}
				}
				$kept[] = $b;
			}
			return $kept;
		};
		$kept    = $drop( $blocks );
		if ( serialize_blocks( $kept ) !== serialize_blocks( $blocks ) ) {
			$out = serialize_blocks( $kept );
		}
		if ( $out !== $content ) {
			// Not an edit by the owner: with a new change date the page would count as theirs (edited_title()).
			$same_date = static fn( array $post ): array => array_merge( $post, array_intersect_key( get_post( $id, ARRAY_A ), array_flip( array( 'post_modified', 'post_modified_gmt' ) ) ) );
			add_filter( 'wp_insert_post_data', $same_date );
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => wp_slash( $out ),
				)
			);
			remove_filter( 'wp_insert_post_data', $same_date );
		}
	}

	/**
	 * The one person a block is about: a member or seller card, or a group made with Blocks::of_person(). Null for any other.
	 *
	 * @param array<string,mixed> $b Parsed block.
	 */
	private static function person_of( array $b ): ?int {
		if ( in_array( $b['blockName'], self::ONE_PERSON, true ) ) {
			return (int) ( $b['attrs']['userId'] ?? 0 );
		}
		return 1 === preg_match( '/\b' . Blocks::PERSON . '(\d+)\b/', (string) ( $b['attrs']['className'] ?? '' ), $m ) ? (int) $m[1] : null;
	}

	/**
	 * Whether a block is about a person who is no longer on the site.
	 *
	 * @param array<string,mixed> $b Parsed block.
	 */
	private static function person_gone( array $b ): bool {
		$id = self::person_of( $b );
		return null !== $id && ! get_userdata( $id );
	}

	/**
	 * Whether every product block and list of posts in a page section prints nothing. A section of other core blocks only is
	 * never empty, nor is the page's opening: it carries the page title.
	 *
	 * @param array<string,mixed> $section Parsed block.
	 */
	private static function is_empty_section( array $section ): bool {
		$own   = array();
		$title = false;
		$find  = static function ( array $blocks ) use ( &$find, &$own, &$title ): void {
			foreach ( $blocks as $b ) {
				if ( $b['blockName'] && ( 'core/query' === $b['blockName'] || ! str_starts_with( $b['blockName'], 'core/' ) || null !== self::person_of( $b ) ) ) {
					$own[] = $b;
				}
				$title = $title || ( 'core/heading' === $b['blockName'] && 1 === ( $b['attrs']['level'] ?? 2 ) );
				$find( $b['innerBlocks'] );
			}
		};
		$find( $section['innerBlocks'] );
		if ( $title ) {
			return false;
		}
		// This runs in a REST request, which Learnomy takes for the editor's preview: an empty block returned its hint.
		add_filter( 'learnomy_is_editor_preview', '__return_false', 999 );
		$shown = array_filter( $own, static fn( array $b ): bool => ! self::person_gone( $b ) && ( '' !== trim( wp_strip_all_tags( render_block( $b ) ) ) || str_contains( render_block( $b ), '<img' ) ) );
		remove_filter( 'learnomy_is_editor_preview', '__return_false', 999 );
		return $own && ! $shown;
	}

	/**
	 * The "Try the demo" page (Core\Guide): member and site-owner steps for every product in the demo, with
	 * one-click account switching. Made whenever an included product offers a guide.
	 *
	 * @param Context $ctx Context.
	 */
	private function guide_step( Context $ctx ): void {
		$offers = array_filter( $this->included( $ctx ), static fn( Provider $p ) => (bool) $p->guide() );
		if ( ! $offers ) {
			return;
		}
		$id = self::guide_page();
		if ( $id ) {
			$ctx->record( $this->id(), 'guide', $id, 'sample' );
		}
		self::switching( $ctx );
	}

	/**
	 * The guide's "Explore as" buttons switch into a sample person with the free User Switching plugin: install and
	 * switch it on with the guide, and remember whether the demo did, so Remove everything takes away only what the
	 * demo added. Already active: left alone. Not possible (offline, DISALLOW_FILE_MODS): the guide's buttons open
	 * each person's page instead, as they always have.
	 *
	 * @param Context $ctx Context.
	 */
	private static function switching( Context $ctx ): void {
		$ctx->state->set( 'switching', '' );
		$before = Installer::status( 'user-switching' )['state'];
		if ( 'active' === $before ) {
			return;
		}
		$done = Installer::install( 'user-switching' );
		if ( is_wp_error( $done ) ) {
			$ctx->warn( 'theme', 'User Switching', $done );
			return;
		}
		$ctx->state->set( 'switching', 'not_installed' === $before ? 'installed' : 'activated' );
	}

	/**
	 * Id of the guide page, made when missing (also used by `wp wbcom-demo guide` on a site built earlier).
	 */
	public static function guide_page(): int {
		$found = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'meta_key'    => '_wbcom_demo_guide', // phpcs:ignore WordPress.DB.SlowDBQuery -- one page, read once per build.
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		if ( $found ) {
			return (int) $found[0];
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Try the demo', 'wbcom-demo-installer' ),
				'post_name'    => 'try-the-demo',
				'post_content' => Guide::page_content(),
				'post_author'  => (int) get_current_user_id(),
				'meta_input'   => array( '_wbcom_demo_guide' => 1 ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		self::no_sidebar( (int) $id );
		self::hide_title( (int) $id );
		return (int) $id;
	}

	/**
	 * Hide the page title on Reign, and the space above the content with it: the page opens with its own headline.
	 *
	 * @param int $id Page id.
	 */
	public static function hide_title( int $id ): void {
		if ( 'Reign' !== self::theme_family() ) {
			return;
		}
		$data                          = (array) get_post_meta( $id, 'reign_wbcom_metabox_data', true );
		$data['layout']['site_layout'] = 'full_width_no_title'; // Reign's plain 'full_width' leaves 40px above the content.
		$data['layout']['title_style'] = 'hidden'; // Reign 8.1+ hides the page title per page this way.
		Snapshot::write( 'post_meta:' . $id . ':reign_wbcom_metabox_data', $data );
	}

	/**
	 * One menu with every included product's pages, assigned to the theme's primary and mobile locations.
	 *
	 * @param Context $ctx Context.
	 */
	private function menu( Context $ctx ): void {
		$locations = $this->locations();
		if ( ! $locations ) {
			return;
		}
		$found = get_terms(
			array(
				'taxonomy'   => 'nav_menu',
				'hide_empty' => false,
				'meta_key'   => self::MENU_META, // phpcs:ignore WordPress.DB.SlowDBQuery -- one menu, read once per build.
				'meta_value' => $this->made_for( $ctx ), // phpcs:ignore WordPress.DB.SlowDBQuery -- same.
				'fields'     => 'ids',
				'number'     => 1,
			)
		);
		if ( $found && ! is_wp_error( $found ) ) {
			// Made before a retry of this step, or kept by the owner from an earlier demo (adopted): one demo menu,
			// used as it is and put back in the theme's menu locations.
			$menu_id = (int) $found[0];
			if ( ! Ledger::has( $this->id(), 'menu', $menu_id ) ) {
				$term = get_term( $menu_id, 'nav_menu' );
				$ctx->reused( $term instanceof \WP_Term ? $term->name : __( 'Menu', 'wbcom-demo-installer' ) );
			}
			$assigned = (array) get_theme_mod( 'nav_menu_locations', array() );
			foreach ( $locations as $loc ) {
				$assigned[ $loc ] = $menu_id;
			}
			Snapshot::write( 'theme_mod:nav_menu_locations', $assigned );
			return;
		}
		$name = __( 'Main menu', 'wbcom-demo-installer' );
		$i    = 2;
		while ( wp_get_nav_menu_object( $name ) ) {
			// The owner's own menu with this name, not one a demo made (that one is found above): wp_create_nav_menu()
			// refuses a taken name.
			/* translators: %d: number */
			$name = sprintf( __( 'Main menu %d', 'wbcom-demo-installer' ), $i++ );
		}
		$menu_id = wp_create_nav_menu( $name );
		if ( is_wp_error( $menu_id ) ) {
			return;
		}
		add_term_meta( (int) $menu_id, self::MENU_META, $this->made_for( $ctx ), true );
		$ctx->record( $this->id(), 'menu', (int) $menu_id, 'setup' );
		// Themes hook wp_update_nav_menu_item and call get_current_screen() unguarded (BuddyX Pro menu
		// icons, card 10480406536), which is undefined in a REST request. Loading the screen API makes it return null.
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		// As a real site has it: Home, the product the demo is about, the community, every other product, the site's own
		// pages. Past four products the first three stay and the rest go under More, so the row fits beside the logo.
		$main   = \WbcomDemo\Core\Demos::main( (string) $ctx->state->get( 'demo_id' ) );
		$groups = $this->grouped( $ctx );
		$lead   = array();
		if ( 'explore' === self::group_of( $main ) && Registry::get( $main ) ) {
			$lead              = array_filter( $groups['explore'], static fn( array $i ): bool => $main === $i['from'] );
			$groups['explore'] = array_diff_key( $groups['explore'], $lead );
		}
		$home = (int) get_option( 'page_on_front' );
		$pos  = 1;
		self::menu_link( (int) $menu_id, array( 'title' => __( 'Home', 'wbcom-demo-installer' ) ) + ( $home ? array( 'page_id' => $home ) : array( 'url' => home_url( '/' ) ) ), $pos++ );
		foreach ( $lead as $item ) {
			self::menu_link( (int) $menu_id, $item, $pos++ );
		}
		foreach ( array_filter( $groups ) as $key => $items ) {
			$items = array_values( $items );
			$flat  = 'explore' === $key ? ( count( $items ) > 4 ? 3 : 4 ) : ( count( $items ) > 1 ? 0 : 1 );
			$more  = array_slice( $items, $flat );
			foreach ( array_slice( $items, 0, $flat ) as $item ) {
				self::menu_link( (int) $menu_id, $item, $pos++ );
			}
			if ( $more ) {
				// The dropdown opens its first link when clicked, so it is never a dead "#" link.
				$parent = self::menu_link( (int) $menu_id, array( 'title' => 'explore' === $key ? __( 'More', 'wbcom-demo-installer' ) : self::groups()[ $key ] ) + $more[0], $pos++ );
				foreach ( $more as $item ) {
					self::menu_link( (int) $menu_id, $item, $pos++, $parent );
				}
			}
		}
		$guide = Ledger::ids( $this->id(), 'guide' );
		if ( $guide && Guide::is_public() ) {
			self::menu_link(
				(int) $menu_id,
				array(
					'title'   => __( 'Try the demo', 'wbcom-demo-installer' ),
					'page_id' => (int) max( $guide ),
				),
				$pos++
			);
		}
		$this->footer( $ctx );
		$assigned = (array) get_theme_mod( 'nav_menu_locations', array() );
		foreach ( $locations as $loc ) {
			$assigned[ $loc ] = (int) $menu_id;
		}
		$assigned = array_merge( $assigned, $this->side_panel( $ctx, $groups['community'] ) );
		Snapshot::write( 'theme_mod:nav_menu_locations', $assigned );
	}

	/**
	 * Reign's side panel: the community's pages with an icon each, and for members their messages and notifications.
	 * Not a copy of the header menu.
	 *
	 * @param Context                        $ctx   Context.
	 * @param array<int,array<string,mixed>> $items The community links.
	 * @return array<string,int> Menu by theme location.
	 */
	private function side_panel( Context $ctx, array $items ): array {
		$out    = array();
		$member = array();
		foreach ( $this->included( $ctx ) as $p ) {
			$member = array_merge( $member, $p->member_items() );
		}
		foreach ( array(
			'panel-menu'           => array( __( 'Side panel, members', 'wbcom-demo-installer' ), array_merge( $member, $items ) ),
			'panel-menu-loggedout' => array( __( 'Side panel, visitors', 'wbcom-demo-installer' ), $items ),
		) as $location => $menu ) {
			if ( ! $items || ! isset( get_registered_nav_menus()[ $location ] ) ) {
				continue;
			}
			$id = $this->new_menu( $ctx, $menu[0], $menu[1] );
			if ( $id ) {
				$out[ $location ] = $id;
			}
		}
		return $out;
	}

	/**
	 * Make a menu of plain links. Returns 0 when the name is taken (the owner's own menu) or it could not be made.
	 *
	 * @param Context                        $ctx   Context.
	 * @param string                         $name  Name.
	 * @param array<int,array<string,mixed>> $items Links.
	 */
	private function new_menu( Context $ctx, string $name, array $items ): int {
		$id = wp_create_nav_menu( $name );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		$ctx->record( $this->id(), 'menu', (int) $id, 'setup' );
		foreach ( array_values( $items ) as $n => $item ) {
			self::menu_link( (int) $id, $item, $n + 1 );
		}
		return (int) $id;
	}

	/**
	 * Every included product's links by menu group, each with the provider it is from. The site's own pages come with Join.
	 *
	 * @param Context $ctx Context.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function grouped( Context $ctx ): array {
		$groups = array_fill_keys( array_keys( self::groups() ), array() );
		foreach ( $this->included( $ctx ) as $p ) {
			foreach ( $p->menu_items() as $item ) {
				$groups[ self::group_of( $p->id() ) ][] = $item + array( 'from' => $p->id() );
			}
		}
		return $groups;
	}

	/**
	 * Product pages (forums, media, leaderboard, roadmap...) are apps that bring their own columns, so they
	 * get the theme's no-sidebar layout. Pages whose owner already chose a layout are left alone.
	 *
	 * @param Context $ctx Context.
	 */
	private function pages( Context $ctx ): void {
		// BuddyX offers its own demo pages on every admin screen; with this demo built, answer "No thanks" for the owner.
		if ( str_starts_with( get_template(), 'buddyx' ) ) {
			Snapshot::write( 'buddyx_demo_setup_state', 'dismissed' );
		}
		// Posts, the blog and author pages read full width like the rest of the demo, not beside the theme's sample
		// widgets (Reign keeps one layout for single posts and one for post archives).
		if ( 'Reign' === self::theme_family() ) {
			Snapshot::write( 'theme_mod:reign_post_single_layout', 'full_width' );
			Snapshot::write( 'theme_mod:reign_post_archive_layout', 'full_width' );
		}
		// WordPress's "Hello world!" post stays out of the demo's blog: private while the demo is on, back on removal.
		$hello = get_post( 1 );
		if ( $hello && 'post' === $hello->post_type && 'hello-world' === $hello->post_name && 'publish' === $hello->post_status ) {
			Snapshot::write( 'post_status:1', 'private' );
		}
		// The store's account page is an app of its own, like the product pages below.
		if ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'myaccount' ) > 0 ) {
			self::no_sidebar( (int) wc_get_page_id( 'myaccount' ) );
		}
		foreach ( $this->included( $ctx ) as $p ) {
			// Reign keeps a layout per archive type and falls back to a right sidebar with the default widgets.
			if ( 'Reign' === self::theme_family() ) {
				foreach ( $p->full_width_archives() as $type ) {
					Snapshot::write( 'theme_mod:reign_' . sanitize_key( $type ) . '_archive_layout', 'full_width' );
					Snapshot::write( 'theme_mod:reign_' . sanitize_key( $type ) . '_single_layout', 'full_width' );
				}
			}
			$ids = $p->layout_pages();
			foreach ( $p->menu_items() as $item ) {
				$ids[] = ! empty( $item['page_id'] ) ? (int) $item['page_id'] : url_to_postid( strtok( (string) ( $item['url'] ?? '' ), '?' ) );
			}
			foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
				if ( $id && 'page' === get_post_type( $id ) ) {
					self::no_sidebar( $id );
				}
			}
		}
	}

	/**
	 * Give one page the active theme's layout without sidebars: the "Page No Sidebar" template on
	 * BuddyX and BuddyX Pro, the full width layout in Reign's page settings. Other themes are left as they are.
	 *
	 * @param int  $id   Page id.
	 * @param bool $edge The home page: edge to edge where the theme has such a template.
	 */
	public static function no_sidebar( int $id, bool $edge = false ): void {
		$meta = array();
		// The home page's hero runs edge to edge: BuddyX Pro's full-width.php; other pages keep the contained one.
		$template = $edge && isset( wp_get_theme()->get_page_templates()['page-templates/full-width.php'] ) ? 'page-templates/full-width.php' : 'page-templates/full-width-container.php';
		if ( isset( wp_get_theme()->get_page_templates()[ $template ] ) ) {
			if ( in_array( (string) get_post_meta( $id, '_wp_page_template', true ), array( '', 'default' ), true ) ) {
				$meta['_wp_page_template'] = $template;
			}
		} elseif ( 'Reign' === self::theme_family() ) {
			$data = get_post_meta( $id, 'reign_wbcom_metabox_data', true );
			$data = is_array( $data ) ? $data : array();
			if ( empty( $data['layout']['site_layout'] ) ) {
				$data['layout']['site_layout']    = 'full_width';
				$meta['reign_wbcom_metabox_data'] = $data;
			}
		}
		/**
		 * Page meta that gives one product page the active theme's layout without sidebars. Another theme
		 * adds its own page setting here; every value is written through the snapshot and restored on
		 * Remove everything.
		 *
		 * @param array<string,mixed> $meta     Meta key => value; empty when the theme is not known.
		 * @param int                 $id       Page id.
		 * @param string              $template Active theme template slug.
		 */
		foreach ( (array) apply_filters( 'wbcom_demo_page_layout', $meta, $id, get_template() ) as $key => $value ) {
			Snapshot::write( 'post_meta:' . $id . ':' . $key, $value );
		}
	}

	/**
	 * Menu groups, in menu order.
	 *
	 * @return array<string,string> Key => label.
	 */
	private static function groups(): array {
		return array(
			'community' => __( 'Community', 'wbcom-demo-installer' ),
			'explore'   => __( 'Explore', 'wbcom-demo-installer' ),
			'about'     => __( 'About', 'wbcom-demo-installer' ),
		);
	}

	/**
	 * Which group a product's links belong to: the social network and forums, the site's own pages, or the rest.
	 *
	 * @param string $provider Provider id.
	 */
	private static function group_of( string $provider ): string {
		if ( 'pages' === $provider ) {
			return 'about';
		}
		return in_array( $provider, array( 'buddynext', 'buddypress', 'peepso', 'jetonomy', 'mediaverse', 'gamification' ), true ) ? 'community' : 'explore';
	}

	/**
	 * Add one link (a page, or a custom URL) to a menu.
	 *
	 * @param int                 $menu_id  Menu.
	 * @param array<string,mixed> $item     title plus page_id or url, as menu_items() returns.
	 * @param int                 $position Position.
	 * @param int                 $parent_id Parent menu item, 0 for top level.
	 * @return int Menu item id.
	 */
	private static function menu_link( int $menu_id, array $item, int $position, int $parent_id = 0 ): int {
		$args = array(
			'menu-item-title'     => $item['title'],
			'menu-item-status'    => 'publish',
			'menu-item-position'  => $position,
			'menu-item-parent-id' => $parent_id,
		);
		if ( ! empty( $item['page_id'] ) ) {
			$args += array(
				'menu-item-object'    => 'page',
				'menu-item-object-id' => (int) $item['page_id'],
				'menu-item-type'      => 'post_type',
			);
		} else {
			$args += array(
				'menu-item-url'  => $item['url'],
				'menu-item-type' => 'custom',
			);
		}
		$id = wp_update_nav_menu_item( $menu_id, 0, $args );
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * The footer: the site logo and tagline, then a short menu per group of the main menu (Community, Explore, About),
	 * About with Join, FAQ and Blog. Block and menu widgets in the theme's empty footer areas (Reign has one, BuddyX
	 * four), written through Snapshot so Remove everything puts the owner's widgets back. The copyright line under
	 * it is the theme's own.
	 *
	 * @param Context $ctx Context.
	 */
	private function footer( Context $ctx ): void {
		global $wp_registered_sidebars;
		$sidebars = (array) get_option( 'sidebars_widgets', array() );
		$areas    = array_values(
			array_filter(
				(array) apply_filters( 'wbcom_demo_footer_areas', array( 'footer-1', 'footer-2', 'footer-3', 'footer-4', 'footer-widget-area' ), get_template() ),
				static fn( $a ) => isset( $wp_registered_sidebars[ $a ] ) && empty( $sidebars[ $a ] )
			)
		);
		if ( ! $areas ) {
			return;
		}
		$place = static function ( int $k, string $widget ) use ( &$sidebars, $areas ): void {
			// One column per area; a theme with a single footer area (Reign) gets them side by side.
			$area              = $areas[ min( $k, count( $areas ) - 1 ) ];
			$sidebars[ $area ] = array_merge( (array) ( $sidebars[ $area ] ?? array() ), array( $widget ) );
		};
		$next  = static fn( array $w ): int => max( 1, (int) max( array_merge( array( 0 ), array_filter( array_keys( $w ), 'is_int' ) ) ) + 1 );

		// 1. Who this site is: the logo the demo set (or the owner's), and the tagline.
		$pages                  = Registry::get( 'pages' );
		$line                   = $pages instanceof Pages && $ctx->includes( 'pages' ) && ( 'community' === $ctx->state->get( 'lead' ) || '' === get_bloginfo( 'description' ) ) ? $pages->footer_line() : ''; // Another site shows its tagline, when it has one.
		$blocks                 = (array) get_option( 'widget_block', array() );
		$b                      = $next( $blocks );
		$who                    = get_theme_mod( 'custom_logo' ) ? '<!-- wp:site-logo {"width":140,"style":{"spacing":{"margin":{"bottom":"16px"}}}} /-->' : '<!-- wp:site-title {"level":3,"isLink":false} /-->';
		$blocks[ $b ]           = array( 'content' => $who . "\n" . ( '' !== $line ? Blocks::paragraph( $line ) : '<!-- wp:site-tagline /-->' ) );
		$blocks['_multiwidget'] = 1;
		$column                 = 0;
		if ( '' !== $line || '' !== get_bloginfo( 'description' ) || get_theme_mod( 'custom_logo' ) ) { // Not a column with only the site's name.
			$place( $column++, 'block-' . $b );
		}

		// 2. The menu's groups as columns.
		$widgets = (array) get_option( 'widget_nav_menu', array() );
		$main    = static fn( array $items ): array => array_values( array_filter( $items, static fn( array $item ): bool => empty( $item['minor'] ) ) ); // The short list keeps the main links.
		$groups  = array_filter( array_map( $main, $this->grouped( $ctx ) ) );
		if ( isset( $groups['community'], $groups['explore'] ) && 1 === count( $groups['explore'] ) ) {
			$groups = array( 'explore' => array_merge( $groups['explore'], $groups['community'] ) ) + $groups; // No column for one link.
			unset( $groups['community'] );
		}
		if ( array( 'woocommerce' ) === array_column( $groups['explore'] ?? array(), 'from' ) ) {
			$groups['explore'] = array_merge( $groups['explore'], WooCommerce::category_links() );
		}
		foreach ( $groups as $key => $items ) {
			$title = self::groups()[ $key ];
			/* translators: %s: name of the group of links, such as Community */
			$menu_id = $this->new_menu( $ctx, sprintf( __( 'Footer: %s', 'wbcom-demo-installer' ), $title ), array_slice( $items, 0, 7 ) );
			if ( ! $menu_id ) {
				continue;
			}
			$w             = $next( $widgets );
			$widgets[ $w ] = array(
				'title'    => $title,
				'nav_menu' => $menu_id,
			);
			$place( $column++, 'nav_menu-' . $w );
		}
		$widgets['_multiwidget'] = 1;
		Snapshot::write( 'widget_nav_menu', $widgets );
		Snapshot::write( 'widget_block', $blocks );
		Snapshot::write( 'sidebars_widgets', $sidebars );
	}

	/**
	 * Primary and mobile menu locations of the active theme.
	 *
	 * @return string[]
	 */
	private function locations(): array {
		$out = array();
		// Match on the slug only: labels such as "Primary - Logged in users" contain words the
		// exclusions would catch.
		foreach ( array_keys( get_registered_nav_menus() ) as $slug ) {
			if ( preg_match( '/primary|main|mobile|header|^menu-1/i', $slug ) && ! preg_match( '/footer|panel|social|user_menu|community/i', $slug ) ) {
				$out[] = $slug;
			}
		}
		return (array) apply_filters( 'wbcom_demo_menu_locations', $out, get_template() );
	}

	/**
	 * Included providers in build order.
	 *
	 * @param Context $ctx Context.
	 * @return Provider[]
	 */
	/**
	 * The products and the site a home page or menu is made for, as one string: a page or menu kept from an earlier
	 * demo is reused only by a build of the same, so a book club never opens on a yoga home.
	 *
	 * @param Context $ctx Context.
	 */
	private function made_for( Context $ctx ): string {
		$ids = array_keys( $this->included( $ctx ) );
		sort( $ids );
		return rtrim( implode( ',', $ids ) . '|' . $ctx->state->site(), '|' );
	}

	/**
	 * Providers this build includes that are available on the site.
	 *
	 * @param Context $ctx Build context.
	 * @return array<string,Provider>
	 */
	private function included( Context $ctx ): array {
		return array_filter( Registry::all(), static fn( Provider $p ) => $ctx->includes( $p->id() ) && $p->available() );
	}

	/**
	 * A menu the owner added links to (without the demo's own links), a page the owner edited, and the photos on it.
	 *
	 * @param object $row Ledger row.
	 * @param bool   $ask Only asking, for the list before a removal: change nothing.
	 */
	public function kept_for_owner( object $row, bool $ask = false ): string {
		$id = (int) $row->object_id;
		if ( in_array( $row->object_type, self::PHOTOS, true ) ) {
			return parent::kept_for_owner( $row, $ask );
		}
		if ( 'page' === $row->object_type ) {
			return self::edited_title( $id );
		}
		$menu  = 'menu' === $row->object_type ? wp_get_nav_menu_object( $id ) : false;
		$built = (string) ( new State() )->get( 'built_at' );
		if ( ! $menu || '' === $built ) {
			return '';
		}
		$own = array();
		foreach ( (array) wp_get_nav_menu_items( $id, array( 'post_status' => 'any' ) ) as $item ) {
			$own[ (int) $item->ID ] = $item->post_date_gmt > $built;
		}
		if ( ! array_filter( $own ) ) {
			return '';
		}
		if ( $ask ) {
			return $menu->name;
		}
		foreach ( $own as $item_id => $keep ) {
			if ( ! $keep ) {
				wp_delete_post( $item_id, true );
			} elseif ( false === ( $own[ (int) get_post_meta( $item_id, '_menu_item_menu_item_parent', true ) ] ?? null ) ) {
				update_post_meta( $item_id, '_menu_item_menu_item_parent', '0' ); // It sat under a demo link that goes.
			}
		}
		delete_term_meta( $id, self::MENU_META ); // No longer a demo menu: a later demo makes its own.
		return $menu->name;
	}

	/**
	 * Remove one object.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		if ( 'attachment' === $row->object_type ) {
			return self::delete_post( $id, true );
		}
		if ( 'menu' === $row->object_type ) {
			if ( wp_get_nav_menu_object( $id ) ) {
				wp_delete_nav_menu( $id );
			}
			return ! wp_get_nav_menu_object( $id );
		}
		if ( in_array( $row->object_type, array( 'page', 'guide' ), true ) ) {
			return self::delete_post( $id ); // A guide page's menu links go with it (WordPress removes them).
		}
		return true;
	}
}
