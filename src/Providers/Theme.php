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

	/** The setting for the site name's type in the header, per theme. */
	private const NAME = array(
		'Reign'      => 'reign_title_tagline_typography',
		'BuddyX'     => 'site_title_typography_option',
		'BuddyX Pro' => 'site_title_typography_option',
	);

	/** Size of a site name that stands in for a logo: up to 28 characters, and longer. */
	private const NAME_SIZES = array( '22px', '18px' );

	/** Post meta on the placeholder logo (see mark()). */
	private const MARK_META = '_wbcom_demo_mark';

	/** BuddyX Pro's Logo Size for the placeholder; the owner's own logo goes back to the theme's 150px. */
	private const MARK_SIZE = '44px';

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
	 * How wide every page of a site we build is, header and footer included, and the space the themes keep at each side inside it.
	 */
	private const WIDTH  = 1440;
	private const GUTTER = 15;

	/**
	 * The width of the theme's header and content in pixels, so products and page sections line up with it. 0 on a theme we do not set up.
	 */
	public static function content_width(): int {
		if ( ! in_array( self::theme_family(), array( 'BuddyX', 'BuddyX Pro', 'Reign' ), true ) ) {
			return 0;
		}
		// header() sets ours later in the build. A site that keeps its look, or a width in %, has what the theme starts with.
		if ( ! self::width_chosen() && 'keep' !== ( new State() )->get( 'look' ) ) {
			return self::WIDTH;
		}
		if ( preg_match( '/^(\d{3,4})px$/', (string) get_theme_mod( 'site_container_width', '' ), $m ) ) {
			return (int) $m[1];
		}
		return 'BuddyX Pro' === self::theme_family() ? 1300 : 1170;
	}

	/**
	 * Whether the theme has a width other than its own. Reign saves its 1170px by itself when it is switched on.
	 */
	private static function width_chosen(): bool {
		return ! in_array( (string) get_theme_mod( 'site_container_width', '' ), 'Reign' === self::theme_family() ? array( '', '1170px' ) : array( '' ), true );
	}

	/**
	 * The width of a page section's content, which starts and ends where the header's does.
	 */
	public static function section_width(): int {
		$width = self::content_width();
		return $width ? $width - 2 * self::GUTTER : 1140;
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
		$this->header();
		$slug = (string) $ctx->state->get( 'brand' );
		if ( '' === $slug ) {
			$this->wordmark();
			$this->mark( $ctx );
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
		if ( get_theme_mod( 'custom_logo' ) ) {
			self::show_name( false );
		}
	}

	/**
	 * The sign-in buttons and the line under the footer, in the theme's own settings. A setting the owner changed stays.
	 */
	private function header(): void {
		$theme = self::theme_family();
		$line  = array(
			'Reign'      => 'reign_footer_copyright_text',
			'BuddyX'     => 'site_copyright_text',
			'BuddyX Pro' => 'site_copyright_text',
		)[ $theme ] ?? '';
		// Empty, or the text Reign saves by itself when it is switched on.
		if ( '' !== $line && in_array( (string) get_theme_mod( $line, '' ), array( '', '&copy; [current_year] - [site_title] | Theme by [theme_author]' ), true ) ) {
			// BuddyX and BuddyX Pro print the Privacy Policy link themselves; Reign does for its tag, which a copy older than 8.2.1's second zip would print as it is.
			$privacy = 'Reign' === $theme && function_exists( 'reign_footer_privacy_link' ) ? '[privacy_policy]' : '';
			Snapshot::write( 'theme_mod:' . $line, '<span>&copy; [current_year] [site_title]</span>' . $privacy ); // The themes fill in the year and name.
		}
		if ( 'BuddyX' === $theme && '' === (string) get_theme_mod( 'site_logo_size', '' ) ) {
			Snapshot::write( 'theme_mod:site_logo_size', 'compact' ); // BuddyX 5.3.3 and later; an older copy ignores it.
		}
		if ( self::content_width() && ! self::width_chosen() ) {
			Snapshot::write( 'theme_mod:site_container_width', self::WIDTH . 'px' ); // The header and footer end where the page's sections and the products do.
		}
		if ( in_array( $theme, array( 'BuddyX', 'BuddyX Pro' ), true ) && '' === (string) get_theme_mod( 'site_header_button_style', '' ) ) {
			// BuddyX shows icons on phones whatever the style is, BuddyX Pro beside a logo and name. It keeps the buttons beside a name alone.
			$style = 'BuddyX' === $theme || get_theme_mod( 'custom_logo' ) || function_exists( 'imagefilter' ) ? 'text-button' : self::button_style( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
			if ( '' !== $style ) {
				Snapshot::write( 'theme_mod:site_header_button_style', $style );
			}
		}
	}

	/**
	 * BuddyX Pro's sign-in links that leave the site's name whole on a phone: it has two lines there, of about 8 letters
	 * beside two buttons, 10 beside plain words, and more beside icons, the theme's default.
	 *
	 * @param string $name Site name.
	 * @return string The theme's setting, '' for its default.
	 */
	public static function button_style( string $name ): string {
		foreach ( array(
			8  => 'text-button',
			10 => 'only-text',
		) as $room => $style ) {
			$lines = explode( "\n", wordwrap( $name, $room, "\n" ) );
			if ( count( $lines ) <= 2 && max( array_map( 'mb_strlen', $lines ) ) <= $room ) {
				return $style;
			}
		}
		return '';
	}

	/**
	 * The site's name as its logo, when it has none: small enough that the menu keeps its room. A logo the owner adds later
	 * takes its place (logo_changed()).
	 */
	private function wordmark(): void {
		$setting = self::NAME[ self::theme_family() ] ?? '';
		$saved   = '' !== $setting ? (array) get_theme_mod( $setting, array() ) : array();
		if ( '' === $setting || get_theme_mod( 'custom_logo' ) || ! empty( $saved['font-size'] ) ) {
			return; // No such setting, or the owner has a logo or a size of their own.
		}
		$size = self::NAME_SIZES[ (int) ( mb_strlen( get_bloginfo( 'name' ) ) > 28 ) ];
		Snapshot::write(
			'theme_mod:' . $setting,
			array_filter( $saved ) + array(
				'font-family'    => '',
				'variant'        => '700',
				'font-size'      => $size,
				'line-height'    => '1.2',
				'letter-spacing' => '0',
				'text-transform' => 'none',
			)
		);
	}

	/**
	 * A placeholder logo beside the name until the owner adds theirs: a sign of what the site is about (media/brand/marks), in
	 * the site's main colour. Also the browser tab's icon, and only that on a Reign before 8.2.1's second zip, which shows a logo or the name.
	 *
	 * @param Context $ctx Context.
	 */
	private function mark( Context $ctx ): void {
		$theme  = self::theme_family();
		$beside = in_array( $theme, array( 'BuddyX', 'BuddyX Pro' ), true ) || ( 'Reign' === $theme && function_exists( 'reign_shows_logo_and_title' ) );
		$header = $beside && ! get_theme_mod( 'custom_logo' );
		$icon   = ! get_option( 'site_icon' );
		$src    = WBCOM_DEMO_DIR . 'media/brand/marks/' . sanitize_key( (string) $ctx->state->get( 'recipe' ) ) . '.png';
		if ( ( ! $header && ! $icon ) || ! is_readable( $src ) || ! function_exists( 'imagefilter' ) ) {
			return; // They have their own, or this server cannot colour a picture: the name stands alone, as before.
		}
		$look  = \WbcomDemo\Core\Looks::all()[ (string) $ctx->state->get( 'style' ) ] ?? null;
		$image = imagecreatefrompng( $src );
		if ( ! $image ) {
			return;
		}
		// Black takes the colour, white stays white, the corners stay clear.
		imagefilter( $image, IMG_FILTER_COLORIZE, ...array_map( 'hexdec', str_split( ltrim( (string) ( $look[1] ?? '#334155' ), '#' ), 2 ) ) );
		imagesavealpha( $image, true );
		$tmp = get_temp_dir() . wp_unique_filename( get_temp_dir(), 'placeholder-logo.png' );
		$id  = imagepng( $image, $tmp ) ? $ctx->attachment( $tmp, (int) get_current_user_id(), $this->id(), 'setup' ) : 0;
		wp_delete_file( $tmp );
		if ( ! $id ) {
			return;
		}
		update_post_meta( $id, self::MARK_META, 1 );
		update_post_meta( $id, '_wp_attachment_image_alt', '' ); // WordPress then reads the logo's link as the site's name.
		if ( $header ) {
			Snapshot::write( 'theme_mod:custom_logo', $id );
			if ( 'BuddyX Pro' === $theme && in_array( (string) get_theme_mod( 'logo_size', '' ), array( '', '150px' ), true ) ) {
				Snapshot::write( 'theme_mod:logo_size', self::MARK_SIZE );
			} elseif ( 'Reign' === $theme ) {
				self::show_name( true );
			}
		}
		if ( $icon ) {
			Snapshot::write( 'site_icon', $id );
		}
	}

	/**
	 * Whether the header shows our placeholder, which stands beside the name, not in its place.
	 *
	 * @param int $id The theme's custom logo.
	 */
	private static function is_mark( int $id ): bool {
		return $id && get_post_meta( $id, self::MARK_META, true );
	}

	/**
	 * Show or hide the name beside the logo. Without a logo, Reign shows the name by itself.
	 *
	 * @param bool $show Show it.
	 */
	private static function show_name( bool $show ): void {
		$theme = self::theme_family();
		if ( 'BuddyX' === $theme ) {
			Snapshot::write( 'theme_mod:display_header_text', $show );
		} elseif ( 'BuddyX Pro' === $theme ) {
			Snapshot::write( 'theme_mod:header_textcolor', $show ? '' : 'blank' ); // WordPress's own "Display Site Title and Tagline".
		} elseif ( 'Reign' === $theme ) {
			Snapshot::write( 'theme_mod:reign_logo_with_title', $show ? 1 : 0 );
		}
	}

	/**
	 * The owner adds their logo where the demo showed the name as text: the logo takes its place. Without one, the name is back.
	 *
	 * @param mixed $before Theme settings before.
	 * @param mixed $after  Theme settings now.
	 */
	public static function logo_changed( $before, $after ): void {
		$logo   = static fn( $mods ): bool => ! empty( $mods['custom_logo'] ) && ! self::is_mark( (int) $mods['custom_logo'] );
		$has    = $logo( $after );
		$theme  = self::theme_family();
		$name   = (array) ( $after[ self::NAME[ $theme ] ?? '' ] ?? array() );
		$status = ( new State() )->get( 'status' );
		if ( ( $before['custom_logo'] ?? '' ) !== ( $after['custom_logo'] ?? '' ) && in_array( $status, array( State::BUILT, State::IDLE ), true ) ) {
			self::footer_brand_changed();
		}
		if ( $logo( $before ) === $has || ! in_array( $name['font-size'] ?? '', self::NAME_SIZES, true )
			|| ! in_array( $status, array( State::BUILT, State::IDLE ), true ) ) {
			return; // Not the name this plugin set as the logo, or a build or removal is writing.
		}
		if ( $has && self::MARK_SIZE === ( $after['logo_size'] ?? '' ) ) {
			State::BUILT === $status ? Snapshot::write( 'theme_mod:logo_size', '150px' ) : remove_theme_mod( 'logo_size' );
		}
		if ( State::BUILT === $status ) {
			self::show_name( ! $has ); // Remove everything puts it back.
		} elseif ( 'BuddyX' === $theme ) {
			set_theme_mod( 'display_header_text', ! $has );
		} elseif ( 'BuddyX Pro' === $theme ) {
			$has ? set_theme_mod( 'header_textcolor', 'blank' ) : remove_theme_mod( 'header_textcolor' );
		} elseif ( 'Reign' === $theme ) {
			remove_theme_mod( 'reign_logo_with_title' );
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
		$by_crowd = self::community_first( $ctx->state ) || ( '' === (string) $ctx->state->get( 'demo_id' ) && ! array_filter( $parts, static fn( array $x ): bool => ! $x[0]->community() && ! empty( $x[1]['hero'] ) ) );
		// The starting point says what the site is about: an events idea opens with its events, whatever else it has.
		$main = self::main_product( $ctx->state );
		foreach ( $by_crowd ? array() : $parts as $n => list( $p, $part ) ) {
			if ( $main === $p->id() && ! empty( $part['hero'] ) ) {
				$hero = $part['hero'];
				$lead = $n;
			}
		}
		foreach ( $lead < 0 ? $parts : array() as $n => list( $p, $part ) ) {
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
		$layout  = \WbcomDemo\Core\Layouts::all()[ (string) $ctx->state->get( 'layout' ) ] ?? array();
		$admin   = (int) get_current_user_id();
		$hero    = $hero ? $hero : $fallback;
		$photo   = ! empty( $hero['image'] ) ? $ctx->attachment( (string) $hero['image'], $admin, $this->id(), 'setup' ) : 0;
		$shape   = $photo ? (string) ( $layout['hero'] ?? 'own' ) : 'own'; // The other two need a photo.
		$own     = $lead >= 0 ? (array) ( $parts[ array_key_first( $parts ) ][1]['lead'] ?? array() ) : array();
		$opening = 'own' === $shape ? (string) ( $own['opening'] ?? '' ) : '';
		if ( '' !== $opening ) {
			$parts[ array_key_first( $parts ) ][1]['sections'] = (array) ( $own['sections'] ?? array() );
			unset( $parts[ array_key_first( $parts ) ][1]['more'] );
		}
		if ( '' !== $opening || $layout ) {
			$parts = array_filter( $parts, static fn( array $x ): bool => ! in_array( $x[0]->id(), (array) ( $own['skip'] ?? array() ), true ) );
		}
		$asked = (array) ( ( (array) $ctx->state->get( 'brief' ) )['parts'] ?? array() );
		$first = array();
		foreach ( $parts as list( $p, $part ) ) {
			if ( in_array( $p->id(), $asked, true ) ) {
				$first = array_merge( $first, array_slice( array_values( (array) ( $part['sections'] ?? array() ) ), 0, 1 ) );
			}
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
		$pages  = Registry::get( 'pages' );
		$pages  = $pages instanceof Pages && $ctx->includes( 'pages' ) ? $pages : null;
		$closed = $hero && 'members' === $ctx->state->get( 'access' );
		if ( $closed ) {
			// Everything inside is closed to visitors: they get a welcome page that says what is there, not a row of locked boxes.
			$inside = array();
			foreach ( $parts as list( $p, $part ) ) {
				if ( ! empty( $part['hero'] ) && $part['hero'] !== $hero ) {
					$inside[] = Blocks::heading( (string) $part['hero']['title'], 3, false, true ) . Blocks::paragraph( (string) $part['hero']['text'] );
				}
			}
			$sections        = array_filter( array( $inside ? Blocks::head( __( 'What is inside', 'wbcom-demo-installer' ), '' ) . Blocks::cards( array_slice( $inside, 0, 3 ) ) : '' ) );
			$people          = array();
			$stats           = array();
			$crowd           = array();
			$opening         = '';
			$layout['steps'] = true;
			$shape           = 'own' === $shape ? 'photo' : $shape;
			$join            = $pages ? $pages->join_button() : array( __( 'Join in', 'wbcom-demo-installer' ), Pages::join_url() );
			// Both fit everyone: signed-in members go straight in, visitors sign up or log in first.
			$hero['buttons'] = array( $join, array( __( 'Members area', 'wbcom-demo-installer' ), (string) ( $hero['buttons'][0][1] ?? home_url( '/' ) ) ) );
			$hero['cta']     = $join;
		}
		$stats = $by_crowd ? array_merge( $crowd, $stats ) : array_merge( $stats, $crowd ); // The lead's numbers first.
		if ( $by_crowd ) {
			$sections = array_merge( $people, $sections ); // The members section opens a community demo's page.
			$people   = array();
		}
		if ( $layout && $first && ! $closed ) { // Everything the owner asked for is on the page before anything shows a second section.
			$sections = array_merge( $first, array_diff( array_merge( $sections, $people ), $first ) );
			$people   = array();
		}
		$numbers = '';
		$body    = '';
		$band    = '' !== $opening; // Whether the section above is drawn as a band.
		if ( $hero && 'split' === $shape ) {
			$words = Blocks::intro( (string) $hero['title'], (string) $hero['text'] ) . ( ! empty( $hero['buttons'] ) ? Blocks::buttons( $hero['buttons'] ) : '' );
			$body  = Blocks::section( Blocks::split( $words, Blocks::image( $photo, '4/3' ), 50, true ), true );
			$band  = true;
		} elseif ( $hero ) {
			// The same photo header as About and Join (Pages provider): one look for every page, built here on every path.
			$inner = Blocks::heading( (string) $hero['title'], 1, true ) . Blocks::paragraph( (string) $hero['text'] ) . ( ! empty( $hero['buttons'] ) ? Blocks::buttons( $hero['buttons'] ) : '' );
			$body  = '' !== $opening ? Blocks::section( $opening, true ) : ( $photo ? Blocks::cover( $photo, $inner, $layout ? 480 : 420 ) : Blocks::section( $inner ) );
		}
		$stats = $layout ? array_values( array_filter( $stats, static fn( array $x ): bool => $x[0] > 1 ) ) : $stats;
		if ( $layout ? $layout['numbers'] && count( $stats ) > 2 : $stats && '' === $opening ) {
			// The four that matter most: products list theirs first, the community's follow.
			$numbers = Blocks::section( Blocks::numbers( array_slice( $stats, 0, 4 ) ) );
			$body   .= $numbers;
			$band    = false;
		}
		$how = $closed || ! $main ? array() : ( Registry::get( $main )?->how_to_start() ?? array() ); // The main product's own way in; a community, and a closed site, join first.
		if ( ! empty( $layout['steps'] ) && $how ) {
			array_unshift( $sections, Blocks::head( (string) $how[0], (string) $how[1] ) . Blocks::steps( array_slice( $how, 2 ) ) );
		} elseif ( ! empty( $layout['steps'] ) && $pages ) {
			$sections = $closed ? array_merge( $sections, array( $pages->join_steps( true ) ) ) : array_merge( array( $pages->join_steps( true ) ), $sections );
		}
		// A page people read to the end, on a phone too: three sections (and the steps), or every part the owner asked for. The menu has the rest.
		foreach ( array_slice( array_merge( $sections, $people ), 0, $layout ? max( 3, count( $first ) ) + (int) ! empty( $layout['steps'] ) : null ) as $section ) {
			$band  = ! $band; // Every second one is a band.
			$body .= Blocks::section( (string) $section, $band );
		}
		if ( $hero && ! empty( $hero['buttons'] ) && 'statement' !== self::footer_kind( $ctx ) ) { // That footer is the page's last word.
			$cta   = ! empty( $hero['cta'] ) ? $hero['cta'] : $hero['buttons'][0];
			$over  = $photo && 'band' !== ( $layout['closing'] ?? '' );
			$last  = Blocks::heading( (string) ( $hero['closing'] ?? $hero['title'] ), 2, $over, true ) . Blocks::buttons( array( $cta ) );
			$body .= $over ? Blocks::cover( $photo, $last, 280 ) : Blocks::section( $last, ! $band ); // The photo that opened the page closes it.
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
	 * The other pages lose what quoted a sample person, and get the site's own name where the demo's stood.
	 *
	 * @param string[] $renamed The demo's name and the site's own, when that came back.
	 */
	public static function drop_home_numbers( array $renamed = array() ): void {
		$id   = (int) get_option( 'page_on_front' );
		$data = $id ? get_post_meta( $id, self::HOME_META, true ) : '';
		if ( is_array( $data ) ) {
			self::without_samples( $id, (string) ( $data['parts']['stats'] ?? '' ), $renamed );
		}
		foreach ( Pages::PAGES as $key ) {
			$page = Pages::demo_page( $key );
			if ( $page ) {
				self::without_samples( $page, '', $renamed );
			}
		}
		self::footer_without_samples( $renamed );
	}

	/**
	 * The footer we made, once the demo ends: the site's own name where the demo's stood, and no link to a page or a
	 * category that went with the samples. A menu does that by itself; the footer's links are blocks.
	 *
	 * @param string[] $renamed See drop_home_numbers().
	 */
	private static function footer_without_samples( array $renamed ): void {
		foreach ( (array) get_option( 'widget_block', array() ) as $k => $w ) {
			$text = is_array( $w ) ? (string) ( $w['content'] ?? '' ) : '';
			if ( ! str_contains( $text, 'wbcom-footer' ) && ! str_contains( $text, 'needs-' ) ) {
				continue;
			}
			$text = $renamed ? str_replace( $renamed[0], $renamed[1], $text ) : $text;
			$text = (string) preg_replace_callback(
				'#<!-- wp:list-item \{"className":"needs-(page|term)-(\d+)"\} -->.*?<!-- /wp:list-item -->#s',
				static fn( array $m ): string => ( 'page' === $m[1] ? 'publish' === get_post_status( (int) $m[2] ) : (bool) term_exists( (int) $m[2] ) ) ? $m[0] : '',
				$text
			);
			// A list left without links goes with its title.
			$text = (string) preg_replace( '#<!-- wp:heading (?:(?!<!-- ).)*<!-- /wp:heading --><!-- wp:list --><ul class="wp-block-list"></ul><!-- /wp:list -->#s', '', $text );
			if ( $text !== $w['content'] ) {
				Snapshot::amend( 'widget_block', $k, array( 'content' => $text ) + $w );
			}
		}
	}

	/**
	 * Take out of one of the demo's own pages what only the sample content filled.
	 *
	 * @param int      $id      Page.
	 * @param string   $numbers Its numbers row, '' for none.
	 * @param string[] $renamed See drop_home_numbers().
	 */
	private static function without_samples( int $id, string $numbers, array $renamed ): void {
		$content = (string) get_post_field( 'post_content', $id );
		$out     = '' !== $numbers ? str_replace( $numbers, '', $content ) : $content;
		if ( $renamed && '' === self::edited_title( $id ) ) { // A page the owner edited keeps their words.
			$out = str_replace( $renamed[0], $renamed[1], $out );
		}
		$blocks = parse_blocks( $out );
		$home   = (int) get_option( 'page_on_front' ) === $id;
		$drop   = static function ( array $blocks ) use ( &$drop, $home ): array {
			$kept = array();
			foreach ( $blocks as $b ) {
				if ( isset( self::PICKED[ (string) $b['blockName'] ] ) ) {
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
				if ( str_contains( (string) ( $b['attrs']['className'] ?? '' ), Blocks::SECTION ) && self::is_empty_section( $b, $home ) ) {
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
		$kept   = $drop( $blocks );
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
	 * @param bool                $home    On the home page a person's card is what its section is there for; elsewhere it is one part of it.
	 */
	private static function is_empty_section( array $section, bool $home ): bool {
		$own   = array();
		$title = false;
		$find  = static function ( array $blocks ) use ( &$find, &$own, &$title, $home ): void {
			foreach ( $blocks as $b ) {
				if ( $b['blockName'] && ( 'core/query' === $b['blockName'] || ! str_starts_with( $b['blockName'], 'core/' ) || ( $home && null !== self::person_of( $b ) ) ) ) {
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
		$shown = array_filter(
			$own,
			static function ( array $b ): bool {
				$html = self::person_gone( $b ) ? '' : render_block( $b );
				// A list of posts without a link is its own "No posts found" line.
				return 'wbcom-essential/post-carousel' === $b['blockName'] ? str_contains( $html, '<a ' ) : ( '' !== trim( wp_strip_all_tags( $html ) ) || str_contains( $html, '<img' ) );
			}
		);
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
		$main   = self::main_product( $ctx->state );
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
	 * The product the site is about: the gallery demo's, else the one the starting point is named for.
	 *
	 * @param State $state Build state.
	 */
	private static function main_product( State $state ): string {
		$demo = (string) $state->get( 'demo_id' );
		return \WbcomDemo\Core\Demos::main( '' !== $demo ? $demo : (string) $state->get( 'recipe' ) );
	}

	/**
	 * Whether the site is about its community, so the home page opens with the members.
	 *
	 * @param State $state Build state.
	 */
	private static function community_first( State $state ): bool {
		return 'community' === (string) $state->get( 'lead' ) || ( '' === (string) $state->get( 'demo_id' ) && 'community' === $state->get( 'recipe' ) );
	}

	/**
	 * Whether the home page can open with this product: only then is its home picture shown.
	 *
	 * @param Provider $provider Provider.
	 * @param State    $state    Build state.
	 */
	public static function can_lead( Provider $provider, State $state ): bool {
		if ( self::community_first( $state ) ) {
			return $provider->community();
		}
		$main = self::main_product( $state );
		return $main === $provider->id() || ! in_array( $main, (array) $state->get( 'include' ), true );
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
		$free = $name;
		$i    = 2;
		while ( wp_get_nav_menu_object( $free ) ) {
			$free = $name . ' ' . ( $i++ ); // A kept demo has one with this name, which wp_create_nav_menu() refuses.
		}
		$id = wp_create_nav_menu( $free );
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
			if ( 'eventonomy' === $p->id() && 'Reign' !== self::theme_family() ) {
				continue; // Its own template is full width with one title; a template of BuddyX would add a second "Events".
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
	 * A page whose content brings its own title: full width, without the theme's title bar.
	 *
	 * @param int $id Page id.
	 */
	public static function bare_page( int $id ): void {
		if ( 'Reign' === self::theme_family() ) {
			self::hide_title( $id );
		} else {
			self::no_sidebar( $id, true ); // Page Full Screen on BuddyX and BuddyX Pro prints no title.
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
	 * The theme's footer areas, and those of them without a widget.
	 *
	 * @return array{0:string[],1:string[],2:array<string,mixed>} All, the empty ones, and the widgets by area.
	 */
	private static function footer_areas(): array {
		global $wp_registered_sidebars;
		$sidebars = (array) get_option( 'sidebars_widgets', array() );
		$footer   = (array) apply_filters( 'wbcom_demo_footer_areas', array( 'footer-1', 'footer-2', 'footer-3', 'footer-4', 'footer-widget-area' ), get_template() );
		foreach ( array_intersect( $footer, array_keys( $sidebars ) ) as $area ) {
			// A widget deleted while another theme was on comes back in the list when this one returns: nothing shows there.
			$sidebars[ $area ] = array_values( array_filter( (array) $sidebars[ $area ], static fn( $w ): bool => ! preg_match( '/^(.+)-(\d+)$/', (string) $w, $m ) || isset( ( (array) get_option( 'widget_' . $m[1] ) )[ (int) $m[2] ] ) ) );
		}
		$footer = array_values( array_filter( $footer, static fn( $a ): bool => isset( $wp_registered_sidebars[ $a ] ) ) );
		return array( $footer, array_values( array_filter( $footer, static fn( $a ): bool => empty( $sidebars[ $a ] ) ) ), $sidebars );
	}

	/**
	 * Which footer this site gets: 'columns', 'light', 'compact' or 'statement', from its layout, else from its starting point.
	 * '' when the owner has widgets in a footer area: then only simple columns fit beside them. Asked before the footer is
	 * made, by the pages that end differently above a statement.
	 *
	 * @param Context $ctx Context.
	 */
	public static function footer_kind( Context $ctx ): string {
		list( $all, $empty ) = self::footer_areas();
		if ( ! $all || $all !== $empty ) {
			return '';
		}
		$layouts = \WbcomDemo\Core\Layouts::all();
		$kind    = (string) ( $layouts[ (string) $ctx->state->get( 'layout' ) ]['footer'] ?? '' );
		if ( 'statement' === $kind && ! $ctx->includes( 'pages' ) ) {
			return 'columns'; // No Join page to send people to.
		}
		if ( '' !== $kind ) {
			return $kind;
		}
		return array(
			'learning'  => 'light',
			'directory' => 'light',
			'services'  => 'light',
			'shop'      => 'light',
			'jobs'      => 'compact',
		)[ self::subject( $ctx->state ) ] ?? 'columns';
	}

	/**
	 * What the site is mostly about, from its main product: a starting point with a line in content/footers.php.
	 *
	 * @param State $state Build state.
	 */
	private static function subject( State $state ): string {
		return match ( self::main_product( $state ) ) {
			'buddynext', 'buddypress', 'peepso', 'jetonomy', 'mediaverse' => 'community',
			'eventonomy' => 'events',
			'learnomy', 'learndash', 'lifterlms', 'sensei', 'tutorlms' => 'learning',
			'careerboard', 'jobmanager' => 'jobs',
			'listora', 'geodirectory' => 'directory',
			'sellservices', 'woosellservices' => 'services',
			'woocommerce', 'dokan', 'wcfm', 'wcvendors' => 'shop',
			default => 'everything',
		};
	}

	/**
	 * The footer: who the site is, its links in groups, and the theme's own copyright line under it. One block widget in the
	 * theme's first footer area, in one of four designs (the themes style .wbcom-footer), edited under Appearance > Widgets.
	 * Written through Snapshot, so Remove everything puts the owner's widgets back.
	 *
	 * @param Context $ctx Context.
	 */
	private function footer( Context $ctx ): void {
		list( $footer, $areas, $sidebars ) = self::footer_areas();
		$kind                              = self::footer_kind( $ctx );
		$blocks                            = (array) get_option( 'widget_block', array() );
		// The column with the site's name that an earlier demo left: it stays the only one, on the tone it was made for.
		$kept = '';
		foreach ( array_merge( array(), ...array_values( array_intersect_key( $sidebars, array_flip( $footer ) ) ) ) as $w ) {
			$text  = str_starts_with( (string) $w, 'block-' ) ? (string) ( $blocks[ (int) substr( $w, 6 ) ]['content'] ?? '' ) : '';
			$kept .= preg_match( '/^<!-- wp:(group \{"className":"wbcom-footer|site-title \{"level":3,"isLink":false|site-logo \{"width":(?:140|48))/', $text ) ? $text : '';
		}
		// Also for a footer that is full: the look changed the colour of its text.
		$tone = '' === $kind ? '' : ( 'light' === $kind ? 'light' : 'dark' );
		$dark = self::footer_colours( $ctx, '' === $kept ? $tone : ( str_contains( $kept, '#ffffff' ) ? 'dark' : 'light' ) );
		if ( ! $areas || '' !== $kept ) {
			return;
		}
		$groups = $this->footer_groups( $ctx );
		if ( count( $groups ) < 2 && in_array( $kind, array( 'columns', 'light' ), true ) ) {
			$kind = 'compact'; // One short list does not fill columns.
		}
		$brand = self::footer_brand( (int) get_theme_mod( 'custom_logo' ), $dark );
		$about = $this->footer_about( $ctx, $dark );
		$lists = array_map( static fn( array $g ): string => Blocks::heading( $g[0], 3, $dark, true ) . Blocks::links( $g[1] ), array_values( $groups ) );
		$areas = '' === $kind ? $areas : array( $areas[0] );
		if ( '' === $kind ) {
			$parts = array_merge( array( '<!-- wp:group {"className":"wbcom-footer-who"} --><div class="wp-block-group wbcom-footer-who">' . $brand . $about . '</div><!-- /wp:group -->' ), $lists );
		} elseif ( 'columns' === $kind ) {
			$parts = array( Blocks::columns( array_merge( array( $brand . $about ), $lists ) ) );
		} elseif ( 'light' === $kind ) {
			$parts = array( Blocks::columns( array( $brand, $about ) ) . Blocks::columns( $lists ) );
		} elseif ( 'compact' === $kind ) {
			$each  = (int) ceil( 6 / max( 1, count( $groups ) ) );
			$parts = array( $brand . Blocks::links( array_slice( array_merge( ...array_map( static fn( array $g ): array => array_slice( $g[1], 0, $each ), array_values( $groups ) ) ), 0, 6 ) ) );
		} else {
			$pages = Registry::get( 'pages' );
			$join  = $pages instanceof Pages && $ctx->includes( 'pages' ) ? Blocks::buttons( array( $pages->join_button() ) ) : '';
			$parts = array( Blocks::columns( array_merge( array( $brand . Blocks::heading( $this->footer_statement( $ctx ), 2, $dark, true ) . $join ), $lists ) ) );
		}
		$next = max( 1, (int) max( array_merge( array( 0 ), array_filter( array_keys( $blocks ), 'is_int' ) ) ) + 1 );
		foreach ( $parts as $k => $part ) {
			$area              = $areas[ min( $k, count( $areas ) - 1 ) ]; // A theme with a single footer area (Reign) gets them side by side.
			$blocks[ $next ]   = array( 'content' => '' === $kind ? $part : sprintf( '<!-- wp:group {"className":"wbcom-footer is-%1$s"} --><div class="wp-block-group wbcom-footer is-%1$s">%2$s</div><!-- /wp:group -->', $kind, $part ) );
			$sidebars[ $area ] = array_merge( (array) ( $sidebars[ $area ] ?? array() ), array( 'block-' . $next ) );
			++$next;
		}
		$blocks['_multiwidget'] = 1;
		Snapshot::write( 'widget_block', $blocks );
		Snapshot::write( 'sidebars_widgets', $sidebars );
	}

	/**
	 * The footer's links: the groups of the main menu, each with its title.
	 *
	 * @param Context $ctx Context.
	 * @return array<string,array{0:string,1:array<int,array{0:string,1:string,2?:string}>}> Title, then the links for Blocks::links().
	 */
	private function footer_groups( Context $ctx ): array {
		$main = static fn( array $items ): array => array_values( array_filter( $items, static fn( array $item ): bool => empty( $item['minor'] ) ) ); // The short list keeps the main links.
		// The class names the page or category a link needs: gone when the demo ends, the link goes too (footer_without_samples()).
		$pair   = static fn( array $item ): array => ! empty( $item['page_id'] )
			? array( (string) $item['title'], (string) get_permalink( (int) $item['page_id'] ), 'needs-page-' . (int) $item['page_id'] )
			: array( (string) $item['title'], (string) ( $item['url'] ?? '' ), ! empty( $item['term_id'] ) ? 'needs-term-' . (int) $item['term_id'] : '' );
		$groups = array_filter( array_map( $main, $this->grouped( $ctx ) ) );
		$titles = self::groups();
		$from   = array_column( $groups['explore'] ?? array(), 'from' );
		$lists  = array_map( static fn( array $items ): array => array_map( $pair, $items ), $groups );
		if ( 1 === count( $from ) ) { // One product: its own column, with what its home page opening offers.
			$titles['explore'] = $lists['explore'][0][0];
			$offer             = Registry::get( $from[0] )?->home( $ctx )['hero'] ?? array();
			$lists             = array( 'explore' => ( $offer['links'] ?? $offer['buttons'] ?? array() ) ? array_values( $offer['links'] ?? $offer['buttons'] ) : $lists['explore'] ) + $lists;
		}
		if ( array( 'woocommerce' ) === $from ) {
			$lists['explore'] = array_merge( $lists['explore'], array_map( $pair, WooCommerce::category_links() ) );
		}
		$out = array();
		foreach ( $lists as $key => $links ) {
			$links = array_filter( $links, static fn( array $l ): bool => '' !== (string) $l[1] );
			if ( $links ) {
				$out[ $key ] = array( (string) $titles[ $key ], array_slice( array_values( $links ), 0, 5 ) );
			}
		}
		return $out;
	}

	/**
	 * What the site is about, under its name: what the AI wrote for it, else the words for its subject.
	 *
	 * @param Context $ctx  Context.
	 * @param bool    $dark Whether the footer is dark.
	 */
	private function footer_about( Context $ctx, bool $dark ): string {
		$ready = require WBCOM_DEMO_DIR . 'content/footers.php';
		$pages = Registry::get( 'pages' );
		$text  = $pages instanceof Pages && $ctx->includes( 'pages' ) ? $pages->footer_line() : '';
		$text  = '' === $text || $ready['community'] === $text ? (string) $ready[ self::subject( $ctx->state ) ] : $text;
		return $dark ? '<!-- wp:paragraph {"style":{"color":{"text":"#d9e0e8"}}} --><p class="has-text-color" style="color:#d9e0e8">' . Blocks::text( $text ) . '</p><!-- /wp:paragraph -->' : Blocks::paragraph( $text );
	}

	/**
	 * The one large sentence of a statement footer: the tagline when it is short enough to be large, else the line about the site.
	 *
	 * @param Context $ctx Context.
	 */
	private function footer_statement( Context $ctx ): string {
		$line = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		return '' !== $line && mb_strlen( $line ) <= 90 ? $line : wp_specialchars_decode( wp_strip_all_tags( $this->footer_about( $ctx, false ) ), ENT_QUOTES );
	}

	/**
	 * The name in the footer, with our placeholder logo, which reads on every colour. The owner's own logo may not (it is made for
	 * their header, and a light footer is dark in dark mode), so with one the name stands alone.
	 *
	 * @param int  $logo The theme's custom logo, 0 for none.
	 * @param bool $dark Whether the footer is dark.
	 */
	private static function footer_brand( int $logo, bool $dark ): string {
		$name = '<!-- wp:site-title {"level":0,"isLink":false' . ( $dark ? ',"style":{"color":{"text":"#ffffff"}}' : '' ) . '} /-->';
		if ( self::is_mark( $logo ) ) {
			$name = '<!-- wp:site-logo {"width":40} /-->' . $name;
		}
		return '<!-- wp:group {"className":"wbcom-footer-brand"} --><div class="wp-block-group wbcom-footer-brand">' . $name . '</div><!-- /wp:group -->';
	}

	/**
	 * The owner adds, changes or removes their logo: the placeholder leaves the footer, or comes back. A footer they edited stays.
	 */
	private static function footer_brand_changed(): void {
		foreach ( (array) get_option( 'widget_block', array() ) as $k => $w ) {
			if ( ! is_array( $w ) || ! str_contains( (string) ( $w['content'] ?? '' ), 'wbcom-footer-brand' ) ) {
				continue;
			}
			$text = (string) preg_replace_callback(
				'#<!-- wp:group \{"className":"wbcom-footer-brand"\} -->.*?<!-- /wp:group -->#s',
				static fn( array $m ): string => preg_match( '#-brand"><!-- wp:site-(logo|title) [^>]+/-->(<!-- wp:site-title [^>]+/-->)?</div>#', $m[0] )
					? self::footer_brand( (int) get_theme_mod( 'custom_logo' ), str_contains( (string) $w['content'], '#ffffff' ) ) : $m[0],
				$w['content']
			);
			if ( $text !== $w['content'] ) {
				Snapshot::amend( 'widget_block', $k, array( 'content' => $text ) + $w );
			}
		}
	}

	/**
	 * The footer's colours, all of them, in the theme's own colour settings: white text on a dark shade of the site's main
	 * colour, or dark text on the page's own colour.
	 *
	 * @param Context $ctx  Context.
	 * @param string  $tone 'light', else dark.
	 * @return bool Whether the footer is dark now. False too on a theme without these settings.
	 */
	private static function footer_colours( Context $ctx, string $tone ): bool {
		$theme = self::theme_family();
		$look  = \WbcomDemo\Core\Looks::all()[ (string) $ctx->state->get( 'style' ) ] ?? null;
		if ( ! $look || ! in_array( $theme, array( 'Reign', 'BuddyX', 'BuddyX Pro' ), true ) ) {
			return false;
		}
		$dark                                = 'light' !== $tone || array_sum( array_map( 'hexdec', str_split( str_pad( ltrim( $look[2], '#' ), 6, '0' ), 2 ) ) ) < 600; // Dark text needs a light page.
		list( $back, $title, $text, $hover ) = $dark ? array( self::shade( $look[1] ), '#ffffff', '#d9e0e8', '#ffffff' ) : array( self::mix( $look[1], $look[2], 0.07 ), '#0f172a', '#334155', '#0f172a' ); // The tint of the home page's bands.
		if ( 'Reign' === $theme ) {
			$pre = (string) get_theme_mod( 'reign_color_scheme', 'reign_clean' ) . '-reign_footer_';
			$set = array(
				$pre . 'widget_area_bg_color'       => $back,
				$pre . 'widget_title_color'         => $title,
				$pre . 'widget_text_color'          => $text,
				$pre . 'widget_link_color'          => $text,
				$pre . 'widget_link_hover_color'    => $hover,
				$pre . 'copyright_bg_color'         => $back,
				$pre . 'copyright_text_color'       => $text,
				$pre . 'copyright_link_color'       => $text,
				$pre . 'copyright_link_hover_color' => $hover,
			);
		} else {
			$set  = array(
				'site_footer_title_color'          => $title,
				'site_footer_content_color'        => $text,
				'site_footer_links_color'          => $text,
				'site_footer_links_hover_color'    => $hover,
				'site_copyright_background_color'  => $back,
				'site_copyright_content_color'     => $text,
				'site_copyright_links_color'       => $text,
				'site_copyright_links_hover_color' => $hover,
			);
			$set += 'BuddyX' === $theme ? array(
				'site_footer_bg'              => 'on',
				'background_setting'          => array( 'background-color' => $back ) + (array) get_theme_mod( 'background_setting', array() ),
				'site_copyright_border_color' => $back,
			) : array( 'site_footer_background_color' => $back );
		}
		foreach ( $set as $name => $value ) {
			Snapshot::write( 'theme_mod:' . $name, $value );
		}
		return $dark;
	}

	/**
	 * A colour taken down to a dark shade of itself: white reads on it at 7:1 or better, whatever the colour.
	 *
	 * @param string $hex Colour, #rrggbb.
	 */
	public static function shade( string $hex ): string {
		return self::mix( $hex, '#0b1220', 0.4 );
	}

	/**
	 * A share of one colour over another.
	 *
	 * @param string $over  Colour, #rrggbb.
	 * @param string $base  The colour under it.
	 * @param float  $share Share of the first, 0 to 1.
	 */
	private static function mix( string $over, string $base, float $share ): string {
		$rgb = static fn( string $hex ): array => array_map( 'hexdec', str_split( str_pad( ltrim( $hex, '#' ), 6, '0' ), 2 ) );
		$top = $rgb( $over );
		$out = '#';
		foreach ( $rgb( $base ) as $i => $under ) {
			$out .= sprintf( '%02x', (int) round( $share * $top[ $i ] + ( 1 - $share ) * $under ) );
		}
		return $out;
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
		$layout = (string) $ctx->state->get( 'layout' );
		return rtrim( implode( ',', $ids ) . '|' . $ctx->state->site() . ( '' !== $layout ? '|' . $layout : '' ), '|' ); // A page kept from another layout is not this one.
	}

	/**
	 * Providers this build includes that are available on the site.
	 *
	 * @param Context $ctx Build context.
	 * @return array<string,Provider>
	 */
	private function included( Context $ctx ): array {
		$all   = array_filter( Registry::all(), static fn( Provider $p ) => $ctx->includes( $p->id() ) && $p->available() );
		$asked = array_flip( (array) ( ( (array) $ctx->state->get( 'brief' ) )['parts'] ?? array() ) );
		uksort( $all, static fn( $a, $b ): int => ( $asked[ $a ] ?? 99 ) <=> ( $asked[ $b ] ?? 99 ) ); // What the owner asked for first, in their order.
		return $all;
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
