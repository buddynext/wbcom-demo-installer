<?php
/**
 * WB Gamification: a backdated points history so the leaderboard, levels and badges look lived-in.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Gamification provider. Uses ImportService (idempotent, backdated) and MemberData::purge.
 */
final class Gamification extends Provider {

	/** Actions the history is drawn from, with a weight for how often each happens. */
	private const ACTIONS = array(
		'bn_post_created'      => 5,
		'bn_comment_created'   => 8,
		'bn_reaction_received' => 10,
		'bn_followed'          => 3,
		'bn_space_joined'      => 2,
		'bn_poll_voted'        => 1,
	);

	/**
	 * Core WordPress actions WB Gamification registers on every site. They keep the history varied where BuddyNext is
	 * not active; without them every person ended on the same registration and kudos points (issue #3).
	 */
	private const WP_ACTIONS = array(
		'wp_leave_comment'         => 6,
		'wp_post_receives_comment' => 4,
	);

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'gamification';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ability_ns(): string {
		return 'wb-gamification';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WB Gamification';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'WB_GAM_VERSION' ) && class_exists( '\WBGam\Engine\ImportService' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'WB_GAM_VERSION' ) ? (string) WB_GAM_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '1.6.7'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'trophy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 90;
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return __( 'Points history, levels, earned badges and kudos between the sample people, so the leaderboard and profiles have a real spread', 'wbcom-demo-installer' );
	}

