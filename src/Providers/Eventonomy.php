<?php
/**
 * Eventonomy: upcoming and past events, venues, organizers and RSVPs.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Registry;
use WbcomDemo\Core\Provider;
use WbcomDemo\Core\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Eventonomy provider. Uses Eventonomy services and repositories.
 */
final class Eventonomy extends Provider {

	private const PER_STEP = 5;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'eventonomy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ability_ns(): string {
		return 'eventonomy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ability_types(): array {
		return array(
			'events' => 'event',
			'venues' => 'venue',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Eventonomy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'EVENTONOMY_VERSION' ) && function_exists( 'evnm' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'EVENTONOMY_VERSION' ) ? (string) EVENTONOMY_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '1.9.1'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'cal';
	}

	/**
	 * {@inheritDoc}
	 */
	public function share_type(): string {
		return 'event';
	}

	/**
	 * {@inheritDoc}
	 *
	 * Eventonomy keeps events in its own tables: read them through its repository, public and published only.
	 *
	 * @param Context $ctx See parent.
	 */
	public function shareables( Context $ctx ): array {
		if ( ! class_exists( '\\Eventonomy\\Repository\\EventRepository' ) ) {
			return array();
		}
		$repo  = new \Eventonomy\Repository\EventRepository();
		$items = array();
		foreach ( self::pick( Ledger::ids( $this->id(), 'event' ) ) as $k => $id ) {
			$e   = $repo->get( $id );
			$url = $e ? (string) apply_filters( 'evnm_event_permalink', '', (int) $e['id'], $e ) : ''; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Eventonomy's own permalink filter.
			if ( ! $e || 'published' !== $e['status'] || 'public' !== $e['visibility'] || '' === $url ) {
				continue;
			}
			$settings = is_array( $e['settings'] ) ? $e['settings'] : (array) json_decode( (string) $e['settings'], true );
			$items[]  = array(
				'url'     => $url,
				'title'   => (string) $e['title'],
				'excerpt' => (string) ( '' !== (string) $e['excerpt'] ? $e['excerpt'] : $e['content'] ),
				'image'   => (string) ( $settings['image'] ?? '' ),
				'author'  => (int) $e['author_id'],
				// Shared in the last weeks, spread by position (events are dated by when they happen).
				'date'    => $ctx->date( 40 + $k * 6, 60, 30 ),
			);
		}
		return $items;
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 45;
	}

	/**
	 * The sample events: content `events`, or the whole content when a pack passes a plain list.
	 *
	 * @return array<int,array<int,mixed>>
	 */
	private function events(): array {
		$c = $this->content();
		return isset( $c['events'] ) ? array_values( (array) $c['events'] ) : array_values( array_filter( $c, 'is_int', ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_keep(): array {
		// Address and city stay with their country code.
		$rows = $this->events();
		return array_values( array_unique( array_merge( array_column( $rows, 3 ), array_column( $rows, 4 ) ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_names(): array {
		return array( 'events', 'title', 0 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_pictures(): array {
		return (array) glob( WP_PLUGIN_DIR . '/eventonomy/assets/demo/*.webp' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<int|string,mixed> $content Content, in the product's own shape.
	 * @param array<string,mixed>     $brief   The idea the owner picked.
	 * @return array<int|string,mixed>
	 */
	public function ai_fit( array $content, array $brief ): array {
		// Eventonomy's sample events are spread over US cities; the owner's site has one place, and its own time zone.
		$zone = (string) ( $brief['timezone'] ?? '' );
		$zone = '' !== $zone ? $zone : wp_timezone_string();
		foreach ( (array) ( $content['events'] ?? array() ) as $n => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row['timezone'] = in_array( $zone, timezone_identifiers_list(), true ) ? $zone : 'UTC';
			$row['country']  = (string) ( $brief['country'] ?? '' );
			if ( isset( $brief['city'] ) && '' !== (string) ( $row['city'] ?? '' ) ) {
				$row['city'] = $brief['city']; // Empty when the owner named no place: the venue then stands alone.
			}
			// A sample organizer the AI did not rename is from another subject: the site itself runs that event.
			if ( isset( $brief['renamed'], $row['organizer'] ) && '' !== (string) ( $brief['name'] ?? '' ) && ! in_array( $row['organizer'], $brief['renamed'], true ) ) {
				$row['organizer'] = $brief['name'];
			}
			$content['events'][ $n ] = self::on_its_day( self::as_promised( $row, $brief ) );
		}
		return $content;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Plain events only: a name given to one that is online, sold out, on paid tickets or on a fixed repeat would carry that along.
	 *
	 * @param array<int|string,mixed> $content Content, in the product's own shape.
	 * @param array<string,mixed>     $brief   The idea the owner picked.
	 */
	public function ai_promised( array $content, array $brief ): array {
		$plain = array_filter(
			(array) ( $content['events'] ?? array() ),
			static fn( $row ): bool => is_array( $row ) && ! array_intersect_key( $row, array_flip( array( 'is_virtual', 'recurring', 'sell_out', 'tickets', 'asks_questions', 'registration_mode', 'country' ) ) )
		);
		$names = (array) ( $brief['named'][ $this->id() ] ?? array() );
		$rows  = array_slice( \WbcomDemo\Ai\Pack::names( $this, array( 'events' => $plain ) ), 0, count( $names ) );
		return array_combine( $rows, array_slice( $names, 0, count( $rows ) ) );
	}

	/** Marks the home page's events list that starts after the event its opening shows. */
	private const AFTER_NEXT = 'wdi-after-next';

	/**
	 * Before that list is drawn: leave out the next event, which the page's opening shows. Without this plugin it is only shown twice.
	 *
	 * @param string|null         $html  Drawn already.
	 * @param array<string,mixed> $block Parsed block.
	 * @return string|null
	 */
	public static function list_after_next( $html, $block ) {
		if ( 'eventonomy/events-list' !== ( $block['blockName'] ?? '' ) || self::AFTER_NEXT !== ( $block['attrs']['className'] ?? '' ) ) {
			return $html;
		}
		$skip = static function ( array $args ) use ( &$skip ): array {
			remove_filter( 'evnm_events_query_args', $skip ); // This list's own query only.
			$next = evnm( \Eventonomy\Contracts\EventRepositoryInterface::class )->query( array( 'per_page' => 2 ) + $args )['items'] ?? array();
			return count( $next ) > 1 ? array( 'exclude' => array( (int) $next[0]['id'] ) ) + $args : $args;
		};
		add_filter( 'evnm_events_query_args', $skip );
		return $html;
	}

	/**
	 * A promised event happens as its line on the idea screen said: that weekday and time, online or at a venue, once or weekly.
	 *
	 * @param array<string,mixed> $row   Event.
	 * @param array<string,mixed> $brief The idea the owner picked.
	 * @return array<string,mixed>
	 */
	public static function as_promised( array $row, array $brief ): array {
		$title = (string) ( $row['title'] ?? '' );
		if ( '' === $title || ! in_array( $title, (array) ( $brief['named']['eventonomy'] ?? array() ), true ) ) {
			return $row;
		}
		$row['promise'] = (string) current( array_filter( array_merge( (array) ( $brief['highlights'] ?? array() ), array( $title ) ), static fn( string $line ): bool => str_starts_with( $line, $title ) ) );
		$facts          = strtolower( (string) ( $brief['when'][ $title ] ?? '' ) );
		if ( preg_match( '/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $facts, $at ) && preg_match( '/^(\d\d):(\d\d)-(\d\d):(\d\d)$/', (string) ( $row['time'] ?? '' ), $t ) ) {
			$start       = (int) $at[1] * 60 + (int) $at[2];
			$end         = ( $start + min( 120, ( (int) $t[3] * 60 + (int) $t[4] - (int) $t[1] * 60 - (int) $t[2] + 1440 ) % 1440 ) ) % 1440;
			$row['time'] = sprintf( '%02d:%02d-%02d:%02d', intdiv( $start, 60 ), $start % 60, intdiv( $end, 60 ), $end % 60 );
		}
		$on = preg_match( '/\b(sun|mon|tue|wed|thu|fri|sat)/', $facts, $d ) ? array_search( $d[1], array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ), true ) : false;
		if ( false !== $on ) {
			$row['day'] = self::in_month( self::next_on( 2, (int) $on ), $title ); // In the coming week, where the owner looks for it first.
		}
		if ( str_contains( $facts, 'weekly' ) ) {
			$row['recurring'] = true;
		}
		if ( str_contains( $facts, 'online' ) ) {
			$row = array_merge(
				$row,
				array(
					'is_virtual' => true,
					'join_url'   => 'https://meet.example.com/' . sanitize_title( $title ),
					'venue'      => '',
					'city'       => '',
				)
			);
		}
		return $row;
	}

	/**
	 * An event whose name gives its place in the month ("First Saturday Walk") moves on, week by week, to such a day.
	 *
	 * @param int    $day  Days from today, on the right weekday.
	 * @param string $name Event name.
	 */
	private static function in_month( int $day, string $name ): int {
		if ( ! preg_match( '/\b(first|second|third|fourth|last)\s+(?:sun|mon|tues|wednes|thurs|fri|satur)day\b/i', $name, $m ) ) {
			return $day;
		}
		$nth = array_search(
			strtolower( $m[1] ),
			array(
				1 => 'first',
				'second',
				'third',
				'fourth',
			),
			true
		);
		for ( $week = 0; $week < 6; $week++ ) {
			// time-ok: works out a day of the month in the site's timezone, as next_on(); nothing is shown.
			list( $date, $days ) = array_map( 'intval', explode( ' ', wp_date( 'j t', time() + ( $day + 7 * $week ) * DAY_IN_SECONDS ) ) );
			if ( $nth ? (int) ceil( $date / 7 ) === $nth : $date + 7 > $days ) {
				return $day + 7 * $week;
			}
		}
		return $day;
	}

	/**
	 * The first such weekday from a day on; for an event that is over, the last one before it.
	 *
	 * @param int $day Days from today.
	 * @param int $on  Weekday, 0 for Sunday.
	 */
	private static function next_on( int $day, int $on ): int {
		// time-ok: works out a weekday in the site's timezone, the one the event is made in; nothing is shown.
		$ahead = ( $on - (int) wp_date( 'w', time() + $day * DAY_IN_SECONDS ) + 7 ) % 7;
		return $day + ( $day < 0 && $ahead ? $ahead - 7 : $ahead );
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'EVENTONOMY_PRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		if ( '' !== \WbcomDemo\Core\AbilityDemo::ns( $this ) ) {
			return sprintf(
				/* translators: %d: events */
				__( '%d events, online and in person, with venues, organizers and RSVPs', 'wbcom-demo-installer' ),
				$this->build_plan()['event'][0] ?? 0
			);
		}
		$past = count( array_filter( $this->events(), static fn( $e ) => $e[7] < 0 ) );
		return sprintf(
			/* translators: 1: upcoming events, 2: past events */
			__( '%1$d upcoming and %2$d past events, online and in person, with venues, organizers and RSVPs', 'wbcom-demo-installer' ),
			count( $this->events() ) - $past,
			$past
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'evnm_show_wizard_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		return array(
			'evnm_settings' => array( 'setup_complete' => true ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		$venues     = array();
		$organizers = array();
		$cats       = array();
		foreach ( $this->events() as $e ) {
			if ( ! $e[10] && '' !== $e[2] ) {
				$venues[ $e[2] ] = true;
			}
			$organizers[ $e[6] ] = true;
			$cats[]              = $e[1];
		}
		// One venue per place and one organizer per sample person, as Eventonomy creates them.
		return array(
			'category'   => array( self::missing_terms( array( 'evnm_event_category' => $cats ) ), 'setup', __( 'event categories', 'wbcom-demo-installer' ) ),
			'venue'      => array( count( $venues ), 'setup', __( 'venues', 'wbcom-demo-installer' ) ),
			'organizer'  => array( count( $organizers ), 'setup', __( 'organizers', 'wbcom-demo-installer' ) ),
			'event'      => array( count( $this->events() ), 'sample', __( 'events', 'wbcom-demo-installer' ) ),
			'attachment' => array( count( $this->events() ), 'sample', __( 'event images', 'wbcom-demo-installer' ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		return array_merge( self::batches( 'events', count( $this->events() ), self::PER_STEP ), array( 'rsvps' ) );
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		if ( 'rsvps' === $step ) {
			$this->rsvps( $ctx );
			return;
		}
		$offset   = (int) substr( $step, 7 );
		$svc      = evnm( \Eventonomy\Services\EventService::class );
		$repo     = evnm( \Eventonomy\Contracts\EventRepositoryInterface::class );
		$tz       = wp_timezone_string();
		$approver = (int) current(
			get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'fields'  => 'ID',
					'orderby' => 'ID',
				)
			)
		); // The owner who approves the sample events.
		$approver = $approver && \Eventonomy\Core\Capabilities::user_can( $approver, 'evnm_edit_others_events' ) ? $approver : 0; // Eventonomy grants it at runtime, not on the role.
		foreach ( array_slice( $this->events(), $offset, self::PER_STEP, true ) as $i => $e ) {
			$i = (int) $i; // The events are a list.
			list( $title, $cat, $venue, $address, $city, $country, $who, $days, $time, $desc, $virtual, $image ) = $e;
			if ( Ledger::find( $this->id(), 'event', (string) $i ) ) {
				continue; // Made before the engine retried this step.
			}
			$organizer = $ctx->person( $who );
			if ( function_exists( 'evnm_grant_organizer_role' ) ) {
				evnm_grant_organizer_role( $organizer );
			}
			list( $start, $end ) = explode( '-', $time );
			$day                 = gmdate( 'Y-m-d', strtotime( ( $days >= 0 ? '+' : '' ) . $days . ' days' ) );
			$input               = array(
				'title'       => $title,
				'content'     => wpautop( $desc ),
				'start_local' => $day . 'T' . $start,
				'end_local'   => $day . 'T' . $end,
				'timezone'    => $tz ? $tz : 'UTC',
				'status'      => 'published',
				'visibility'  => 'public',
				'organizer'   => array( 'name' => (string) ( $ctx->profile( $organizer )['name'] ?? '' ) ),
				'is_virtual'  => $virtual ? 1 : 0,
			);
			$input['settings']   = array();
			// Eventonomy reads the cover from settings.image (a URL), the same field its importers fill.
			$photo = $ctx->attachment( $image, $organizer, $this->id() );
			if ( $photo ) {
				$input['settings']['image'] = (string) wp_get_attachment_url( $photo );
			}
			if ( $virtual ) {
				$input['settings']['join_url'] = 'https://meet.example.com/' . sanitize_title( $title );
			} else {
				$input['city']    = $city;
				$input['country'] = $country;
				$input['venue']   = array(
					'name'    => $venue,
					'address' => $address . ', ' . $city,
				);
			}
			$was = get_current_user_id();
			wp_set_current_user( $organizer );
			\WbcomDemo\Core\Clock::set( $ctx->date( $i, 12, 50 ) );
			$row = $svc->create(
				$input,
				array(
					'user_id' => $organizer,
					'source'  => 'demo',
				)
			);
			wp_set_current_user( $was );
			\WbcomDemo\Core\Clock::reset();
			if ( is_wp_error( $row ) || empty( $row['id'] ) ) {
				$ctx->warn( $this->id(), 'event ' . $title, is_wp_error( $row ) ? $row : 'not created' );
				continue;
			}
			$id = (int) $row['id'];
			// Recorded first, so a step that dies after this point is retried without making the event again.
			$ctx->record(
				$this->id(),
				'event',
				$id,
				'sample',
				array(
					'organizer' => $organizer,
					'key'       => (string) $i,
				)
			);
			if ( 'pending' === ( $row['status'] ?? '' ) && $approver ) {
				// A fresh Eventonomy holds member events for approval (its activation default). The sample organizers'
				// events are approved the way the owner would, through Eventonomy's own update by a moderator, so the
				// demo has live events with RSVPs; the site's approval setting itself is left as Eventonomy set it.
				$svc->update( $id, array( 'status' => 'published' ), array( 'user_id' => $approver ) );
			}
			$repo->update( $id, array( 'created_at' => $ctx->date( $i, 12, 50 ) ) );
			if ( ! empty( $row['venue_id'] ) ) {
				$ctx->record( $this->id(), 'venue', (int) $row['venue_id'], 'setup' );
			}
			if ( ! empty( $row['organizer_id'] ) ) {
				$ctx->record( $this->id(), 'organizer', (int) $row['organizer_id'], 'setup' );
			}
			$term = $this->ensure_term( $cat, 'evnm_event_category', $ctx, '', 'category' );
			if ( $term ) {
				wp_set_object_terms( $id, array( $term ), 'evnm_event_category' );
			}
		}
	}

	/**
	 * Attendees RSVP to each event.
	 *
	 * @param Context $ctx Context.
	 */
	private function rsvps( Context $ctx ): void {
		$svc       = evnm( \Eventonomy\Services\RsvpService::class );
		$attendees = array_values( array_unique( array_merge( $ctx->people( 'attendee' ), $ctx->people( 'organizer' ) ) ) );
		foreach ( Ledger::ids( $this->id(), 'event' ) as $k => $event_id ) {
			$n   = 3 + ( $k * 3 ) % 7;
			$max = min( $n, count( $attendees ) );
			for ( $a = 0; $a < $max; $a++ ) {
				$uid = $attendees[ ( $k + $a ) % count( $attendees ) ];
				\WbcomDemo\Core\Clock::set( $ctx->date( $k * 9 + $a, 120, 45 ) );
				$was = get_current_user_id();
				wp_set_current_user( $uid );
				$res = $svc->rsvp(
					array(
						'event_id'     => $event_id,
						'user_id'      => $uid,
						'status'       => 0 === $a % 4 ? 'maybe' : 'going',
						'guests_count' => 0,
					),
					array( 'user_id' => $uid )
				);
				wp_set_current_user( $was );
				if ( is_wp_error( $res ) ) {
					$ctx->warn( $this->id(), 'rsvp', $res );
				}
			}
		}
	}

	/**
	 * Remove one object.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		switch ( $row->object_type ) {
			case 'event':
				$res = evnm( \Eventonomy\Services\EventService::class )->delete( $id, array( 'user_id' => get_current_user_id() ) );
				return ! is_wp_error( $res ) || ! evnm( \Eventonomy\Contracts\EventRepositoryInterface::class )->find( $id );
			case 'venue':
				$repo = evnm( \Eventonomy\Contracts\VenueRepositoryInterface::class );
				if ( 0 === (int) $repo->usage_count( $id ) ) {
					$repo->delete( $id );
				}
				return true;
			case 'organizer':
				$repo = evnm( \Eventonomy\Contracts\OrganizerRepositoryInterface::class );
				if ( 0 === (int) $repo->usage_count( $id ) ) {
					$repo->delete( $id );
				}
				return true;
			case 'category':
				return self::remove_unused_term( $id, 'evnm_event_category' );
			case 'attachment':
				return self::delete_post( $id, true );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function late_types(): array {
		return array( 'venue', 'organizer', 'category' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		$t = $this->content()['guide'] ?? array();
		if ( ! $t || ! function_exists( 'evnm_events_page_url' ) || ! function_exists( 'evnm_dashboard_url' ) ) {
			return array();
		}
		$events = (string) evnm_events_page_url();
		$admin  = static fn( string $page ): string => admin_url( 'admin.php?page=' . $page );
		$role   = static fn( string $key ): array => array(
			'key'    => $key,
			'user'   => People::user_id( $key ),
			'label'  => $t['roles'][ $key ][0],
			'points' => $t['roles'][ $key ][1],
		);
		return array(
			'name'         => $t['name'],
			'tab'          => $t['tab'],
			'member_label' => $t['member_label'],
			'owner_points' => $t['owner_points'],
			'roles'        => array( $role( 'attendee' ), $role( 'organizer' ) ),
			'member'       => self::guide_steps(
				$t['member'],
				array(
					'browse'   => '' !== $events ? $events : null,
					'calendar' => function_exists( 'evnm_public_calendar_url' ) ? (string) evnm_public_calendar_url() : null,
					'tickets'  => (string) evnm_dashboard_url( 'attending' ),
					'host'     => (string) evnm_dashboard_url( 'create' ),
				),
				array(
					'browse'   => array(
						'public' => true,
						'as'     => 'attendee',
					),
					'calendar' => array(
						'public' => true,
						'as'     => 'attendee',
					),
					'tickets'  => array( 'as' => 'attendee' ),
					'host'     => array(
						'as'        => 'organizer',
						'highlight' => true,
					),
				)
			),
			'owner'        => self::guide_steps(
				$t['owner'],
				array(
					'events'    => $admin( 'eventonomy-events' ),
					'attendees' => $admin( 'eventonomy-attendees' ),
					'reports'   => $admin( 'eventonomy-reports' ),
					'settings'  => $admin( 'eventonomy-settings' ),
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
	 * An events site: the hero, event and venue counts and the coming events in Eventonomy's own block.
	 *
	 * @param Context $ctx See parent.
	 */
	public function home( Context $ctx ): array {
		if ( ! function_exists( 'evnm_events_page_url' ) || ! evnm_events_page_url() ) {
			return array();
		}
		$h      = (array) ( $this->content()['home'] ?? array() );
		$events = (string) evnm_events_page_url();
		$host   = function_exists( 'evnm_dashboard_url' ) ? (string) evnm_dashboard_url( 'create' ) : '';
		$browse = array( (string) $h['browse'], $events );
		$pages  = Registry::get( 'pages' );
		// A visitor can join, few can host: joining comes second when the site has members, hosting is in the footer and on the events page.
		$joins   = $pages instanceof Pages && $ctx->includes( 'buddynext' );
		$second  = $joins ? $pages->join_button() : ( $host ? array( (string) $h['host'], $host ) : array() );
		$buttons = array_values( array_filter( array( $browse, $second ) ) );
		$list    = array( 'perPage' => 3 ); // One row; the block's own Load more brings the rest, so the section has no link.
		// Eventonomy keeps events in its own tables with no public count; these are the events and venues on this site.
		// Upcoming only, the number the events page lists.
		$repo     = new \Eventonomy\Repository\EventRepository();
		$now      = gmdate( 'Y-m-d H:i:s' );
		$upcoming = count(
			array_filter(
				Ledger::ids( $this->id(), 'event' ),
				static function ( $id ) use ( $repo, $now ): bool {
					$e = (array) $repo->get( $id );
					return (string) ( $e['next_occurrence_utc'] ?? '' ) >= $now && 'published' === ( $e['status'] ?? '' ) && 'public' === ( $e['visibility'] ?? '' );
				}
			)
		);
		$counts   = array( $upcoming, count( Ledger::ids( $this->id(), 'venue' ) ) );
		return array(
			'hero'     => array(
				'title'   => (string) $h['title'],
				'text'    => (string) $h['text'],
				'image'   => (string) $h['image'],
				'buttons' => $buttons,
				'links'   => array_values( array_filter( array( $browse, $host ? array( (string) $h['host'], $host ) : array() ) ) ), // The footer: joining has its own link there.
				// The last words ask what the second button offers.
				'closing' => $joins ? $pages->closing() : (string) $h['closing'],
				'cta'     => $second,
			),
			'stats'    => array(
				array( $counts[0], __( 'upcoming events', 'wbcom-demo-installer' ) ),
				array( $counts[1], __( 'venues', 'wbcom-demo-installer' ) ),
			),
			'sections' => array(
				Blocks::head( (string) $h['coming'][0], (string) $h['coming'][1] ) . Blocks::dynamic( 'eventonomy/events-list', $list ),
			),
			// An events site opens with its next event, with its photo and button; the months are on the events page.
			'lead'     => array(
				'skip'     => array( 'mediaverse' ),
				'opening'  => Blocks::split(
					Blocks::intro( (string) $h['title'], (string) $h['text'] )
						. Blocks::buttons( $buttons ),
					Blocks::dynamic(
						'eventonomy/upcoming',
						array(
							'title'     => '', // The card says it all: date, name, place, price, button.
							'layout'    => 'next',
							'count'     => 1,
							'className' => 'is-style-photo-card',
						)
					),
					50,
					true
				),
				'sections' => array(
					// "Load more" would count from the event left out, so the link to the events page takes its place.
					Blocks::head( (string) $h['coming'][0], (string) $h['coming'][1], (string) $h['all'], $events )
						. Blocks::dynamic(
							'eventonomy/events-list',
							$list + array(
								'showCount'    => false,
								'showLoadMore' => false,
								'className'    => self::AFTER_NEXT,
							)
						),
				),
			),
		);
	}

	/**
	 * An event whose name says "Tuesday evening" is on a Tuesday evening: move it to the next such day (the one before, when
	 * it is over), at a time that fits. The name decides, else the text.
	 *
	 * @param array<string,mixed> $row Event.
	 * @return array<string,mixed>
	 */
	public static function on_its_day( array $row ): array {
		if ( ! isset( $row['day'] ) || ! preg_match( '/^(\d\d):(\d\d)-(\d\d):(\d\d)$/', (string) ( $row['time'] ?? '' ), $t ) ) {
			return $row;
		}
		global $wp_locale;
		$days = array();
		foreach ( array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' ) as $n => $name ) {
			$days[ $name ] = $n;
			if ( $wp_locale instanceof \WP_Locale ) {
				$days[ mb_strtolower( $wp_locale->get_weekday( $n ) ) ] = $n;
			}
		}
		foreach ( array( $row['title'] ?? '', $row['promise'] ?? '', $row['description'] ?? '' ) as $text ) {
			$said = array_unique( array_intersect_key( $days, array_flip( (array) preg_split( '/s?[^\p{L}]+|s$/u', mb_strtolower( (string) $text ) ) ) ) );
			if ( 1 === count( $said ) ) {
				$row['day'] = self::next_on( (int) $row['day'], (int) reset( $said ) );
				break;
			}
		}
		$start = (int) $t[1] * 60 + (int) $t[2];
		$long  = min( 180, ( (int) $t[3] * 60 + (int) $t[4] - $start + 1440 ) % 1440 );
		// shortcut: English words only, add others when sites in more languages need it.
		foreach ( array(
			array( 'morning|breakfast|sunrise', 300, 719, 540 ),
			array( 'afternoon|lunch', 720, 1019, 840 ),
			array( 'evening|night|dusk|sunset', 1020, 1439, 1110 ),
		) as list( $words, $from, $to, $at ) ) {
			if ( ! preg_match( '/\b(' . $words . ')\b/i', (string) ( $row['promise'] ?? $row['title'] ?? '' ) ) ) {
				continue;
			}
			if ( $start < $from || $start > $to ) {
				$row['time'] = sprintf( '%02d:%02d-%02d:%02d', intdiv( $at, 60 ), $at % 60, intdiv( $at + $long, 60 ), ( $at + $long ) % 60 );
			}
			break; // "Cleanup Morning and Shared Lunch" is in the morning.
		}
		return $row;
	}

	/**
	 * An AI site sells tickets in its own country's money, when Eventonomy still has its default.
	 *
	 * @param Context $ctx Context.
	 */
	public function seeding( Context $ctx ): void {
		$country = (string) ( ( (array) $ctx->state->get( 'brief' ) )['country'] ?? '' );
		$saved   = (array) get_option( 'evnm_settings', array() );
		if ( '' === $country || ! class_exists( '\NumberFormatter' ) || 'USD' !== ( $saved['currency'] ?? 'USD' ) ) {
			return;
		}
		$code = (string) ( new \NumberFormatter( 'en_' . $country, \NumberFormatter::CURRENCY ) )->getTextAttribute( \NumberFormatter::CURRENCY_CODE );
		if ( preg_match( '/^[A-Z]{3}$/', $code ) && 'XXX' !== $code ) {
			Snapshot::write( 'evnm_settings', array( 'currency' => $code ) + $saved, true );
		}
	}

	/**
	 * Eventonomy's sample tags (nightlife, tech) belong to its own sample events, not to an AI site's.
	 *
	 * @param Context $ctx Context.
	 */
	public function seeded( Context $ctx ): void {
		if ( ! $ctx->state->get( 'ai_maps' ) ) {
			return;
		}
		foreach ( (array) ( ( (array) get_option( 'evnm_demo_seeded', array() ) )['tags'] ?? array() ) as $tag ) {
			wp_delete_term( (int) $tag, 'evnm_event_tag' );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_items(): array {
		return function_exists( 'evnm_events_page_url' ) && evnm_events_page_url()
			? array(
				array(
					'title' => __( 'Events', 'wbcom-demo-installer' ),
					'url'   => evnm_events_page_url(),
				),
			)
			: array();
	}
}
