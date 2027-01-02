<?php
/**
 * Core block markup the demo writes into pages (Wbcom Essential pages, the designed home page). Each method
 * returns markup as the block editor itself saves it, so the owner can open and edit the page without
 * "This block contains unexpected content".
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Block markup helpers.
 */
final class Blocks {

	/** Class of a page section this plugin made: Start my real site looks for sections that lost their content. */
	public const SECTION = 'wdi-section';

	/** Size of a page's title: 32px on a phone, 44px on a desktop. */
	private const TITLE = 'clamp(32px, 3.2vw, 44px)';

	/**
	 * Class of a group that belongs to one person, followed by the user id.
	 */
	public const PERSON = 'wbcom-demo-person-';

	/**
	 * Escaped text that can never run as a shortcode: names and descriptions can come from members (a group's
	 * description), and the page content is rendered through do_shortcode().
	 *
	 * @param string $text Text.
	 */
	public static function text( string $text ): string {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $text ) );
	}

	/**
	 * Core heading block.
	 *
	 * @param string $text  Text.
	 * @param int    $level Level.
	 * @param bool   $white White text (over a photo: themes that colour headings would otherwise win). An inline
	 *                      colour, not the palette's "white": BuddyX defines that slug as #ecf0f1, and a plugin that
	 *                      drops the core palette (WPMediaVerse) would leave the heading uncoloured.
	 * @param bool   $flush No top margin: the first line of a card, where themes' heading margins would pad the top.
	 */
	public static function heading( string $text, int $level = 2, bool $white = false, bool $flush = false ): string {
		$style = array_filter(
			array(
				'color'      => $white ? array( 'text' => '#ffffff' ) : null,
				// A sub-heading inside a section opens a new group: room above it, like the gap between sections.
				'spacing'    => $flush ? array( 'margin' => array( 'top' => '0' ) ) : ( 3 === $level ? array( 'margin' => array( 'top' => '3rem' ) ) : null ),
				// The page's own title stands well above its section headings on every theme.
				'typography' => 1 === $level ? array(
					'fontSize'   => self::TITLE,
					'fontWeight' => '700',
					'lineHeight' => '1.15',
				) : array( 'fontWeight' => '600' ), // BuddyX Pro's own headings are thin beside a bold title.
			)
		);
		$json = array_filter(
			array(
				'level' => 2 === $level ? null : $level,
				'style' => $style,
			)
		);
		$css  = trim( ( $white ? 'color:#ffffff;' : '' ) . ( $flush ? 'margin-top:0;' : ( 3 === $level ? 'margin-top:3rem;' : '' ) ) . ( 1 === $level ? 'font-size:' . self::TITLE . ';font-weight:700;line-height:1.15' : 'font-weight:600' ), ';' );
		return sprintf(
			'<!-- wp:heading%1$s --><h%2$d class="wp-block-heading%3$s"%4$s>%5$s</h%2$d><!-- /wp:heading -->',
			' ' . wp_json_encode( $json ),
			$level,
			$white ? ' has-text-color' : '',
			'' !== $css ? ' style="' . $css . '"' : '',
			self::text( $text )
		);
	}

	/**
	 * Core paragraph block.
	 *
	 * @param string $text Text.
	 * @param string $css  Extra class name, '' for none.
	 */
	public static function paragraph( string $text, string $css = '' ): string {
		if ( '' === $css ) {
			return '<!-- wp:paragraph --><p>' . self::text( $text ) . '</p><!-- /wp:paragraph -->';
		}
		return '<!-- wp:paragraph ' . wp_json_encode( array( 'className' => $css ) ) . ' --><p class="' . esc_attr( $css ) . '">' . self::text( $text ) . '</p><!-- /wp:paragraph -->';
	}

	/**
	 * Core image block, by default a wide (21:9) banner crop.
	 *
	 * @param int    $id    Attachment id.
	 * @param string $ratio Crop.
	 */
	public static function image( int $id, string $ratio = '21/9' ): string {
		$banner = '21/9' === $ratio; // Any other crop sits beside words, with the corners of the cards around it.
		return sprintf(
			// A wide crop (21:9) keeps the page photo a banner, not a screenful, on any theme width.
			'<!-- wp:image {"id":%1$d,"aspectRatio":"%4$s","scale":"cover","sizeSlug":"full","linkDestination":"none"%5$s} --><figure class="wp-block-image size-full%6$s"><img src="%2$s" alt="%3$s" class="wp-image-%1$d" style="%7$saspect-ratio:%4$s;object-fit:cover"/></figure><!-- /wp:image -->',
			$id,
			esc_url( (string) wp_get_attachment_image_url( $id, 'full' ) ),
			esc_attr( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
			$ratio,
			$banner ? '' : ',"style":{"border":{"radius":"12px"}}',
			$banner ? '' : ' has-custom-border',
			$banner ? '' : 'border-radius:12px;'
		);
	}

	/**
	 * Core columns block, one column per inner markup.
	 *
	 * @param string[] $inner Inner blocks per column.
	 * @param bool     $stack Stack the columns on phones (false keeps them side by side, for small items).
	 */
	public static function columns( array $inner, bool $stack = true ): string {
		$cols = array_map( static fn( string $c ): string => '<!-- wp:column --><div class="wp-block-column">' . $c . '</div><!-- /wp:column -->', $inner );
		return ( $stack ? '<!-- wp:columns --><div class="wp-block-columns">' : '<!-- wp:columns {"isStackedOnMobile":false} --><div class="wp-block-columns is-not-stacked-on-mobile">' ) . implode( '', $cols ) . '</div><!-- /wp:columns -->';
	}

	/**
	 * Core group block drawn as a card: a thin border and rounded corners, no fill, so it reads on the theme's light
	 * and dark backgrounds alike (a grey at 24% opacity works on both).
	 *
	 * @param string $inner  Inner blocks.
	 * @param string $layout 'constrained', or 'default' for content as wide as the card.
	 */
	public static function card( string $inner, string $layout = 'constrained' ): string {
		return '<!-- wp:group {"style":{"border":{"radius":"12px","width":"1px","color":"#8080803d"},"spacing":{"padding":{"top":"24px","bottom":"24px","left":"24px","right":"24px"}}},"layout":{"type":"' . $layout . '"}} --><div class="wp-block-group has-border-color" style="border-color:#8080803d;border-width:1px;border-radius:12px;padding-top:24px;padding-right:24px;padding-bottom:24px;padding-left:24px">' . $inner . '</div><!-- /wp:group -->';
	}

	/**
	 * What a member said, in the same card as everything else: themes draw core's quote block each in their own way,
	 * most with a stripe down the side.
	 *
	 * @param string $text Quote.
	 * @param string $who  Who said it.
	 * @param string $face Link of their photo, '' for none.
	 */
	public static function quote( string $text, string $who, string $face = '' ): string {
		$photo = '' === $face ? '' : '<!-- wp:image {"width":"56px","height":"56px","scale":"cover","className":"is-style-rounded"} --><figure class="wp-block-image is-resized is-style-rounded"><img src="' . esc_url( $face ) . '" alt="' . esc_attr( $who ) . '" style="object-fit:cover;width:56px;height:56px"/></figure><!-- /wp:image -->';
		return '<!-- wp:group {"style":{"spacing":{"margin":{"top":"32px"}}},"layout":{"type":"default"}} --><div class="wp-block-group" style="margin-top:32px">'
			. self::card(
				$photo . '<!-- wp:paragraph {"style":{"typography":{"fontSize":"20px"},"spacing":{"margin":{"bottom":"8px"}}}} --><p style="margin-bottom:8px;font-size:20px">' . self::text( $text ) . '</p><!-- /wp:paragraph -->'
				. ( '' !== $who ? '<!-- wp:paragraph {"style":{"typography":{"fontWeight":"600"},"spacing":{"margin":{"bottom":"0"}}}} --><p style="margin-bottom:0;font-weight:600">' . self::text( $who ) . '</p><!-- /wp:paragraph -->' : '' ),
				'default'
			) . '</div><!-- /wp:group -->';
	}

	/**
	 * Core details block (question and answer).
	 *
	 * @param string $q Question.
	 * @param string $a Answer.
	 */
	public static function details( string $q, string $a ): string {
		return '<!-- wp:details --><details class="wp-block-details"><summary>' . self::text( $q ) . '</summary>' . self::paragraph( $a ) . '</details><!-- /wp:details -->';
	}

	/**
	 * Core buttons block with one button.
	 *
	 * @param string $text Label.
	 * @param string $url  Link.
	 */
	public static function button( string $text, string $url ): string {
		return self::buttons( array( array( $text, $url ) ) );
	}

	/**
	 * Core buttons block: the first button filled, the others outlined.
	 *
	 * @param array<int,array{0:string,1:string}> $links Label and link per button.
	 * @param int                                 $above Space above in pixels; 0 for the theme's own.
	 */
	public static function buttons( array $links, int $above = 0 ): string {
		$out = '';
		foreach ( array_values( $links ) as $i => $link ) {
			$outline = $i > 0;
			$out    .= ( $outline ? '<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline">' : '<!-- wp:button --><div class="wp-block-button">' )
				. '<a class="wp-block-button__link wp-element-button" href="' . esc_url( $link[1] ) . '">' . self::text( $link[0] ) . '</a></div><!-- /wp:button -->';
		}
		$open = $above ? sprintf( '<!-- wp:buttons {"style":{"spacing":{"margin":{"top":"%1$dpx"}}}} --><div class="wp-block-buttons" style="margin-top:%1$dpx">', $above ) : '<!-- wp:buttons --><div class="wp-block-buttons">';
		return $open . $out . '</div><!-- /wp:buttons -->';
	}

	/**
	 * Core list block of links.
	 *
	 * @param array<int,array{0:string,1:string,2?:string}> $links Label, URL and a class for the item.
	 */
	public static function links( array $links ): string {
		$items = '';
		foreach ( $links as $l ) {
			$css    = (string) ( $l[2] ?? '' );
			$items .= ( $css ? '<!-- wp:list-item {"className":"' . $css . '"} --><li class="' . $css . '">' : '<!-- wp:list-item --><li>' ) . '<a href="' . esc_url( $l[1] ) . '">' . self::text( $l[0] ) . '</a></li><!-- /wp:list-item -->';
		}
		return '<!-- wp:list --><ul class="wp-block-list">' . $items . '</ul><!-- /wp:list -->';
	}

	/**
	 * Core shortcode block, for a product's own server-rendered output (search, listings, map).
	 *
	 * @param string $code Shortcode with its brackets.
	 */
	public static function shortcode( string $code ): string {
		return '<!-- wp:shortcode -->' . $code . '<!-- /wp:shortcode -->';
	}

	/**
	 * A server-rendered block (a product's own, or Wbcom Essential's): only its name and settings are saved, so it is
	 * valid in the editor whatever the block's code does later.
	 *
	 * @param string              $name  Block name.
	 * @param array<string,mixed> $attrs Settings.
	 */
	public static function dynamic( string $name, array $attrs = array() ): string {
		return '<!-- wp:' . $name . ( $attrs ? ' ' . wp_json_encode( $attrs ) : '' ) . ' /-->';
	}

	/**
	 * Core Query Loop of the newest posts of one type, in a grid: live, so it shows what the site has now (not the
	 * build's copy), and the owner changes count, order and look in the editor.
	 *
	 * @param string $type    Post type.
	 * @param int    $count   How many.
	 * @param bool   $image   Show the featured image.
	 * @param int    $columns Columns.
	 * @param bool   $logo    The image is a logo: small, whole and in a card with its text.
	 */
	public static function query( string $type, int $count, bool $image = true, int $columns = 3, bool $logo = false ): string {
		$picture = $logo ? '{"width":"56px","height":"56px","scale":"contain"}' : '{"isLink":true,"aspectRatio":"4/3"}';
		$item    = ( $image ? '<!-- wp:post-featured-image ' . $picture . ' /-->' : '' )
			. '<!-- wp:post-title {"level":3,"isLink":true} /--><!-- wp:post-excerpt {"excerptLength":18} /-->';
		$query   = array(
			'queryId' => 0,
			'query'   => array(
				'perPage'  => $count,
				'pages'    => 0,
				'offset'   => 0,
				'postType' => $type,
				'order'    => 'desc',
				'orderBy'  => 'date',
				'author'   => '',
				'search'   => '',
				'exclude'  => array(),
				'sticky'   => '',
				'inherit'  => false,
			),
		);
		return '<!-- wp:query ' . wp_json_encode( $query ) . ' --><div class="wp-block-query">'
			. '<!-- wp:post-template {"layout":{"type":"grid","columnCount":' . $columns . '}} -->'
			. ( $logo ? self::card( $item, 'default' ) : $item )
			. '<!-- /wp:post-template --></div><!-- /wp:query -->';
	}

	/**
	 * Whether a block is registered on this site (a Wbcom Essential block when that plugin is active).
	 *
	 * @param string $name Block name.
	 */
	public static function has( string $name ): bool {
		return \WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}

	/**
	 * Core group block holding one page section, the full width of the page with its content as wide as the theme's header. Its own padding
	 * is the only space between sections (no margin), so banded sections touch.
	 *
	 * @param string $inner Inner blocks.
	 * @param bool   $band  Draw it as a band: see tint().
	 */
	public static function section( string $inner, bool $band = false ): string {
		$pad = 'clamp(40px, 4.5vw, 64px)';
		$css = array(
			'spacing' => array(
				'padding' => array(
					'top'    => $pad,
					'right'  => '15px',
					'bottom' => $pad,
					'left'   => '15px',
				),
				'margin'  => array(
					'top'    => '0',
					'bottom' => '0',
				),
			),
		);
		if ( $band ) {
			$css['color'] = array( 'background' => self::tint() );
		}
		return '<!-- wp:group ' . wp_json_encode(
			array(
				'align'     => 'full',
				'className' => self::SECTION,
				'style'     => $css,
				'layout'    => array(
					'type'        => 'constrained',
					'contentSize' => \WbcomDemo\Providers\Theme::section_width() . 'px',
				),
			)
		) . ' --><div class="wp-block-group alignfull ' . self::SECTION . ( $band ? ' has-background' : '' ) . '" style="' . ( $band ? 'background-color:' . self::tint() . ';' : '' )
			. 'margin-top:0;margin-bottom:0;padding-top:' . $pad . ';padding-right:15px;padding-bottom:' . $pad . ';padding-left:15px">' . $inner . '</div><!-- /wp:group -->';
	}

	/**
	 * A band's background: the look's main colour at 7%, grey without a look. See-through, so text reads on it in light and dark alike.
	 */
	private static function tint(): string {
		$main = (string) ( Looks::all()[ (string) ( new State() )->get( 'style' ) ][1] ?? '' );
		return preg_match( '/^#[0-9a-f]{6}$/i', $main ) ? $main . '12' : '#8080800f';
	}

	/**
	 * The top of a section: its heading and one sentence, with the section's one link at the end of the row. On a phone
	 * the link goes under the sentence.
	 *
	 * @param string $title Heading.
	 * @param string $text  One sentence.
	 * @param string $label Link label, '' for none (a product block that prints its own link needs no second one).
	 * @param string $url   Link.
	 */
	public static function head( string $title, string $text, string $label = '', string $url = '' ): string {
		// No margin under the words: BuddyX gives a group 24px, and the link, level with the group's end, dropped below them.
		$words = '<!-- wp:group {"style":{"spacing":{"blockGap":"8px","margin":{"bottom":"0"}}},"layout":{"type":"constrained","contentSize":"800px","justifyContent":"' . self::start() . '"}} --><div class="wp-block-group" style="margin-bottom:0">'
			. self::heading( $title, 2, false, true )
			. '<!-- wp:paragraph {"style":{"spacing":{"margin":{"top":"8px","bottom":"0"}}}} --><p style="margin-top:8px;margin-bottom:0">' . self::text( $text ) . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$link  = '' === $label || '' === $url ? '' : '<!-- wp:paragraph {"style":{"typography":{"fontWeight":"600"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} --><p style="margin-top:0;margin-bottom:0;font-weight:600"><a href="' . esc_url( $url ) . '">' . self::text( $label ) . '</a></p><!-- /wp:paragraph -->';
		return '<!-- wp:group {"style":{"spacing":{"margin":{"bottom":"24px"},"blockGap":"12px"}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"bottom"}} --><div class="wp-block-group" style="margin-bottom:24px">' . $words . $link . '</div><!-- /wp:group -->';
	}

	/**
	 * The words that open a page: its title and one line under it, with room before the block that follows.
	 *
	 * @param string $title Title.
	 * @param string $text  Line under it.
	 */
	public static function intro( string $title, string $text ): string {
		return self::heading( $title, 1, false, true )
			. '<!-- wp:paragraph {"style":{"spacing":{"margin":{"bottom":"24px"}}}} --><p style="margin-bottom:24px">' . self::text( $text ) . '</p><!-- /wp:paragraph -->';
	}

	/**
	 * Keeps a block that centres itself (a search bar) in line with the words above it.
	 *
	 * @param string $inner Inner blocks.
	 */
	public static function narrow( string $inner ): string {
		return '<!-- wp:group {"layout":{"type":"constrained","contentSize":"800px","justifyContent":"' . self::start() . '"}} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
	}

	/**
	 * Core group holding what belongs to one sample person (a seller's store): it leaves the home page with them
	 * (Theme::drop_home_numbers()).
	 *
	 * @param int    $user  User id.
	 * @param string $inner Inner blocks.
	 */
	public static function of_person( int $user, string $inner ): string {
		$class = self::PERSON . $user;
		return '<!-- wp:group {"className":"' . $class . '","layout":{"type":"default"}} --><div class="wp-block-group ' . $class . '">' . $inner . '</div><!-- /wp:group -->';
	}

	/**
	 * The site's numbers in one card: four across, two by two on phones.
	 *
	 * @param array<int,array{0:int,1:string}> $stats Number and label.
	 */
	public static function numbers( array $stats ): string {
		$out = '';
		foreach ( $stats as $s ) {
			$out .= '<!-- wp:group {"style":{"spacing":{"margin":{"bottom":"0"}}},"layout":{"type":"default"}} --><div class="wp-block-group" style="margin-bottom:0">'
				. '<!-- wp:paragraph {"align":"center","style":{"typography":{"fontSize":"2.25rem","fontWeight":"700","lineHeight":"1.1"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} --><p class="has-text-align-center" style="margin-top:0;margin-bottom:0;font-size:2.25rem;font-weight:700;line-height:1.1">' . self::text( number_format_i18n( (int) $s[0] ) ) . '</p><!-- /wp:paragraph -->'
				. '<!-- wp:paragraph {"align":"center","style":{"spacing":{"margin":{"top":"4px","bottom":"0"}}}} --><p class="has-text-align-center" style="margin-top:4px;margin-bottom:0">' . self::text( (string) $s[1] ) . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		}
		return self::card( '<!-- wp:group {"style":{"spacing":{"blockGap":"24px"}},"layout":{"type":"grid","minimumColumnWidth":"' . ( count( $stats ) > 2 ? '7.5rem' : '9rem' ) . '","columnCount":' . count( $stats ) . '}} --><div class="wp-block-group">' . $out . '</div><!-- /wp:group -->', 'default' );
	}

	/**
	 * A row of cards of one height: each column is its card.
	 *
	 * @param string[] $inner Inner blocks per card.
	 */
	public static function cards( array $inner ): string {
		$card = '<!-- wp:column {"style":{"border":{"radius":"12px","width":"1px","color":"#8080803d"},"spacing":{"padding":{"top":"24px","right":"24px","bottom":"24px","left":"24px"}}}} --><div class="wp-block-column has-border-color" style="border-color:#8080803d;border-width:1px;border-radius:12px;padding-top:24px;padding-right:24px;padding-bottom:24px;padding-left:24px">';
		return '<!-- wp:columns --><div class="wp-block-columns">' . implode( '', array_map( static fn( string $c ): string => $card . $c . '</div><!-- /wp:column -->', $inner ) ) . '</div><!-- /wp:columns -->';
	}

	/**
	 * Steps as cards.
	 *
	 * @param array<int,array{0:string,1:string}> $steps Title and one line each.
	 */
	public static function steps( array $steps ): string {
		return self::cards( array_map( static fn( array $step ): string => self::heading( $step[0], 3, false, true ) . self::paragraph( $step[1] ), $steps ) );
	}

	/**
	 * Two blocks side by side, stacked on phones.
	 *
	 * @param string $start Inner blocks of the first column.
	 * @param string $end   Inner blocks of the second column.
	 * @param int    $share The first column's width in percent.
	 * @param bool   $middle Whether the shorter one sits at the middle of the other.
	 */
	public static function split( string $start, string $end, int $share = 50, bool $middle = false ): string {
		$at  = $middle ? '"verticalAlignment":"center",' : '';
		$col = static fn( string $c, int $w ): string => '<!-- wp:column {' . $at . '"width":"' . $w . '%"} --><div class="wp-block-column' . ( $middle ? ' is-vertically-aligned-center' : '' ) . '" style="flex-basis:' . $w . '%">' . $c . '</div><!-- /wp:column -->';
		return ( $middle ? '<!-- wp:columns {"verticalAlignment":"center"} --><div class="wp-block-columns are-vertically-aligned-center">' : '<!-- wp:columns --><div class="wp-block-columns">' ) . $col( $start, $share ) . $col( $end, 100 - $share ) . '</div><!-- /wp:columns -->';
	}

	/**
	 * The side a line starts on, for a block's layout: WordPress takes left and right as they are, in every language.
	 */
	private static function start(): string {
		return is_rtl() ? 'right' : 'left';
	}

	/**
	 * Core cover block: a photo with a dark overlay and the hero text over it, the full width of the page
	 * (BuddyX, BuddyX Pro and Reign support wide alignments; other themes keep it in their content column). The text
	 * starts where the header does. Wide and low, it shows the upper part of the photo, where faces are. No margin: the section after it brings its own space.
	 *
	 * @param int    $id    Attachment id.
	 * @param string $inner Inner blocks.
	 * @param int    $height Least height in pixels.
	 */
	public static function cover( int $id, string $inner, int $height = 420 ): string {
		$url = (string) wp_get_attachment_image_url( $id, 'full' );
		if ( Looks::lost_on_photo() ) { // A black or navy main button: white here, with dark words.
			$inner = str_replace(
				'<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"',
				'<!-- wp:button {"style":{"color":{"background":"#ffffff","text":"#18181b"}}} --><div class="wp-block-button"><a style="color:#18181b;background-color:#ffffff" class="wp-block-button__link has-text-color has-background wp-element-button"',
				$inner
			);
		}
		return sprintf(
			'<!-- wp:cover {"url":"%1$s","id":%2$d,"dimRatio":60,"focalPoint":{"x":0.5,"y":0.25},"minHeight":%4$d,"isDark":true,"align":"full","style":{"color":{"text":"#ffffff"},"spacing":{"margin":{"top":"0","bottom":"0"},"padding":{"right":"15px","left":"15px"}}},"layout":{"type":"constrained","contentSize":"%5$dpx"}} --><div class="wp-block-cover alignfull is-dark has-text-color" style="color:#ffffff;margin-top:0;margin-bottom:0;padding-right:15px;padding-left:15px;min-height:%4$dpx"><img class="wp-block-cover__image-background wp-image-%2$d" alt="" src="%1$s" style="object-position:50%% 25%%" data-object-fit="cover" data-object-position="50%% 25%%"/><span aria-hidden="true" class="wp-block-cover__background has-background-dim-60 has-background-dim"></span><div class="wp-block-cover__inner-container">%3$s</div></div><!-- /wp:cover -->',
			esc_url( $url ),
			$id,
			// In a group of its own: BuddyX caps a cover's direct children at its own --content-width, which overrides
			// the cover's layout; the group's children keep their own width on every theme. The cover's own layout is as
			// wide as the page, or Reign caps the group at its narrower content width and the text sits indented from the page.
			// The words themselves stop at 800px, a comfortable line to read.
			'<!-- wp:group {"layout":{"type":"constrained","contentSize":"800px","justifyContent":"' . self::start() . '"}} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->',
			$height,
			\WbcomDemo\Providers\Theme::section_width()
		);
	}

	/**
	 * Core heading block whose text links somewhere.
	 *
	 * @param string $text  Text.
	 * @param string $url   Link.
	 * @param int    $level Level.
	 */
	public static function link_heading( string $text, string $url, int $level = 3 ): string {
		$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
		return sprintf( '<!-- wp:heading%1$s --><h%2$d class="wp-block-heading"><a href="%3$s">%4$s</a></h%2$d><!-- /wp:heading -->', $attrs, $level, esc_url( $url ), self::text( $text ) );
	}

	/**
	 * Rows of four people: a round photo and the name, both linking to the profile.
	 *
	 * @param array<int,array{0:string,1:string,2:string}> $people Name, profile link and photo link per person.
	 */
	public static function people( array $people ): string {
		$out = '';
		foreach ( array_chunk( $people, 4 ) as $row ) {
			$cols = array();
			foreach ( $row as $p ) {
				$cols[] = '<!-- wp:image {"width":"96px","height":"96px","scale":"cover","sizeSlug":"thumbnail","linkDestination":"custom","align":"center","className":"is-style-rounded"} --><figure class="wp-block-image aligncenter size-thumbnail is-resized is-style-rounded"><a href="' . esc_url( $p[1] ) . '"><img src="' . esc_url( $p[2] ) . '" alt="' . esc_attr( $p[0] ) . '" style="object-fit:cover;width:96px;height:96px"/></a></figure><!-- /wp:image -->'
					. '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center"><a href="' . esc_url( $p[1] ) . '">' . self::text( $p[0] ) . '</a></p><!-- /wp:paragraph -->';
			}
			$out .= self::columns( $cols, false ); // Four small faces fit a phone's width.
		}
		return $out;
	}
}