	/** Badges each role earns (badge ids from WB Gamification's default set). */
	private const ROLE_BADGES = array(
		'member'     => array( 'first_post', 'first_comment', 'first_friend' ),
		'moderator'  => array( 'community_voice', 'top_contributor' ),
		'instructor' => array( 'mentor', 'content_creator' ),
		'organizer'  => array( 'event_host', 'team_player' ),
		'vendor'     => array( 'prolific_writer' ),
		'reviewer'   => array( 'engaged_reader', 'comment_champion' ),
		'student'    => array( 'active_member' ),
		'attendee'   => array( 'social_connector' ),
	);

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'option:wb_gam_pending_setup_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		// The wizard's own Skip sets only the first flag. From 1.7.0 a fresh install starts Not live, which hides the
		// rewards pages from members until the owner launches: a demo is launched, and Remove everything restores it.
		$settings = array(
			'wb_gam_wizard_complete' => true,
			'wb_gam_live'            => '1',
		);
		$page     = (int) get_option( 'wb_gam_hub_page_id' );
		if ( $page && get_post( $page ) ) {
			$settings[ 'post_title:' . $page ] = __( 'Leaderboard', 'wbcom-demo-installer' ); // The demo links here; members know this word.
		}
		return $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		return array(
			'member_points' => array( 20, 'sample', __( 'points histories', 'wbcom-demo-installer' ) ),
			'badges'        => array( 20, 'sample', __( 'badge sets', 'wbcom-demo-installer' ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		// Sized from the roster: steps are planned before the people exist.
		return array_merge( self::batches( 'points', count( People::roster() ), 10 ), array( 'badges' ) );
	}

	/**
	 * Weighted list of the actions to draw the history from: only actions WB Gamification has registered on this site,
	 * so every event awards points.
	 *
	 * @return string[]
	 */
	private static function pool(): array {
		$pool = array();
		foreach ( self::ACTIONS + self::WP_ACTIONS as $action => $weight ) {
			if ( null === \WBGam\Engine\Registry::get_action( $action ) ) {
				continue;
			}
			$pool = array_merge( $pool, array_fill( 0, $weight, $action ) );
		}
		return $pool;
	}

	/**
	 * Ten people's history per step. Busier people get more events.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		if ( 'badges' === $step ) {
			$this->badges( $ctx );
			return;
		}
		$offset  = (int) substr( $step, 7 );
		$actions = self::pool();
		if ( ! $actions ) {
			return;
		}
		foreach ( array_slice( $ctx->people(), $offset, 10, true ) as $i => $uid ) {
			$events = 8 + ( ( $i * 37 ) % 53 );
			$rows   = array();
			for ( $e = 0; $e < $events; $e++ ) {
				$rows[] = array(
					'action_id'   => $actions[ ( $i * 13 + $e * 7 ) % count( $actions ) ],
					'user_id'     => $uid,
					'occurred_at' => gmdate( 'c', strtotime( $ctx->date( $e, $events, 60 ) . ' UTC' ) ),
					'source_key'  => 'wbcom-demo:' . $ctx->build_id() . ':' . $uid . ':' . $e,
				);
			}
			\WBGam\Engine\ImportService::ingest( $rows, true );
			$ctx->record( $this->id(), 'member_points', $uid );
		}
	}

	/**
	 * Earned badges by role, then kudos between people.
	 *
	 * @param Context $ctx Context.
	 */
	private function badges( Context $ctx ): void {
		if ( class_exists( '\WBGam\Engine\BadgeEngine' ) ) {
			foreach ( $ctx->people() as $i => $uid ) {
				$roles = (array) ( $ctx->profile( $uid )['roles'] ?? array( 'member' ) );
				$n     = 0;
				foreach ( $roles as $role ) {
					foreach ( self::ROLE_BADGES[ $role ] ?? array() as $badge ) {
						// Busier people earn more of their role badges.
						if ( $n < 2 + $i % 5 ) {
							\WBGam\Engine\BadgeEngine::award_badge( $uid, $badge, $ctx->date( $i * 3 + $n, 70, 55 ) );
							++$n;
						}
					}
				}
				$ctx->record( $this->id(), 'badges', $uid );
			}
		}
		if ( class_exists( '\WBGam\Engine\KudosEngine' ) ) {
			$people = $ctx->people();
			$count  = count( $people );
			foreach ( $people as $i => $giver ) {
				$to  = $people[ ( $i + 3 ) % $count ];
				$res = \WBGam\Engine\KudosEngine::send( $giver, $to, $this->content()['kudos'][ $i % count( $this->content()['kudos'] ) ] );
				if ( is_wp_error( $res ) ) {
					$ctx->warn( $this->id(), 'kudos', $res );
				}
			}
		}
	}

	/**
	 * Purge one sample person's points, badges and streaks.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		if ( is_callable( array( '\WBGam\Engine\MemberData', 'purge' ) ) ) {
			\WBGam\Engine\MemberData::purge( (int) $row->object_id );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		$hub = (int) get_option( 'wb_gam_hub_page_id' );
		if ( ! $hub || 'publish' !== get_post_status( $hub ) ) {
			return array();
		}
		$t     = $this->content()['guide'];
		$url   = (string) get_permalink( $hub );
		$admin = static fn( string $slug ): string => admin_url( 'admin.php?page=' . $slug );
		return array(
			'name'       => $t['name'],
			'tab'        => $t['tab'],
			'member'     => self::guide_steps(
				$t['member'],
				array(
					'leaderboard' => add_query_arg( 'panel', 'leaderboard', $url ),
					'badges'      => $url,
				),
				array( 'leaderboard' => array( 'public' => true ) )
			),
			'owner'      => self::guide_steps(
				$t['owner'],
				array(
					'rules'  => $admin( 'wb-gamification' ),
					'badges' => $admin( 'wb-gamification-badges' ),
				)
			),
			'highlights' => self::guide_highlights( $t['highlights'] ),
		);
	}

	/**
	 * Home page section: the three members with the most points, linked to the full leaderboard.
	 *
	 * @param Context $ctx Build context.
	 */
	public function home( Context $ctx ): array {
		// Jetonomy's section already shows who helps the most: one leaderboard on the page.
		if ( ! Blocks::has( 'wb-gamification/top-members' ) || ( $ctx->includes( 'jetonomy' ) && \WbcomDemo\Core\Registry::get( 'jetonomy' )?->available() ) ) {
			return array();
		}
		$h    = (array) $this->content()['home'];
		$link = $this->menu_items();
		return array(
			'sections' => array(
				Blocks::head( (string) $h['leaders'][0], (string) $h['leaders'][1], $link ? (string) $h['leaders'][2] : '', (string) ( $link[0]['url'] ?? '' ) )
					. Blocks::dynamic( 'wb-gamification/top-members', array( 'limit' => 3 ) ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_items(): array {
		$page = (int) get_option( 'wb_gam_hub_page_id' );
		return $page && 'publish' === get_post_status( $page )
			? array(
				array(
					'title' => __( 'Leaderboard', 'wbcom-demo-installer' ),
					// The hub opens on the viewer's own stats, which are empty for the site owner; open its
					// leaderboard panel so the menu shows the community ranking.
					'url'   => add_query_arg( 'panel', 'leaderboard', get_permalink( $page ) ),
				),
			)
			: array();
	}
}
