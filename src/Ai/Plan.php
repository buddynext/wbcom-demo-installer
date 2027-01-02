<?php
/**
 * The parts of an AI idea that set up the site beyond its text: look (colours and fonts), how much demo content of each kind,
 * and where to set each product up. The AI only picks from lists this class builds from the products and the theme
 * themselves; clean() checks every answer again, on the idea and again when the build starts.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

use WbcomDemo\Core\AbilityDemo;
use WbcomDemo\Core\Layouts;
use WbcomDemo\Core\Looks;
use WbcomDemo\Core\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Choices offered to the AI, and the check of what it chose.
 */
final class Plan {

	/**
	 * Setup tips per product.
	 */
	private const TIPS = 3;

	/**
	 * Products that build their own demo here, with the kinds and settings sections they describe.
	 *
	 * @return array<string,array{label:string,kinds:array<string,array{label:string,default:int,max:int}>,sections:array<string,string>}>
	 */
	public static function products(): array {
		$out = array();
		foreach ( Registry::all() as $id => $p ) {
			$ns = AbilityDemo::ns( $p );
			if ( '' !== $ns ) {
				$out[ $id ] = array(
					'label'    => $p->label(),
					'kinds'    => AbilityDemo::kinds( $ns ),
					'sections' => AbilityDemo::sections( $ns ),
				);
			}
		}
		return $out;
	}

	/**
	 * The choices, as text for the Ideas prompt.
	 */
	public static function prompt(): string {
		$lines = array();
		foreach ( Looks::all() as $id => $l ) {
			$lines[] = sprintf( '- style %s: %s, main colour %s on %s', $id, $l[0], $l[1], $l[2] );
		}
		foreach ( Layouts::all() as $id => $l ) {
			$lines[] = sprintf( '- layout %s: %s', $id, $l['for'] );
		}
		foreach ( self::products() as $id => $p ) {
			foreach ( $p['kinds'] as $kind => $k ) {
				$lines[] = sprintf( '- amount %s/%s: %s, %d to %d, usually %d', $id, $kind, $k['label'], 0, $k['max'], $k['default'] );
			}
			foreach ( $p['sections'] as $sec => $label ) {
				$lines[] = sprintf( '- setup %s/%s: the "%s" settings of %s', $id, $sec, $label, $p['label'] );
			}
		}
		return $lines
			? 'Set up choices (use only these; choose a style that suits the audience, amounts that suit the site, listing the kinds of one product in the order the owner named them, and for each chosen product up to '
				. self::TIPS . " setup tips naming the settings the owner should review for this kind of site):\n" . implode( "\n", $lines )
			: '';
	}

