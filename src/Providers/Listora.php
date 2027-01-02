<?php
/**
 * WB Listora: places run by the sample people, with hours, locations, photos and reviews.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;
use WbcomDemo\Core\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Listora provider. Listings are a post type; meta and locations go through Listora's helpers,
 * reviews through its REST route.
 */
final class Listora extends Provider {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'listora';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ability_ns(): string {
		return 'listora';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WB Listora';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'WB_LISTORA_VERSION' ) && post_type_exists( 'listora_listing' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'WB_LISTORA_VERSION' ) ? (string) WB_LISTORA_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '2.1.1'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'map';
	}

	/**
	 * {@inheritDoc}
	 *
	 * Listora reports its listings by listing type (general, restaurant...): all are listings here.
	 */
	public function ability_types(): array {
		return array( '*' => 'listing' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function share_type(): string {
		return 'listing';
	}

	/**
	 * {@inheritDoc}
	 */
	public function share_post_type(): string {
		return 'listora_listing';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 55;
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_keep(): array {
		// Street, city and country match the fixed map coordinates.
		$rows = (array) ( $this->content()['listings'] ?? array() );
		return array_values( array_unique( array_merge( array_column( $rows, 3 ), array_column( $rows, 4 ), array_column( $rows, 5 ) ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function keeps_logs(): string {
		return defined( 'WB_LISTORA_PRO_VERSION' ) ? __( 'Listora Pro keeps its Audit Log, which still names the sample listings.', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_names(): array {
		return array( 'listings', 'title', 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_skip_keys(): array {
		return array( 'services', 'tags' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_pictures(): array {
		return (array) glob( WP_PLUGIN_DIR . '/wb-listora/demo/images/*.webp' );
	}

	/**
	 * An AI site's maps open on its own town, or on the world when it names none, and its money is its country's: only
	 * what the owner left at Listora's own New York and dollars.
	 *
	 * @param Context $ctx Context.
	 */
	public function seeding( Context $ctx ): void {
		$brief = (array) $ctx->state->get( 'brief' );
		if ( ! isset( $brief['lat'] ) || ! function_exists( 'wb_listora_get_setting' ) ) {
			return;
		}
		$code = self::ai_currency( $ctx );
		$new  = '' !== $code && 'USD' === wb_listora_get_setting( 'currency', 'USD' ) ? array( 'currency' => $code ) : array();
		if ( 40.7128 === (float) wb_listora_get_setting( 'map_default_lat', 40.7128 ) && -74.006 === (float) wb_listora_get_setting( 'map_default_lng', -74.006 ) ) {
			$here = $brief['lat'] || $brief['lng'];
			$new += array(
				'map_default_lat'  => $here ? (float) $brief['lat'] : 20.0,
				'map_default_lng'  => $here ? (float) $brief['lng'] : 0.0,
				'map_default_zoom' => $here ? 12 : 2,
			);
		}
		if ( $new ) {
			Snapshot::write( 'wb_listora_settings', $new + (array) get_option( 'wb_listora_settings', array() ), true );
		}
	}

	/**
	 * Say which places the idea named wait for their facts, and which are missing because no listing is of their kind.
	 *
	 * @param Context $ctx Context.
	 */
	public function seeded( Context $ctx ): void {
		$map  = (array) ( ( (array) $ctx->state->get( 'ai_maps' ) )[ $this->id() ] ?? array() );
		$name = (array) ( ( (array) $ctx->state->get( 'brief' ) )['named'][ $this->id() ] ?? array() );
		$left = array_diff( $name, $map );
		$here = array_intersect( $name, $map );
		$say  = array();
		if ( $here ) {
			foreach ( Ledger::ids( $this->id(), 'listing' ) as $id ) {
				if ( in_array( html_entity_decode( get_the_title( (int) $id ), ENT_QUOTES ), $here, true ) ) {
					delete_post_meta( (int) $id, '_listora_is_claimed' ); // Nobody from the real place is here: no "Claimed & Verified Business".
				}
			}
			/* translators: %s: names of places, comma-separated. */
			$say[] = sprintf( __( 'Please add the address, opening hours and features of: %s.', 'wbcom-demo-installer' ), implode( ', ', $here ) );
		}
		if ( $map && $left ) {
			/* translators: %s: names of places, comma-separated. */
			$say[] = sprintf( __( 'Not in the directory yet, please add: %s.', 'wbcom-demo-installer' ), implode( ', ', $left ) );
		}
		if ( $say ) {
			$ctx->state->set( 'notes', array_merge( (array) $ctx->state->get( 'notes' ), $say ) );
		}
	}

	/** What only holds for the sample business: how to reach it, what it cooks and what it charges. An empty field shows nothing. */
	private const SAMPLE_FACTS = '/^(address|phone|website|email|cuisine|.*price.*|salary_.*|rent_period|.*_fee|.*_url)$/';

	/**
	 * {@inheritDoc}
	 *
	 * Listora's sample listings are in New York. The owner's site has its own place, or none. An invented listing gets a point
	 * in that town; a place promised by name gets none, and no hours or features, because it may be real and ours would be wrong.
	 *
	 * @param array<int|string,mixed> $content Content, in the product's own shape.
	 * @param array<string,mixed>     $brief   The idea the owner picked.
	 * @return array<int|string,mixed>
	 */
	public function ai_fit( array $content, array $brief ): array {
		$city    = (string) ( $brief['city'] ?? '' );
		$country = (string) ( $brief['country'] ?? '' );
		$zone    = (string) ( $brief['timezone'] ?? '' );
		$lat     = (float) ( $brief['lat'] ?? 0 );
		$lng     = (float) ( $brief['lng'] ?? 0 );
		$named   = (array) ( $brief['named'][ $this->id() ] ?? array() );
		foreach ( (array) ( $content['listings'] ?? array() ) as $n => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['title'], $row['type'] ) ) {
				continue;
			}
			if ( isset( $brief['renamed'] ) ) {
				// A listing the AI did not finish would be one of New York among the owner's own: fewer listings are better.
				if ( array_diff( array( $row['title'], (string) ( $row['content'] ?? '' ) ), $brief['renamed'] ) ) {
					unset( $content['listings'][ $n ] );
					continue;
				}
				$row['reviews'] = array_values( array_filter( (array) ( $row['reviews'] ?? array() ), static fn( $r ): bool => is_array( $r ) && ! array_diff( array_slice( $r, 1, 2 ), $brief['renamed'] ) ) );
			}
			$row['filed_as'] = implode( ', ', array_merge( array( str_replace( '-', ' ', (string) $row['type'] ) ), (array) ( $row['categories'] ?? array() ) ) );
			$row['services'] = array();
			$row['tags']     = array();
			$row['address']  = array();
			$row['timezone'] = in_array( $zone, timezone_identifiers_list(), true ) ? $zone : wp_timezone_string();
			$row['meta']     = array_filter( (array) ( $row['meta'] ?? array() ), static fn( $key ): bool => ! preg_match( self::SAMPLE_FACTS, (string) $key ), ARRAY_FILTER_USE_KEY );
			if ( in_array( $row['title'], $named, true ) ) {
				$row['features'] = array(); // It may be a real place: our hours, tickets or "pet friendly" would be wrong about it.
				$row['meta']     = array();
			}
			if ( '' !== $city || '' !== $country ) {
				$row['meta']['address'] = array(
					'address' => $city,
					'city'    => $city,
					'state'   => '',
					'country' => $country,
				);
				if ( ( $lat || $lng ) && ! in_array( $row['title'], $named, true ) ) {
					// About two kilometres round the centre, the same point every time.
					$row['meta']['address']['lat'] = round( $lat + ( crc32( $row['title'] ) % 41 - 20 ) / 1000, 4 );
					$row['meta']['address']['lng'] = round( $lng + ( crc32( strrev( $row['title'] ) ) % 41 - 20 ) / 1000, 4 );
				}
			}
			$content['listings'][ $n ] = $row;
		}
		return $content;
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'WB_LISTORA_PRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return sprintf(
			/* translators: %d: listings */
			__( '%d places run by the sample people, with photos, hours, map locations and reviews', 'wbcom-demo-installer' ),
			'' !== \WbcomDemo\Core\AbilityDemo::ns( $this ) ? (int) array_sum( array_column( $this->build_plan(), 0 ) ) : count( $this->content()['listings'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'wb_listora_show_wizard_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		// Same two flags as the plugin's own mark_setup_complete(), which it calls once a directory has listings.
		$settings = array(
			'wb_listora_setup_complete'                 => '1',
			'wb_listora_settings'                       => array( 'setup_complete' => true ),
			'transient:wb_listora_pages_review_pending' => null,
		);
		// Listora ships with no map tile source, so its maps draw nothing until the owner picks one. The demo sets
		// OpenStreetMap's standard tiles with their required credit so the Directory and listing maps show; Remove
		// everything puts the owner's blank values back. A live site should move to its own or a paid tile provider.
		if ( function_exists( 'wb_listora_get_setting' ) && '' === trim( (string) wb_listora_get_setting( 'map_tile_url', '' ) ) ) {
			$settings['wb_listora_settings'] += array(
				'map_provider'         => 'osm',
				'map_tile_url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'map_tile_attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
			);
		}
		return $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		return array(
			'term'       => array(
				self::missing_terms(
					array(
						'listora_listing_cat'      => array_column( $this->content()['listings'], 2 ),
						'listora_listing_feature'  => array_merge( array(), ...array_map( static fn( $l ) => (array) $l[11], $this->content()['listings'] ) ),
						// Listora files each listing under its city and country (Term_Helper::set_location_terms()).
						'listora_listing_location' => array_merge(
							array_column( $this->content()['listings'], 4 ),
							class_exists( '\WBListora\Core\Countries' ) ? array_map( static fn( $c ) => (string) \WBListora\Core\Countries::name( $c ), array_column( $this->content()['listings'], 5 ) ) : array()
						),
					)
				),
				'setup',
				__( 'listing categories, features and locations', 'wbcom-demo-installer' ),
			),
			'listing'    => array( count( $this->content()['listings'] ), 'sample', __( 'listings', 'wbcom-demo-installer' ) ),
			'attachment' => array( count( $this->content()['listings'] ), 'sample', __( 'listing photos', 'wbcom-demo-installer' ) ),
			'review'     => array( $this->review_count(), 'sample', __( 'reviews', 'wbcom-demo-installer' ) ),
		);
	}

	/**
	 * Reviews reviews() writes: two to four per listing, never by the listing's own owner.
	 */
	private function review_count(): int {
		$reviewers = array_values( array_unique( array_merge( People::indexes( 'reviewer' ), People::indexes( 'buyer' ) ) ) );
		$roster    = max( 1, count( People::roster() ) );
		$n         = 0;
		foreach ( array_values( $this->content()['listings'] ) as $k => $l ) {
			for ( $r = 0; $r < 2 + $k % 3; $r++ ) {
				$who = $reviewers[ ( $k * 2 + $r ) % max( 1, count( $reviewers ) ) ] ?? null;
				$n  += ( null === $who || $who === (int) $l[0] % $roster ) ? 0 : 1;
			}
		}
		return $n;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		return array( 'listings', 'reviews' );
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		'reviews' === $step ? $this->reviews( $ctx ) : $this->listings( $ctx );
	}

	/**
	 * Listings.
	 *
	 * @param Context $ctx Context.
	 */
	private function listings( Context $ctx ): void {
		$type = 'place';
		if ( class_exists( '\WBListora\Core\Listing_Type_Registry' ) ) {
			\WBListora\Core\Listing_Type_Registry::instance()->install_default( $type );
		}
		add_filter( 'wb_listora_should_send_notification', '__return_false' );
		foreach ( $this->content()['listings'] as $i => $l ) {
			list( $who, $title, $cat, $street, $city, $country, $lat, $lng, $price, $photo, $desc, $features ) = $l;
			$owner = $ctx->person( $who );
			// A step the engine retries after it died part way: a listing it already published is done; one still
			// a draft is finished below instead of being made a second time.
			$id = Ledger::find( $this->id(), 'listing', (string) $i );
			if ( $id && 'publish' === get_post_status( $id ) ) {
				continue;
			}
			$id = $id ? $id : wp_insert_post(
				array(
					'post_type'    => 'listora_listing',
					'post_status'  => 'draft',
					'post_title'   => $title,
					'post_content' => wpautop( $desc ),
					'post_author'  => $owner,
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'listing ' . $title, $id );
				continue;
			}
			$ctx->record( $this->id(), 'listing', (int) $id, 'sample', array( 'key' => (string) $i ) );
			wp_set_object_terms( $id, $type, 'listora_listing_type' );
			wp_set_object_terms( $id, array( $this->ensure_term( $cat, 'listora_listing_cat', $ctx ) ), 'listora_listing_cat' );
			$feature_ids = array();
			foreach ( $features as $f ) {
				$feature_ids[] = $this->ensure_term( $f, 'listora_listing_feature', $ctx );
			}
			wp_set_object_terms( $id, array_filter( $feature_ids ), 'listora_listing_feature' );
			$address = array(
				'address'     => $street . ', ' . $city,
				'lat'         => $lat,
				'lng'         => $lng,
				'city'        => $city,
				'state'       => '',
				'country'     => $country,
				'postal_code' => '',
			);
			$ctx->watch_terms( $this->id(), array( 'listora_listing_location' ), static fn() => \WBListora\ImportExport\Term_Helper::set_location_terms( (int) $id, $address ) );
			$hours = array();
			for ( $d = 0; $d < 7; $d++ ) {
				$hours[] = 0 === $d ? array(
					'day'    => 0,
					'closed' => true,
				) : array(
					'day'   => $d,
					'open'  => '08:00',
					'close' => 5 <= $d ? '22:00' : '18:00',
				);
			}
			foreach ( array(
				'address'        => $address,
				'phone'          => '+00 555 01' . sprintf( '%02d', $i ),
				'website'        => 'https://' . sanitize_title( $title ) . '.example',
				'price_range'    => $price,
				'business_hours' => $hours,
			) as $key => $value ) {
				\WBListora\Core\Meta_Handler::set_value( (int) $id, $key, $value );
			}
			$thumb = has_post_thumbnail( (int) $id ) ? 0 : $ctx->attachment( 'photos/' . $photo, $owner, $this->id() );
			if ( $thumb ) {
				set_post_thumbnail( (int) $id, $thumb );
			}
			if ( 0 === $i % 3 ) {
				update_post_meta( $id, '_listora_is_featured', true );
			}
			$date = $ctx->date( $i, count( $this->content()['listings'] ), 80 );
			\WbcomDemo\Core\Clock::set( $date );
			wp_update_post(
				array(
					'ID'            => $id,
					'post_status'   => 'publish',
					// time-ok: WordPress stores this field in site time beside its _gmt column; the build works in UTC.
					'post_date'     => get_date_from_gmt( $date ),
					'post_date_gmt' => $date,
					'edit_date'     => true,
				)
			);
			\WbcomDemo\Core\Clock::reset();
		}
		remove_filter( 'wb_listora_should_send_notification', '__return_false' );
	}

	/**
	 * Reviewers review through Listora's REST route.
	 *
	 * @param Context $ctx Context.
	 */
	private function reviews( Context $ctx ): void {
		$reviewers = array_values( array_unique( array_merge( $ctx->people( 'reviewer' ), $ctx->people( 'buyer' ) ) ) );
		$was       = get_current_user_id();
		add_filter( 'wb_listora_should_send_notification', '__return_false' );
		// Listora dates a new review now, and honours a created_at param only from moderators. Our sample reviews carry
		// their spread date on the request instead, which Listora's own insert filter (2.1.1+) passes back to us, so
		// the demo does not read "minutes ago" on every review.
		$dated = static function ( $row, $request ) {
			$when = $request instanceof \WP_REST_Request ? (string) $request->get_param( 'wdi_created_at' ) : '';
			if ( '' !== $when && is_array( $row ) ) {
				$row['created_at'] = $when;
				$row['updated_at'] = $when;
			}
			return $row;
		};
		add_filter( 'wb_listora_review_insert_data', $dated, 10, 2 );
		$listings = Ledger::ids( $this->id(), 'listing' );
		foreach ( $listings as $k => $listing_id ) {
			$owner = (int) get_post_field( 'post_author', $listing_id );
			for ( $r = 0; $r < 2 + $k % 3; $r++ ) {
				$uid = $reviewers[ ( $k * 2 + $r ) % max( 1, count( $reviewers ) ) ] ?? 0;
				if ( ! $uid || $uid === $owner ) {
					continue;
				}
				$review = $this->content()['reviews'][ ( $k + $r ) % count( $this->content()['reviews'] ) ];
				wp_set_current_user( $uid );
				$req = new \WP_REST_Request( 'POST', '/listora/v1/listings/' . $listing_id . '/reviews' );
				$req->set_param( 'wdi_created_at', $ctx->date( $k * 4 + $r, count( $listings ) * 4, 45 ) );
				$req->set_param( 'overall_rating', $review[0] );
				$req->set_param( 'title', $review[1] );
				$req->set_param( 'content', $review[2] );
				$res = rest_do_request( $req );
				if ( $res->is_error() ) {
					$ctx->warn( $this->id(), 'review', $res->as_error() );
					continue;
				}
				$data = (array) $res->get_data();
				if ( ! empty( $data['id'] ) ) {
					$ctx->record( $this->id(), 'review', (int) $data['id'], 'sample', array( 'listing' => $listing_id ) );
				}
				if ( 'pending' === ( $data['status'] ?? '' ) && ! empty( $data['id'] ) ) {
					// Listora holds new reviews for moderation by default, which is right for real reviews. A demo
					// listing with only pending reviews reads "No reviews yet", so the admin approves our own sample
					// reviews through Listora's moderator route; the owner's moderation setting is not changed.
					wp_set_current_user( $was );
					$approve = new \WP_REST_Request( 'PUT', '/listora/v1/reviews/' . (int) $data['id'] );
					$approve->set_param( 'status', 'approved' );
					$done = rest_do_request( $approve );
					if ( $done->is_error() ) {
						$ctx->warn( $this->id(), 'review', $done->as_error() );
					}
				}
			}
		}
		remove_filter( 'wb_listora_review_insert_data', $dated, 10 );
		remove_filter( 'wb_listora_should_send_notification', '__return_false' );
		wp_set_current_user( $was );
	}

	/**
	 * Remove one object.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		if ( 'term' === $row->object_type ) {
			return self::remove_unused_term( $id, (string) ( $row->meta['taxonomy'] ?? '' ) );
		}
		if ( 'attachment' === $row->object_type ) {
			return self::delete_post( $id, true );
		}
		if ( 'review' === $row->object_type ) {
			// Listora's own delete route, so the listing's rating and review count are recounted. Removed before
			// its listing (newest first); a review already gone with its listing answers 404.
			$req = new \WP_REST_Request( 'DELETE', '/listora/v1/reviews/' . $id );
			$res = rest_do_request( $req );
			return ! $res->is_error() || 404 === $res->get_status();
		}
		return self::delete_post( $id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function late_types(): array {
		return array( 'term' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		if ( ! function_exists( 'wb_listora_get_page_url' ) ) {
			return array();
		}
		$t        = $this->content()['guide'];
		$listings = Ledger::ids( $this->id(), 'listing' );
		$pick     = $listings ? (int) min( $listings ) : 0;
		if ( ! $pick ) {
			// A directory seeded another way: of its 30 newest listings, the one with the most reviews.
			$best = -1;
			foreach ( get_posts(
				array(
					'post_type'   => 'listora_listing',
					'post_status' => 'publish',
					'fields'      => 'ids',
					'numberposts' => 30,
				)
			) as $id ) {
				$count = class_exists( '\\WBListora\\Core\\Listing_Data' ) ? (int) \WBListora\Core\Listing_Data::get_rating_summary( (int) $id )['review_count'] : 0;
				if ( $count > $best ) {
					$best = $count;
					$pick = (int) $id;
				}
			}
		}
		$browse = (string) wb_listora_get_page_url( 'directory' );
		$member = People::user_id( 'reviewer' );
		return array(
			'name'         => $t['name'],
			'tab'          => $t['tab'],
			'member_label' => $t['member_label'],
			'owner_points' => $t['owner_points'],
			'roles'        => array(
				array(
					'key'    => 'member',
					'user'   => $member,
					'label'  => $t['roles']['member'][0],
					'points' => $t['roles']['member'][1],
				),
			),
			'member'       => self::guide_steps(
				$t['member'],
				array(
					'browse' => $browse,
					'open'   => $pick ? (string) get_permalink( $pick ) : $browse,
					'submit' => (string) wb_listora_get_page_url( 'submission' ),
					'manage' => (string) wb_listora_get_page_url( 'dashboard' ),
				),
				array(
					'browse' => array(
						'public' => true,
						'as'     => 'member',
					),
					'open'   => array(
						'public' => true,
						'as'     => 'member',
					),
					'submit' => array(
						'as'        => 'member',
						'highlight' => true,
					),
					'manage' => array( 'as' => 'member' ),
				)
			),
			'owner'        => self::guide_steps(
				$t['owner'],
				array(
					'listings' => admin_url( 'edit.php?post_type=listora_listing' ),
					'plans'    => post_type_exists( 'listora_plan' ) ? admin_url( 'edit.php?post_type=listora_plan' ) : null, // Plans come with WB Listora Pro.
					'badges'   => admin_url( 'admin.php?page=listora-badges' ),
				)
			),
			'highlights'   => self::guide_highlights( $t['highlights'] ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function offers_home(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * A directory site: the hero, listing and category counts, search, categories and the best-rated listings
	 * in WB Listora's own blocks.
	 *
	 * @param Context $ctx See parent.
	 */
	public function home( Context $ctx ): array {
		if ( ! function_exists( 'wb_listora_get_page_url' ) ) {
			return array();
		}
		$h      = (array) ( $this->content()['home'] ?? array() );
		$browse = (string) wb_listora_get_page_url( 'directory' );
		$add    = (string) wb_listora_get_page_url( 'submission' );
		$cats   = array(
			'columns' => 4,
			'limit'   => 8,
		);
		// A directory of several kinds shows the categories of its first two, in the owner's order: the block alone puts the fullest first.
		$brief = (array) $ctx->state->get( 'brief' );
		$types = array();
		if ( count( array_filter( (array) ( $brief['amounts'][ $this->id() ] ?? array() ) ) ) > 1 ) {
			foreach ( Ledger::ids( $this->id(), 'listing' ) as $id ) {
				$types = array_merge( $types, (array) wp_get_object_terms( (int) $id, 'listora_listing_type', array( 'fields' => 'slugs' ) ) );
			}
			$types = array_slice( array_values( array_unique( $types ) ), 0, 2 );
		}
		$by_category = count( $types ) < 2 ? Blocks::dynamic( 'listora/listing-categories', $cats ) : implode(
			'',
			array_map(
				static fn( string $type ): string => Blocks::dynamic(
					'listora/listing-categories',
					array(
						'limit'       => 4,
						'listingType' => $type,
					) + $cats
				),
				$types
			)
		);
		$featured    = array(
			'title'   => (string) $h['featured'], // The block puts its See all in the same row.
			'count'   => 3,
			'columns' => 3,
			'sort'    => 'rating',
		);
		// In an AI build the listings have no map point (ai_fit()): no empty map then.
		$on_map  = (bool) array_filter( Ledger::ids( $this->id(), 'listing' ), static fn( $id ): bool => ! empty( ( (array) get_post_meta( (int) $id, '_listora_address', true ) )['lat'] ) );
		$buttons = array_values( array_filter( array( $browse ? array( (string) $h['browse'], $browse ) : null, $add ? array( (string) $h['add'], $add ) : null ) ) );
		return array(
			'hero'     => array(
				'title'   => (string) $h['title'],
				'text'    => (string) $h['text'],
				'image'   => (string) $h['image'],
				'buttons' => $buttons,
				'closing' => (string) $h['closing'],
				'cta'     => $add ? array( (string) $h['add'], $add ) : ( $buttons[0] ?? array() ),
			),
			'stats'    => array(
				array( (int) ( wp_count_posts( 'listora_listing' )->publish ?? 0 ), __( 'listings', 'wbcom-demo-installer' ) ),
				array(
					(int) wp_count_terms(
						array(
							'taxonomy'   => 'listora_listing_cat',
							'hide_empty' => true,
						)
					),
					__( 'categories', 'wbcom-demo-installer' ),
				),
			),
			'sections' => array(
				Blocks::dynamic( 'listora/listing-featured', $featured ),
			),
			// A directory opens with its search and the places themselves; the map follows the categories.
			'lead'     => array(
				'skip'     => array( 'mediaverse' ),
				'opening'  => Blocks::intro( (string) $h['title'], (string) $h['text'] )
					. Blocks::dynamic(
						'listora/listing-search',
						array(
							'showTypeFilter'  => false,
							'showMoreFilters' => false,
						)
					)
					. Blocks::dynamic( 'listora/listing-featured', $featured ),
				'sections' => array_filter(
					array(
						Blocks::head( (string) $h['topics'][0], (string) $h['topics'][1] ) . $by_category,
						$on_map ? Blocks::head( (string) $h['map'][0], (string) $h['map'][1] ) . Blocks::dynamic( 'listora/listing-map', array( 'height' => '420px' ) ) : '',
					)
				),
			),
			// Search over the categories: one clean bar, its filters are on the directory page.
			'more'     => array(
				Blocks::head( (string) $h['cats'][0], (string) $h['cats'][1] )
					. Blocks::dynamic(
						'listora/listing-search',
						array(
							'showTypeFilter'  => false,
							'showMoreFilters' => false,
						)
					)
					. $by_category,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_items(): array {
		$url = function_exists( 'wb_listora_get_page_url' ) ? (string) wb_listora_get_page_url( 'directory' ) : '';
		return $url
			? array(
				array(
					'title' => __( 'Directory', 'wbcom-demo-installer' ),
					'url'   => $url,
				),
			)
			: array();
	}
}
