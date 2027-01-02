<?php
/**
 * Pages and blog: About, Join, FAQ and Blog pages and a few blog posts, with Wbcom Essential.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Clock;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Demos;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;
use WbcomDemo\Core\State;

defined( 'ABSPATH' ) || exit;

/**
 * The regular pages and the blog that turn a community demo into a complete model site.
 *
 * Pages are built from core blocks, which stay valid in the editor whatever the owner changes later. Wbcom Essential's
 * server-rendered blocks (post carousel, category grid) add the blog sections; its static blocks are not written
 * here, because their saved HTML must match the editor's exactly and an owner opening the page would see it flagged.
 */
final class Pages extends Provider {

	public const PAGES = array( 'about', 'join', 'faq', 'blog' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'pages';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Wbcom Essential';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'WBCOM_ESSENTIAL_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'WBCOM_ESSENTIAL_VERSION' ) ? (string) WBCOM_ESSENTIAL_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '4.7.2'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'home';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 85;
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return sprintf(
			/* translators: %d: number of blog posts */
			__( 'About, Join, FAQ and Blog pages and %d blog posts by the sample people, so the demo is a complete website', 'wbcom-demo-installer' ),
			count( $this->content()['posts'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		$c        = $this->content();
		$new_cats = self::missing_terms( array( 'category' => array_column( $c['categories'], 0 ) ) );
		return array(
			'page'       => array( count( self::PAGES ), 'setup', __( 'pages', 'wbcom-demo-installer' ) ),
			'category'   => array( $new_cats, 'setup', __( 'blog categories', 'wbcom-demo-installer' ) ),
			'post'       => array( count( $c['posts'] ), 'sample', __( 'blog posts', 'wbcom-demo-installer' ) ),
			// About and Join, and one per new category (an owner's existing category is not touched).
			'image'      => array( 2 + $new_cats, 'setup', __( 'page and category images', 'wbcom-demo-installer' ) ),
			'attachment' => array( count( $c['posts'] ), 'sample', __( 'blog post images', 'wbcom-demo-installer' ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function type_labels(): array {
		return array(
			'page'       => __( 'pages', 'wbcom-demo-installer' ),
			'category'   => __( 'blog categories', 'wbcom-demo-installer' ),
			'post'       => __( 'blog posts', 'wbcom-demo-installer' ),
			'image'      => __( 'page and category images', 'wbcom-demo-installer' ),
			'attachment' => __( 'blog post images', 'wbcom-demo-installer' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_skip_keys(): array {
		return array( 'intro_for' ); // Lines for a site the AI did not write, by starting point.
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx Context.
	 */
	public function steps( Context $ctx ): array {
		return array( 'posts', 'pages' ); // Posts first, so the blog blocks on the pages have something to show.
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		'posts' === $step ? $this->posts( $ctx ) : $this->pages( $ctx );
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_items(): array {
		$items = array();
		$short = array( 'faq' => (string) ( $this->content()['faq']['menu'] ?? '' ) );
		foreach ( array( 'about', 'join', 'blog', 'faq' ) as $key ) {
			// This demo's page, or the one the owner kept from an earlier demo and this build reused.
			$id = self::demo_page( $key );
			if ( $id ) {
				$items[] = array(
					'title'   => '' !== ( $short[ $key ] ?? '' ) ? $short[ $key ] : get_the_title( $id ),
					'page_id' => $id,
				);
			}
		}
		return $items;
	}

	/**
	 * {@inheritDoc}
	 */
	public function layout_pages(): array {
		return Ledger::ids( $this->id(), 'page' );
	}

	/**
	 * Blog posts by the sample people.
	 *
	 * @param Context $ctx Context.
	 */
	private function posts( Context $ctx ): void {
		$c     = $this->content();
		$terms = array();
		foreach ( $c['categories'] as $key => $cat ) {
			list( $name, $photo ) = $cat;
			$terms[ $key ]        = $this->ensure_term( $name, 'category', $ctx, '', 'category' );
			// A photo only on a category the demo made, so the category grid shows pictures, not placeholders.
			if ( $terms[ $key ] && Ledger::has( $this->id(), 'category', $terms[ $key ] ) && ! get_term_meta( $terms[ $key ], 'thumbnail_id', true ) ) {
				$image = $ctx->attachment( $photo, (int) get_current_user_id(), $this->id(), 'setup', 'image' );
				if ( $image ) {
					update_term_meta( $terms[ $key ], 'thumbnail_id', $image );
				}
			}
		}
		// The blog blocks on the pages show only these categories, so the owner's own posts (and Hello world!) stay out.
		$ctx->state->ref_set( $this->id(), 'categories', array_values( array_filter( array_map( 'intval', $terms ) ) ) );
		$n = count( $c['posts'] );
		foreach ( $c['posts'] as $i => $post ) {
			$author = $ctx->person( (int) $post['author'] );
			$body   = array();
			foreach ( $post['body'] as $part ) {
				list( $heading, $text ) = $part;
				if ( '' !== $heading ) {
					$body[] = Blocks::heading( $heading );
				}
				$body[] = Blocks::paragraph( $text );
			}
			$date = $ctx->date( $i, $n, 45 );
			// What other products post about it (BuddyNext shares a new blog post to the feed) takes the post's date.
			Clock::set( $date );
			$id = wp_insert_post(
				array(
					'post_type'     => 'post',
					'post_status'   => 'publish',
					'post_title'    => $post['title'],
					'post_excerpt'  => $post['excerpt'],
					'post_content'  => implode( "\n\n", $body ),
					'post_author'   => $author,
					// time-ok: WordPress stores this field in site time beside its _gmt column; the build works in UTC.
					'post_date'     => get_date_from_gmt( $date ),
					'post_category' => array_filter( array( (int) ( $terms[ $post['category'] ] ?? 0 ) ) ),
				),
				true
			);
			Clock::reset();
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'post ' . $post['title'], $id );
				continue;
			}
			$ctx->record( $this->id(), 'post', (int) $id );
			$image = $ctx->attachment( $post['image'], $author, $this->id() );
			if ( $image ) {
				set_post_thumbnail( (int) $id, $image );
			}
		}
	}

	/**
	 * About, Join, FAQ and Blog pages.
	 *
	 * @param Context $ctx Context.
	 */
	private function pages( Context $ctx ): void {
		$c     = $this->content();
		$admin = (int) get_current_user_id();
		$about = $c['about'];
		$line  = $ctx->any_subject_line( $this->id(), $about['intro_for'] );
		$intro = '' !== $line ? $line : $about['intro'];
		$cats  = array_map( 'intval', (array) $ctx->state->ref( $this->id(), 'categories', array() ) );
		$all   = array_merge( $cats, Ledger::ids( 'memberblog', 'topics' ) ); // Members' posts belong on the Blog page too.
		// Setup, like the pages that show them: Keep setup keeps About and Join, so it keeps their pictures.
		$image      = $ctx->attachment( $about['image'], $admin, $this->id(), 'setup', 'image' );
		$join_image = $ctx->attachment( $c['join']['image'], $admin, $this->id(), 'setup', 'image' );
		$cols       = array();
		foreach ( $about['values'] as $value ) {
			$cols[] = Blocks::heading( $value[0], 3, false, true ) . Blocks::paragraph( $value[1] );
		}
		// The words beside a photo open About and Join, with the page title in them where the theme can leave its own out (bare_page() below).
		$bare = in_array( Theme::theme_family(), array( 'Reign', 'BuddyX', 'BuddyX Pro' ), true );
		$hero = function ( int $photo, string $title, string $intro ) use ( $bare ): string {
			$words = ( $bare && $photo ? Blocks::intro( $title, $intro ) : Blocks::paragraph( $intro ) ) . Blocks::buttons( array( $this->join_button() ) );
			return Blocks::section( $photo ? Blocks::split( $words, Blocks::image( $photo, '4/3' ), 50, true ) : $words, (bool) $photo );
		};
		// The same way out at the bottom of both: the other page's photo, one line and the sign-up button.
		// Not above a footer that asks them to join by itself.
		$joins  = 'statement' === Theme::footer_kind( $ctx );
		$close  = function ( int $photo ) use ( $joins ): string {
			if ( $joins ) {
				return '';
			}
			$inner = Blocks::heading( $this->closing(), 2, (bool) $photo, true ) . Blocks::button( ...$this->join_button() );
			return $photo ? Blocks::cover( $photo, $inner, 280 ) : Blocks::section( $inner );
		};
		$quoted = get_userdata( $ctx->person( (int) $about['quote'][1] ) );
		$face   = $quoted && function_exists( 'buddynext_user_avatar_url' ) ? (string) buddynext_user_avatar_url( (int) $quoted->ID, 96 ) : '';
		$blocks = array(
			'about' => array(
				$hero( (int) $image, (string) $about['title'], (string) ( Demos::all()[ (string) $ctx->state->get( 'demo_id' ) ]['about'] ?? $intro ) ),
				Blocks::section( Blocks::cards( $cols ) . ( $quoted ? Blocks::of_person( (int) $quoted->ID, Blocks::quote( $about['quote'][0], $quoted->display_name, $face ) ) : '' ) ),
				// One row of three: no carousel arrows over the cards.
				Blocks::section( Blocks::head( __( 'From the blog', 'wbcom-demo-installer' ), (string) $c['blog']['intro'] ) . self::posts_block( $all, 'grid', 3 ), true ),
				$close( (int) $join_image ),
			),
			'join'  => array(
				$hero( (int) $join_image, (string) $c['join']['title'], (string) $c['join']['intro'] ),
				Blocks::section( $this->join_steps() ),
				$close( (int) $image ),
			),
			'faq'   => array(
				// Plain details: themes draw their own box around each question (BuddyX does), so no card around it.
				Blocks::section( Blocks::narrow( ( $bare ? Blocks::intro( (string) $c['faq']['title'], (string) $c['faq']['intro'] ) : Blocks::paragraph( $c['faq']['intro'] ) ) . implode( '', array_map( static fn( array $qa ): string => Blocks::details( $qa[0], $qa[1] ), $c['faq']['items'] ) ) ) ),
				$close( (int) $join_image ),
			),
			'blog'  => array(
				Blocks::narrow( Blocks::paragraph( $c['blog']['intro'] ) ),
				// Wbcom Essential's blocks are rendered on the server, so they never go stale in the editor; theme colours
				// keep them matched to BuddyX, BuddyX Pro, Reign or any theme with a palette.
				'<!-- wp:wbcom-essential/category-grid ' . wp_json_encode(
					array(
						'selectedCategories' => $cats,
						'columns'            => max( 1, min( 4, count( $cats ) ) ),
						'showPostCount'      => true,
						'useThemeColors'     => true,
						'imageRatio'         => '0.5', // Wide, short tiles: the categories lead into the posts, not over them.
						'overlayColor'       => '#111111', // Titles stay readable on bright photos.
					)
				) . ' /-->',
				// As wide as the categories above, which fill the theme's own column.
				'<!-- wp:group {"style":{"spacing":{"margin":{"top":"48px","bottom":"48px"}}},"layout":{"type":"default"}} --><div class="wp-block-group" style="margin-top:48px;margin-bottom:48px">' . Blocks::heading( __( 'Latest posts', 'wbcom-demo-installer' ), 2, false, true ) . self::posts_block( $all, 'grid', 9 ) . '</div><!-- /wp:group -->',
			),
		);
		$titles = array(
			'about' => $about['title'],
			'join'  => $c['join']['title'],
			'faq'   => $c['faq']['title'],
			'blog'  => $c['blog']['title'],
		);
		foreach ( self::PAGES as $key ) {
			$found = self::demo_page( $key );
			if ( $found ) {
				// Made before a retry of this step, or kept by the owner from an earlier demo (adopted): never a second copy.
				if ( ! Ledger::has( $this->id(), 'page', $found ) ) {
					$ctx->reused( get_the_title( $found ) );
				}
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $titles[ $key ],
					'post_content' => implode( "\n\n", array_filter( $blocks[ $key ] ) ),
					'post_author'  => $admin,
					'meta_input'   => array(
						'_wbcom_demo_page' => $key,
						'_wbcom_demo_for'  => $ctx->state->site(),
					),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'page ' . $titles[ $key ], $id );
				continue;
			}
			$ctx->record( $this->id(), 'page', (int) $id, 'setup' );
			if ( $bare && ( 'faq' === $key || ( 'about' === $key && $image ) || ( 'join' === $key && $join_image ) ) ) {
				Theme::bare_page( (int) $id ); // The page's own opening shows the title.
			}
		}
	}

	/**
	 * The sign-up button. Members see it as well, and its link takes them into the community, so it never asks for an account.
	 *
	 * @return array{0:string,1:string} Label, link.
	 */
	public function join_button(): array {
		$label = (string) $this->content()['join']['button'];
		if ( 'shop' !== ( new State() )->get( 'niche' ) && preg_match( '/account|sign.?up|register|log.?in/i', $label ) ) {
			$label = __( 'Join in', 'wbcom-demo-installer' ); // The AI's own words for it.
		}
		return array( $label, self::join_url() );
	}

	/**
	 * The last words of a page that asks people to join.
	 */
	public function closing(): string {
		return (string) $this->content()['join']['closing'];
	}

	/**
	 * Where people join: BuddyNext's sign-up when the site has it. It answers wp_registration_url() on public pages only, and
	 * during a build another active product would.
	 */
	public static function join_url(): string {
		$own = in_array( 'buddynext', (array) ( new State() )->get( 'include' ), true ) && is_callable( array( '\BuddyNext\Core\PageRouter', 'signup_url' ) );
		return $own ? (string) \BuddyNext\Core\PageRouter::signup_url() : wp_registration_url();
	}

	/**
	 * How to join, in three cards: on the Join page, and under its own heading on a home page whose layout has it.
	 *
	 * @param bool $titled Whether to put the heading above them.
	 */
	public function join_steps( bool $titled = false ): string {
		$join = $this->content()['join'];
		return ( $titled ? Blocks::head( (string) $join['title'], (string) $join['intro'] ) : '' ) . Blocks::steps( $join['steps'] );
	}

	/**
	 * What the site is about, in one line for the footer: the community's, unless the AI wrote this site's.
	 */
	public function footer_line(): string {
		return (string) ( $this->content()['footer'] ?? '' );
	}

	/**
	 * The published page a demo made for a key (about, join, faq, blog), or 0. One kept from a demo of another site is
	 * not it: that page stays as it is.
	 *
	 * @param string $key Page key.
	 */
	public static function demo_page( string $key ): int {
		$found = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'meta_key'    => '_wbcom_demo_page', // phpcs:ignore WordPress.DB.SlowDBQuery -- four pages, read once per build.
				'meta_value'  => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts' => 50, // One per demo the owner kept.
			)
		);
		$site  = ( new State() )->site();
		foreach ( $found as $page ) {
			if ( (string) get_post_meta( $page->ID, '_wbcom_demo_for', true ) === $site ) {
				return (int) $page->ID;
			}
		}
		return 0;
	}

	/**
	 * A page or blog post the owner edited since the build, and the photos on it.
	 *
	 * @param object $row Ledger row.
	 * @param bool   $ask See parent.
	 */
	public function kept_for_owner( object $row, bool $ask = false ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found, Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature as the parent.
		return in_array( $row->object_type, array( 'category', ...self::PHOTOS ), true ) ? parent::kept_for_owner( $row, $ask ) : self::edited_title( (int) $row->object_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		if ( 'category' === $row->object_type ) {
			return self::remove_unused_term( $id, 'category' );
		}
		return self::delete_post( $id, in_array( $row->object_type, array( 'attachment', 'image' ), true ) );
	}

	/**
	 * The demo's posts through Wbcom Essential's post block (server-rendered), as a carousel or a grid.
	 *
	 * @param int[]  $cats Category ids the block shows.
	 * @param string $mode 'carousel' or 'grid'.
	 * @param int    $n    Posts.
	 */
	private static function posts_block( array $cats, string $mode, int $n ): string {
		return '<!-- wp:wbcom-essential/post-carousel ' . wp_json_encode(
			array(
				'postsPerPage'  => $n,
				'categories'    => $cats,
				'displayMode'   => $mode,
				'slidesPerView' => 3,
				'showImage'     => true,
				'showExcerpt'   => true,
				'showCategory'  => true,
				'showAuthor'    => true,
			)
		) . ' /-->';
	}
}
