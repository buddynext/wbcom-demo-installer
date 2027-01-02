<?php
/**
 * WPMediaVerse: a photo library across the sample people, albums and favorites.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Clock;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;
use WbcomDemo\Core\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * MediaVerse provider. Uses the MediaVerse container services only.
 */
final class MediaVerse extends Provider {

	private const PER_STEP = 8;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'mediaverse';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'MediaVerse';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'MVS_VERSION' ) && class_exists( '\WPMediaVerse\Core\Plugin' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'MVS_VERSION' ) ? (string) MVS_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '2.6.4'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'image';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 20;
	}

	/**
	 * {@inheritDoc}
	 */
	public function keeps_logs(): string {
		return __( 'MediaVerse keeps its usage ledger as an accounting record, with the sample people removed from it. The sample photo files are deleted in the background over the next minutes.', 'wbcom-demo-installer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_skip_keys(): array {
		return array( 'photos', 'tags' ); // Library photos: their titles describe the pictures.
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'MVS_PRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return sprintf(
			/* translators: %d: photos */
			__( '%d photos with titles and tags across the sample people, 3 albums and favorites', 'wbcom-demo-installer' ),
			count( $this->content()['photos'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'mvs_activation_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		return array(
			'mvs_setup_complete' => true,
		) + ( self::pro() ? array(
			// The Compete hub is off until switched on; Remove everything puts these back.
			'mvs_competitions_enabled'        => '1',
			'mvs_challenges_enabled'          => '1',
			'mvs_battles_enabled'             => '1',
			// Its first run would start a challenge of its own beside the demo's.
			'mvs_gamification_first_run_done' => '1',
		) : array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function reload_after_settings(): bool {
		return self::pro(); // Competitions load on the request after they are switched on.
	}

	/**
	 * Whether WPMediaVerse Pro is active.
	 */
	private static function pro(): bool {
		return class_exists( '\WPMediaVersePro\Challenges\ChallengeService' ) && class_exists( '\WPMediaVersePro\Battles\BattleService' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		$photos = $this->content()['photos'];
		$pro    = self::pro() ? array(
			'contest'  => array( 2, 'sample', __( 'photo challenge and battle', 'wbcom-demo-installer' ) ),
			'document' => array( count( $this->content()['documents'] ), 'sample', __( 'shared documents', 'wbcom-demo-installer' ) ),
		) : array();
		return $pro + array(
			'category' => array( count( array_unique( array_column( $photos, 'category' ) ) ), 'setup', __( 'media categories', 'wbcom-demo-installer' ) ),
			'tag'      => array( count( array_unique( array_merge( ...array_column( $photos, 'tags' ) ) ) ), 'sample', __( 'media tags', 'wbcom-demo-installer' ) ),
			'media'    => array( count( $photos ), 'sample', __( 'photos', 'wbcom-demo-installer' ) ),
			'album'    => array( 3, 'sample', __( 'albums', 'wbcom-demo-installer' ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		return array_merge( self::batches( 'photos', count( $this->content()['photos'] ), self::PER_STEP ), array( 'albums' ), self::pro() ? array( 'compete', 'documents' ) : array() );
	}

	/**
	 * Container service.
	 *
	 * @param string $id Service id.
	 * @return object|null
	 */
	private function service( string $id ): ?object {
		try {
			$svc = \WPMediaVerse\Core\Plugin::container()->get( $id );
			return is_object( $svc ) ? $svc : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 * @throws \RuntimeException When the WPMediaVerse upload service is missing.
	 */
	public function run( string $step, Context $ctx ): void {
		if ( in_array( $step, array( 'albums', 'compete', 'documents' ), true ) ) {
			$this->$step( $ctx );
			return;
		}
		$offset = (int) substr( $step, 7 );
		$upload = $this->service( 'upload' );
		$repo   = $this->service( 'media_repository' );
		$favs   = $this->service( 'favorites' );
		if ( ! $upload ) {
			throw new \RuntimeException( 'MediaVerse upload service is not available.' );
		}
		$photos = $this->content()['photos'];
		$people = $ctx->people();
		$by_cat = (array) $ctx->get( $this->id(), 'by_category', array() );
		foreach ( array_slice( $photos, $offset, self::PER_STEP, true ) as $i => $p ) {
			$owner = $ctx->person( $p['owner'] );
			$tmp   = $ctx->temp_copy( 'photos/' . $p['file'] );
			if ( ! $tmp ) {
				continue;
			}
			// Terms first, so their ledger rows come before the photo's and are removed after it (newest first).
			$cat_id  = $this->ensure_term( $p['category'], 'mvs_category', $ctx, '', 'category' );
			$tag_ids = array_filter( array_map( fn( $tag ) => $this->ensure_term( $tag, 'mvs_tag', $ctx, '', 'tag', 'sample' ), $p['tags'] ) );
			$date    = $ctx->date( $i, count( $photos ), 55 );
			$was     = get_current_user_id();
			wp_set_current_user( $owner );
			Clock::set( $date );
			$id = $upload->handle(
				array(
					'name'     => $p['file'],
					'type'     => 'image/jpeg',
					'tmp_name' => $tmp,
					'size'     => (int) filesize( $tmp ),
					'error'    => 0,
				),
				$owner,
				array(
					'title'       => $p['title'],
					'description' => $p['desc'],
					'privacy'     => 'public',
					'status'      => 'publish',
					'created_at'  => $date,
				)
			);
			Clock::reset();
			wp_set_current_user( $was );
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			if ( is_wp_error( $id ) || (int) $id <= 0 ) {
				$ctx->warn( $this->id(), 'photo ' . $p['file'], is_wp_error( $id ) ? $id : 'upload failed' );
				continue;
			}
			$id = (int) $id;
			$ctx->record( $this->id(), 'media', $id, 'sample', array( 'owner' => $owner ) );
			// The same writes as MediaVerse's own upload (MediaController): terms plus the name copies its cards read.
			wp_set_object_terms( $id, array_values( $tag_ids ), 'mvs_tag' );
			if ( $cat_id ) {
				wp_set_object_terms( $id, array( $cat_id ), 'mvs_category' );
			}
			if ( $repo && method_exists( $repo, 'set' ) ) {
				$repo->set( $id, 'tags', wp_json_encode( $p['tags'] ) );
				$repo->set( $id, 'category', wp_json_encode( array( $p['category'] ) ) );
			}
			$by_cat[ $p['category'] ][] = array( $id, $owner );
			$this->engage( $id, $i, $owner, $people, $date, $ctx );
			if ( $favs && method_exists( $favs, 'toggle' ) ) {
				for ( $f = 0; $f < 1 + $i % 5; $f++ ) {
					$fan = $people[ ( $i + $f * 4 + 1 ) % count( $people ) ];
					if ( $fan !== $owner ) {
						$favs->toggle( $id, $fan );
					}
				}
			}
		}
		$ctx->set( $this->id(), 'by_category', $by_cat );
	}

	/**
	 * Reactions and a few comments from other sample people.
	 *
	 * @param int     $media_id Media.
	 * @param int     $i        Sequence.
	 * @param int     $owner    Owner (does not react to their own photo).
	 * @param int[]   $people   Sample people.
	 * @param string  $date     When the photo went up (UTC).
	 * @param Context $ctx      Context.
	 */
	private function engage( int $media_id, int $i, int $owner, array $people, string $date, Context $ctx ): void {
		$reactions = $this->service( 'reactions' );
		$comments  = $this->service( 'comments' );
		$types     = array( 'like', 'love', 'wow', 'like', 'love', 'haha' );
		$was       = get_current_user_id();
		$n         = count( $people );
		for ( $r = 0; $r < 2 + ( $i * 3 ) % 7; $r++ ) {
			$uid = $people[ ( $i + $r * 2 + 1 ) % $n ];
			if ( $uid !== $owner && $reactions && method_exists( $reactions, 'toggle' ) ) {
				wp_set_current_user( $uid );
				$reactions->toggle( $media_id, $uid, $types[ ( $i + $r ) % count( $types ) ] );
			}
		}
		$lines = array( 'The light in this is perfect.', 'Where was this taken?', 'Saving this for my moodboard.', 'Beautiful composition.', 'This made my day.' );
		for ( $c = 0; $c < $i % 3; $c++ ) {
			$uid = $people[ ( $i + $c * 5 + 3 ) % $n ];
			if ( $uid !== $owner && $comments && method_exists( $comments, 'add' ) ) {
				wp_set_current_user( $uid );
				$cid = $comments->add( $media_id, $uid, $lines[ ( $i + $c ) % count( $lines ) ] );
				if ( is_int( $cid ) && $cid ) {
					// Left a little after the photo went up, not at build time.
					$date = $ctx->after( $date, $i * 3 + $c );
					wp_update_comment(
						array(
							'comment_ID'       => $cid,
							// time-ok: WordPress stores this field in site time beside its _gmt column; the build works in UTC.
							'comment_date'     => get_date_from_gmt( $date ),
							'comment_date_gmt' => $date,
						)
					);
				}
			}
		}
		wp_set_current_user( $was );
	}

	/**
	 * Albums, one per subject, owned by the person with most photos in it.
	 *
	 * @param Context $ctx Context.
	 */
	private function albums( Context $ctx ): void {
		$albums = $this->service( 'albums' );
		if ( ! $albums || ! method_exists( $albums, 'create' ) || ! method_exists( $albums, 'add_items' ) ) {
			return;
		}
		$titles = array(
			'Nature'       => array( __( 'Places I keep going back to', 'wbcom-demo-installer' ), __( 'Landscapes from the last year of trips.', 'wbcom-demo-installer' ) ),
			'Architecture' => array( __( 'Lines and light', 'wbcom-demo-installer' ), __( 'Buildings, glass and the shapes cities make.', 'wbcom-demo-installer' ) ),
			'Food'         => array( __( 'Food we loved', 'wbcom-demo-installer' ), __( 'Dishes worth travelling for.', 'wbcom-demo-installer' ) ),
		);
		$k      = 0;
		foreach ( (array) $ctx->get( $this->id(), 'by_category', array() ) as $cat => $items ) {
			if ( empty( $titles[ $cat ] ) ) {
				continue;
			}
			// MediaVerse files only an owner's own media into their album (AlbumService::add_items), so the album
			// belongs to the person with most photos of the subject and holds just theirs.
			$counts = array_count_values( array_map( 'intval', array_column( $items, 1 ) ) );
			arsort( $counts );
			$owner = (int) array_key_first( $counts );
			$items = array_values( array_filter( $items, static fn( $it ) => (int) $it[1] === $owner ) );
			if ( count( $items ) < 2 ) {
				continue;
			}
			$was = get_current_user_id();
			wp_set_current_user( $owner );
			$album = $albums->create(
				$owner,
				array(
					'title'       => $titles[ $cat ][0],
					'description' => $titles[ $cat ][1],
					'privacy'     => 'public',
					'created_at'  => $ctx->date( 30 + 10 * $k++, 60, 60 ), // A different day for each album.
				)
			);
			if ( ! is_wp_error( $album ) && (int) $album > 0 ) {
				$albums->add_items( (int) $album, array_map( 'intval', array_column( $items, 0 ) ) );
				if ( method_exists( $albums, 'set_cover' ) ) {
					$albums->set_cover( (int) $album, (int) $items[0][0] );
				}
				$ctx->record( $this->id(), 'album', (int) $album );
			}
			wp_set_current_user( $was );
		}
	}

	/**
	 * WPMediaVerse Pro: an open photo challenge with entries, and a battle members are voting on.
	 *
	 * @param Context $ctx Context.
	 */
	private function compete( Context $ctx ): void {
		$c      = $this->content();
		$by_cat = (array) $ctx->get( $this->id(), 'by_category', array() );
		// One photo per person, as the challenge asks.
		$entries = static fn( string $cat ): array => array_column( (array) ( $by_cat[ $cat ] ?? array() ), 0, 1 );
		$people  = $ctx->people();

		$challenges = new \WPMediaVersePro\Challenges\ChallengeService();
		$id         = $challenges->create(
			$c['challenge'] + array(
				'start_date'      => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ),
				'end_date'        => gmdate( 'Y-m-d H:i:s', time() + 16 * DAY_IN_SECONDS ),
				'voting_end_date' => gmdate( 'Y-m-d H:i:s', time() + 23 * DAY_IN_SECONDS ),
				'cover_media_id'  => (int) current( $entries( $c['challenge']['category'] ) ),
			),
			get_current_user_id()
		);
		if ( is_wp_error( $id ) ) {
			$ctx->warn( $this->id(), 'challenge', $id );
		} else {
			$ctx->record( $this->id(), 'contest', $id );
			foreach ( $entries( $c['challenge']['category'] ) as $owner => $photo ) {
				$challenges->submit_entry( $id, (int) $owner, (int) $photo );
			}
		}

		$pair = array_slice( $entries( $c['battle']['category'] ), 0, 2, true );
		if ( count( $pair ) < 2 ) {
			return;
		}
		list( $one, $two ) = array_map( 'intval', array_keys( $pair ) );

		$battles = new \WPMediaVersePro\Battles\BattleService();
		$id      = $battles->create( $one, $two, $c['battle']['theme'] );
		if ( is_wp_error( $id ) ) {
			$ctx->warn( $this->id(), 'battle', $id );
			return;
		}
		$ctx->record( $this->id(), 'contest', $id );
		$battles->accept( $id, $two );
		$battles->submit_media( $id, $one, (int) $pair[ $one ] );
		$battles->submit_media( $id, $two, (int) $pair[ $two ] );
		foreach ( array_values( array_diff( $people, array( $one, $two ) ) ) as $k => $voter ) {
			if ( $k < 9 ) {
				$battles->vote( $id, $voter, $k % 3 ? $one : $two );
			}
		}
	}

	/**
	 * WPMediaVerse Pro: a few documents everyone can open, in the shared library.
	 *
	 * @param Context $ctx Context.
	 */
	private function documents( Context $ctx ): void {
		$ingest = new \WPMediaVersePro\Documents\DocumentIngestService();
		foreach ( (array) $this->content()['documents'] as $doc ) {
			$tmp = wp_tempnam( $doc['file'] );
			file_put_contents( $tmp, $doc['text'] . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temp file, as for the photos.
			$id = $ingest->handle(
				array(
					'name'     => $doc['file'],
					'tmp_name' => $tmp,
					'size'     => (int) filesize( $tmp ),
				),
				$ctx->person( $doc['owner'] ),
				array(
					'title'       => $doc['title'],
					'description' => $doc['desc'],
					'privacy'     => 'public',
				)
			);
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'document ' . $doc['file'], $id );
				continue;
			}
			$ctx->record( $this->id(), 'document', (int) $id );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $row Ledger row.
	 */
	public function settings_kept_with( object $row ): array {
		return 'contest' === $row->object_type ? array( 'mvs_competitions_enabled', 'mvs_challenges_enabled', 'mvs_battles_enabled', 'mvs_gamification_first_run_done' ) : array();
	}

	/**
	 * A challenge or battle one of the site's own members entered stays.
	 *
	 * @param object $row Ledger row.
	 * @param bool   $ask Only asking, for the list before a removal: change nothing.
	 */
	public function kept_for_owner( object $row, bool $ask = false ): string {
		if ( 'contest' !== $row->object_type || ! self::pro() ) {
			return parent::kept_for_owner( $row, $ask );
		}
		$battles = new \WPMediaVersePro\Battles\BattleService();
		foreach ( $battles->get_participant_ids( (int) $row->object_id ) as $id ) {
			if ( get_userdata( $id ) && ! get_user_meta( $id, People::FLAG, true ) ) {
				return (string) ( ( $battles->get( (int) $row->object_id ) ?? ( new \WPMediaVersePro\Challenges\ChallengeService() )->get( (int) $row->object_id ) )->title ?? __( 'a photo challenge', 'wbcom-demo-installer' ) );
			}
		}
		return '';
	}

	/**
	 * Remove one object.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		if ( 'album' === $row->object_type ) {
			return self::delete_post( $id );
		}
		if ( 'category' === $row->object_type || 'tag' === $row->object_type ) {
			return self::remove_unused_term( $id, (string) ( $row->meta['taxonomy'] ?? '' ) );
		}
		if ( 'contest' === $row->object_type ) {
			if ( ! self::pro() ) {
				return false; // WPMediaVerse Pro is off: it waits for it.
			}
			// Entries, votes and the competition itself, for a challenge too; the match row is ours to take (its delete leaves it).
			( new \WPMediaVersePro\Battles\BattleService() )->delete( $id );
			global $wpdb;
			$wpdb->delete( $wpdb->prefix . 'mvs_competition_matches', array( 'competition_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return true;
		}
		if ( 'media' === $row->object_type || 'document' === $row->object_type ) {
			$repo = $this->service( 'media_repository' );
			if ( ! $repo || ! method_exists( $repo, 'delete_cascade' ) ) {
				return false;
			}
			if ( method_exists( $repo, 'exists' ) && ! $repo->exists( $id ) ) {
				return true;
			}
			$repo->delete_cascade( $id );
			return ! method_exists( $repo, 'exists' ) || ! $repo->exists( $id );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		if ( ! class_exists( '\\WPMediaVerse\\Core\\SettingsHelper' ) ) {
			return array();
		}
		$page_url = static function ( string $key ): string {
			$id = (int) \WPMediaVerse\Core\SettingsHelper::get_page_id( $key );
			return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
		};
		$explore  = $page_url( 'explore' );
		if ( '' === $explore ) {
			return array();
		}
		$upload = $page_url( 'upload' );
		$mine   = $page_url( 'dashboard' );
		$t      = $this->content()['guide'];
		$admin  = static fn( string $slug ): string => admin_url( 'admin.php?page=' . $slug );
		return array(
			'name'       => $t['name'],
			'tab'        => $t['tab'],
			'roles'      => array(
				array(
					'key'    => 'creator',
					'user'   => People::user_id( '', 1 ),
					'label'  => $t['roles']['creator'][0],
					'points' => $t['roles']['creator'][1],
				),
			),
			'member'     => self::guide_steps(
				$t['member'],
				array(
					'explore' => $explore,
					'share'   => '' !== $upload ? $upload : $explore,
					'mine'    => '' !== $mine ? $mine : null,
				),
				array(
					'explore' => array(
						'public' => true,
						'as'     => 'creator',
					),
					'share'   => array(
						'as'        => 'creator',
						'highlight' => true,
					),
					'mine'    => array( 'as' => 'creator' ),
				)
			),
			'owner'      => self::guide_steps(
				$t['owner'],
				array(
					'media'    => $admin( 'mvs-media' ),
					'settings' => $admin( 'mvs-settings' ),
				)
			),
			'highlights' => self::guide_highlights( $t['highlights'] ),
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
	 * On a media site (no community platform in the demo): the hero, the photo count and links to browse and
	 * upload. With a community platform, media is part of the community and adds nothing here.
	 *
	 * @param Context $ctx See parent.
	 */
	public function home( Context $ctx ): array {
		if ( ! class_exists( '\WPMediaVerse\Core\SettingsHelper' ) || ! class_exists( '\WPMediaVerse\Core\Plugin' ) ) {
			return array();
		}
		$h      = (array) ( $this->content()['home'] ?? array() );
		$side   = $ctx->state->get( 'demo_id' ) && 'community' !== $ctx->state->get( 'lead' ); // A demo about another product: one row of photos.
		$page   = static function ( string $key ): string {
			$id = (int) \WPMediaVerse\Core\SettingsHelper::get_page_id( $key );
			return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
		};
		$links  = array_values( array_filter( array( '' !== $page( 'explore' ) ? array( (string) $h['browse'], $page( 'explore' ) ) : null, '' !== $page( 'upload' ) ? array( (string) $h['upload'], $page( 'upload' ) ) : null ) ) );
		$grid   = Blocks::has( 'mvs/media-grid' ) ? Blocks::dynamic(
			'mvs/media-grid',
			array(
				'perPage'        => $side ? 3 : 12, // Fills its rows at four across and at three on a phone.
				'columns'        => $side ? 3 : 4,
				'layout'         => 'grid',
				'showPagination' => false,
				'padding'        => array(
					'top'    => 0,
					'right'  => 0,
					'bottom' => 0,
					'left'   => 0,
				),
			)
		) : '';
		$stats  = array( array( (int) \WPMediaVerse\Core\Plugin::container()->get( 'media_repository' )->count_published(), __( 'photos shared', 'wbcom-demo-installer' ) ) );
		$photos = Blocks::head( (string) $h['latest'][0], (string) $h['latest'][1], (string) ( $links[0][0] ?? '' ), (string) ( $links[0][1] ?? '' ) ) . $grid;
		// With a community platform in the demo, media is one of its features: the community leads the page and
		// the photos are one of its sections.
		if ( array_filter( Registry::all(), static fn( Provider $p ): bool => $p->community() && $ctx->includes( $p->id() ) ) ) {
			return array(
				'stats'    => $stats,
				'sections' => array( $photos ),
			);
		}
		return array(
			'hero'     => array(
				'title'   => (string) $h['title'],
				'text'    => (string) $h['text'],
				'image'   => (string) $h['image'],
				'buttons' => $links,
				'closing' => (string) $h['closing'],
			),
			'stats'    => $stats,
			'sections' => array( $photos ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_items(): array {
		if ( ! class_exists( '\WPMediaVerse\Core\SettingsHelper' ) ) {
			return array();
		}
		$page = (int) \WPMediaVerse\Core\SettingsHelper::get_page_id( 'explore' );
		$docs = self::pro() ? (int) get_option( 'mvs_page_explore_documents' ) : 0;
		return $page && 'publish' === get_post_status( $page )
			? array(
				array(
					'title'   => __( 'Media', 'wbcom-demo-installer' ),
					'page_id' => $page,
				),
				...( self::pro() ? array(
					array(
						'title' => __( 'Compete', 'wbcom-demo-installer' ),
						'url'   => home_url( '/compete/' ), // WPMediaVerse Pro's hub is a route, not a page.
						'minor' => true,
					),
				) : array() ),
				...( $docs && 'publish' === get_post_status( $docs ) ? array(
					array(
						'title'   => __( 'Documents', 'wbcom-demo-installer' ),
						'page_id' => $docs,
						'minor'   => true,
					),
				) : array() ),
			)
			: array();
	}
}