	/**
	 * Schema properties added to each idea.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		// Where the site is, so its events and dates fit the place (Eventonomy::ai_fit, Engine::start_build).
		$props           = array(
			'city'     => array(
				'type'        => 'string',
				'description' => 'The one town or city this site is for, as written in an address, e.g. "Leeds". Empty when it has no single one.',
			),
			'country'  => array(
				'type'        => 'string',
				'description' => 'Two-letter ISO 3166 code of the site\'s country, e.g. "GB". Empty when it has no single one.',
			),
			'timezone' => array(
				'type'        => 'string',
				'description' => 'IANA time zone of that place, e.g. "Europe/London". Empty when it has no single one.',
			),
			'lat'      => array(
				'type'        => 'number',
				'description' => 'Latitude of the centre of that place, e.g. 53.8008. 0 when it has no single one.',
			),
			'lng'      => array(
				'type'        => 'number',
				'description' => 'Longitude of the centre of that place, e.g. -1.5491. 0 when it has no single one.',
			),
		);
		$props['layout'] = array(
			'type' => 'string',
			'enum' => array_keys( Layouts::all() ),
		);
		$styles          = array_keys( Looks::all() );
		if ( $styles ) {
			$props['style'] = array(
				'type' => 'string',
				'enum' => $styles,
			);
		}
		if ( self::products() ) {
			$props['amounts'] = array(
				'type'        => 'array',
				'description' => 'Amounts, written "product/kind" as listed.',
				'items'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'kind', 'count' ),
					'properties'           => array(
						'kind'  => array( 'type' => 'string' ),
						'count' => array( 'type' => 'integer' ),
					),
				),
			);
			$props['setup']   = array(
				'type'        => 'array',
				'description' => 'Setup tips, written "product/section" as listed, with one sentence each.',
				'items'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'section', 'tip' ),
					'properties'           => array(
						'section' => array( 'type' => 'string' ),
						'tip'     => array(
							'type'        => 'string',
							'description' => 'At most 160 characters.',
						),
					),
				),
			);
		}
		return $props;
	}

	/**
	 * Keep only what exists, within each product's limits. Used on the AI answer and on what the wizard sends back.
	 *
	 * @param array<string,mixed> $raw Idea or brief: style, amounts, setup (list form from the AI, keyed form from the wizard).
	 * @return array{style:string,layout:string,city:string,country:string,timezone:string,lat:float,lng:float,amounts:array<string,array<string,int>>,setup:array<string,array<int,array{section:string,label:string,tip:string}>>}
	 */
	public static function clean( array $raw ): array {
		$products = self::products();
		$text     = static fn( string $key ): string => trim( sanitize_text_field( is_scalar( $raw[ $key ] ?? '' ) ? (string) ( $raw[ $key ] ?? '' ) : '' ) );
		$style    = $text( 'style' );
		$lat      = (float) $text( 'lat' );
		$lng      = (float) $text( 'lng' );
		$on_map   = ( $lat || $lng ) && abs( $lat ) <= 90 && abs( $lng ) <= 180;
		$out      = array(
			'style'    => isset( Looks::all()[ $style ] ) ? $style : '',
			'layout'   => isset( Layouts::all()[ $text( 'layout' ) ] ) ? $text( 'layout' ) : '',
			'city'     => mb_substr( $text( 'city' ), 0, 60 ),
			'country'  => preg_match( '/^[A-Z]{2}$/', strtoupper( $text( 'country' ) ) ) ? strtoupper( $text( 'country' ) ) : '',
			'timezone' => in_array( $text( 'timezone' ), timezone_identifiers_list(), true ) ? $text( 'timezone' ) : '',
			'lat'      => $on_map ? $lat : 0.0,
			'lng'      => $on_map ? $lng : 0.0,
			'amounts'  => array(),
			'setup'    => array(),
		);
		foreach ( self::pairs( $raw['amounts'] ?? array(), 'kind', 'count' ) as list( $id, $kind, $count ) ) {
			$k = $products[ $id ]['kinds'][ $kind ] ?? null;
			if ( $k ) {
				$out['amounts'][ $id ][ $kind ] = max( 0, min( $k['max'], (int) $count ) );
			}
		}
		foreach ( self::pairs( $raw['setup'] ?? array(), 'section', 'tip' ) as list( $id, $sec, $tip ) ) {
			$label = $products[ $id ]['sections'][ $sec ] ?? null;
			$tip   = mb_substr( trim( sanitize_text_field( is_scalar( $tip ) ? (string) $tip : '' ) ), 0, 160 );
			if ( null !== $label && '' !== $tip && count( $out['setup'][ $id ] ?? array() ) < self::TIPS ) {
				$out['setup'][ $id ][] = array(
					'section' => $sec,
					'label'   => $label,
					'tip'     => $tip,
				);
			}
		}
		return $out;
	}

	/**
	 * What the owner named first is never outnumbered by another kind: a guide to forts and cafes is not a list of 20 restaurants.
	 *
	 * @param array<string,int> $kinds Amount by kind, in the owner's order.
	 * @return array<string,int>
	 */
	public static function first_leads( array $kinds ): array {
		$kinds = array_filter( $kinds );
		$first = (int) reset( $kinds );
		return array_map( static fn( int $n ): int => min( $n, $first ), $kinds );
	}

	/**
	 * Read [product, key, value] rows from the AI's list ("product/key" + value) or the wizard's keyed form.
	 *
	 * @param mixed  $rows_in Rows.
	 * @param string $key   Name of the "product/key" field.
	 * @param string $value Name of the value field.
	 * @return array<int,array{0:string,1:string,2:mixed}>
	 */
	private static function pairs( $rows_in, string $key, string $value ): array {
		$rows = array();
		foreach ( is_array( $rows_in ) ? $rows_in : array() as $pid => $row ) {
			if ( is_array( $row ) && isset( $row[ $key ] ) ) {
				// AI form: { kind: "learnomy/courses", count: 4 }.
				$parts = explode( '/', (string) $row[ $key ], 2 );
				if ( 2 === count( $parts ) ) {
					$rows[] = array( sanitize_key( $parts[0] ), sanitize_key( $parts[1] ), $row[ $value ] ?? null );
				}
				continue;
			}
			// Wizard form: amounts { learnomy: { courses: 4 } } or setup { learnomy: [ { section, tip } ] }.
			foreach ( is_array( $row ) ? $row : array() as $k => $v ) {
				if ( is_array( $v ) && isset( $v[ $key ] ) ) {
					$rows[] = array( sanitize_key( (string) $pid ), sanitize_key( (string) $v[ $key ] ), $v[ $value ] ?? null );
				} elseif ( is_scalar( $v ) ) {
					$rows[] = array( sanitize_key( (string) $pid ), sanitize_key( (string) $k ), $v );
				}
			}
		}
		return $rows;
	}
}
