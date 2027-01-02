<?php
/**
 * BuddyNext: profiles, spaces, feed, polls, photos, albums, messages and the social graph.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Clock;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;
use WbcomDemo\Core\Snapshot;
use WbcomDemo\Core\State;

defined( 'ABSPATH' ) || exit;

/**
 * BuddyNext provider. Uses BuddyNext services only.
 */
final class BuddyNext extends Provider {

	private const POSTS_PER_STEP = 10;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'buddynext';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'BuddyNext';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'BUDDYNEXT_VERSION' ) && class_exists( '\BuddyNext\Feed\PostService' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'BUDDYNEXT_VERSION' ) ? (string) BUDDYNEXT_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '1.2.9'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'users';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 10;
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_names(): array {
		return array( 'spaces', 'name' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'BUDDYNEXTPRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		$plan = $this->plan(); // The same numbers as the Will create row, so the two never disagree.
		return sprintf(
			/* translators: 1: spaces, 2: posts */
			__( 'Profiles for everyone, %1$d spaces, %2$d posts with comments, replies, mentions and reactions, follows, polls and direct messages', 'wbcom-demo-installer' ),
			$plan['space'][0],
			$plan['post'][0]
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'buddynext_do_activation_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		// The wizard's own finish() sets this flag; the demo already made the pages and space categories it would.
		$width = Theme::content_width();
		return array(
			'buddynext_setup_complete'  => '1',
			'buddynext_setup_dismissed' => 1,
		) + ( $width && false === get_option( 'buddynext_container_width' ) ? array( // As wide as the theme's header, unless the owner chose a width.
			'buddynext_container_width'        => 'custom',
			'buddynext_container_width_custom' => $width,
		) : array() ) + ( has_filter( 'buddynext_demo_extras' ) ? array(
			// BuddyNext Pro's memberships are off until switched on; nobody can pay until the owner connects a payment account.
			'buddynext_features' => array( 'monetization' => true ),
		) : array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function reload_after_settings(): bool {
		return (bool) has_filter( 'buddynext_demo_extras' ); // Memberships load on the request after they are switched on.
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		$c     = $this->content();
		$media = self::media_ready(); // Without MediaVerse the media step skips photo posts, photos and albums.
		$plan  = array(
			'space_category' => array( count( array_diff_key( $c['categories'], $this->existing_categories() ) ), 'setup', __( 'space categories', 'wbcom-demo-installer' ) ),
			// The spaces directory lists top-level spaces until "Include sub-spaces": say both, so the counts add up.
			'space'          => array( count( $c['spaces'] ) + count( $c['subspaces'] ), 'setup', $c['subspaces'] ? __( 'spaces and sub-spaces', 'wbcom-demo-installer' ) : __( 'spaces', 'wbcom-demo-installer' ) ),
			// Own posts, links, photo posts, the polls and three shares; other products add their own feed posts.
			'post'           => array( count( $c['posts'] ) + count( $c['links'] ) + ( $media ? count( $c['photos'] ) : 0 ) + count( $this->polls() ) + 3, 'sample', __( 'feed posts, plus posts other products share to the feed', 'wbcom-demo-installer' ) ),
			'media'          => array( count( $c['photos'] ) + 6, 'sample', __( 'feed and album photos', 'wbcom-demo-installer' ) ), // Its own label: MediaVerse's photos are counted apart.
			'album'          => array( count( $c['albums'] ), 'sample', __( 'space albums', 'wbcom-demo-installer' ) ),
			'profile_images' => array( 20, 'sample', __( 'profile pictures', 'wbcom-demo-installer' ) ),
			'hashtag'        => array( count( array_filter( $this->hashtag_slugs() ) ), 'sample', __( 'hashtags', 'wbcom-demo-installer' ) ),
		);
		if ( has_filter( 'buddynext_demo_extras' ) ) {
			$plan['plan'] = array( 2, 'sample', __( 'membership plans', 'wbcom-demo-installer' ) );
		}
		return $media ? $plan : array_diff_key( $plan, array_flip( array( 'media', 'album' ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		$steps = array( 'profiles:0', 'profiles:10', 'spaces' );
		$n     = count( $this->content()['posts'] );
		for ( $i = 0; $i < $n; $i += self::POSTS_PER_STEP ) {
			$steps[] = 'posts:' . $i;
		}
		return array_merge( $steps, array( 'extras', 'media', 'social', 'hashtags' ), has_filter( 'buddynext_demo_extras' ) ? array( 'plans' ) : array() );
	}

	/**
	 * A sample photo's own feed post carries the photo's date, or its comments would be older than the post.
	 *
	 * @param mixed $data Post data about to be saved.
	 * @return mixed
	 */
	public static function date_photo_post( $data ) {
		if ( ! is_array( $data ) || 'photo' !== ( $data['type'] ?? '' ) || ! empty( $data['created_at'] ) ) {
			return $data;
		}
		$id = (int) current( (array) ( $data['media_ids'] ?? array() ) );
		if ( $id && Ledger::has( 'mediaverse', 'media', $id ) ) {
			$repo               = \BuddyNext\Media\MediaClient::repo();
			$data['created_at'] = $repo ? (string) $repo->get( $id, 'created_at' ) : '';
		}
		return $data;
	}

	/**
	 * Capture every feed post created during a build (ours and the ones other products' bridges make),
	 * and give bridged posts the date of the item that caused them.
	 *
	 * @param Context $ctx Context.
	 */
	public function boot( Context $ctx ): void {
		if ( State::BUILDING !== $ctx->state->get( 'status' ) || ! $this->available() || ! $ctx->includes( $this->id() ) ) {
			return;
		}
		add_filter(
			'buddynext_post_before_save',
			static function ( $data ) {
				if ( is_array( $data ) && empty( $data['created_at'] ) && Clock::now() ) {
					$data['created_at'] = Clock::now();
				}
				return $data;
			},
			5
		);
		add_action(
			'buddynext_post_created',
			function ( $post_id, $user_id ) use ( $ctx ) {
				$ctx->record( $this->id(), 'post', (int) $post_id, 'sample', array( 'author' => (int) $user_id ), Clock::parent() );
			},
			1,
			2
		);
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		list( $name, $arg ) = array_pad( explode( ':', $step, 2 ), 2, '0' );
		if ( null === $ctx->state->ref( $this->id(), 'new_tags' ) ) {
			// Decide which hashtags are new at the first BuddyNext step, before any feed post exists (and after an AI
			// pack rewrote the posts): BuddyNext indexes posts in background jobs, so by the hashtags step the tags would
			// already be on the site and look like the owner's.
			$ctx->state->ref_set( $this->id(), 'new_tags', array_keys( array_filter( $this->hashtag_slugs() ) ) );
		}
		match ( $name ) {
			'profiles' => $this->profiles( (int) $arg, $ctx ),
			'spaces'   => $this->spaces( $ctx ),
			'posts'    => $this->posts( (int) $arg, $ctx ),
			'extras'   => $this->extras( $ctx ),
			'plans'    => $this->plans( $ctx ),
			'media'    => $this->media( $ctx ),
			'social'   => $this->social( $ctx ),
			'hashtags' => $this->hashtags( $ctx ),
			'shares'   => $this->shares( $ctx ),
			default    => null,
		};
	}

	/**
	 * BuddyNext Pro's own sample plans, with sample people on them, for its pricing page.
	 *
	 * @param Context $ctx Context.
	 */
	private function plans( Context $ctx ): void {
		/** This filter is documented in BuddyNext, includes/Demo/DemoDataService.php */
		$made = (array) apply_filters( 'buddynext_demo_extras', array(), array(), $ctx->people() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyNext's own hook.
		foreach ( (array) ( $made['plans'] ?? array() ) as $id ) {
			// Each row carries the whole set: BuddyNext Pro frees a plan only once its sample members are off it.
			$ctx->record( $this->id(), 'plan', (int) $id, 'sample', $made );
		}
	}

	/**
	 * Whether a real person, not a sample one, has a membership plan.
	 *
	 * @param int $plan_id Plan.
	 */
	private static function real_holder( int $plan_id ): bool {
		$class = '\\BuddyNextPro\\Membership\\SubscriptionService';
		if ( ! class_exists( $class ) ) {
			return false;
		}
		$after = 0;
		do {
			$rows = ( new $class() )->access_holders_page( $plan_id, $after, 200 ); // Subscription => person.
			foreach ( $rows as $after => $user_id ) {
				if ( get_userdata( $user_id ) && ! get_user_meta( $user_id, People::FLAG, true ) ) {
					return true;
				}
			}
		} while ( $rows );
		return false;
	}

	/**
	 * Members share a few of each product's new items (the first, middle and newest) as link cards, a little after
	 * each went up, so the feed shows the courses, events, jobs or places the site is about.
	 *
	 * @param Context $ctx Context.
	 */
	private function shares( Context $ctx ): void {
		$lines  = (array) ( $this->content()['shares'] ?? array() );
		$people = $ctx->people();
		$seq    = 0;
		foreach ( \WbcomDemo\Core\Registry::all() as $id => $p ) {
			$type = $p->share_type();
			if ( '' === $type || empty( $lines[ $type ] ) || ! $people || ! $ctx->includes( $id ) ) {
				continue;
			}
			foreach ( $p->shareables( $ctx ) as $k => $item ) {
				// A member other than the author, as a recommendation reads.
				$member = (int) $people[ ( $seq * 5 + 3 ) % count( $people ) ];
				if ( $member === $item['author'] ) {
					$member = (int) $people[ ( $seq * 5 + 4 ) % count( $people ) ];
				}
				$res = \BuddyNext\Feed\IntegrationActivity::publish(
					$member,
					$lines[ $type ][ $k % count( $lines[ $type ] ) ],
					$item['url'],
					$item['title'],
					'link',
					wp_trim_words( wp_strip_all_tags( $item['excerpt'] ), 24 ),
					0,
					array( 'image' => $item['image'] ),
					$ctx->after( $item['date'], ++$seq )
				);
				if ( is_wp_error( $res ) ) {
					$ctx->warn( $this->id(), 'shared ' . $type, $res );
				}
			}
		}
	}

	/**
	 * Show the Birth Date field as an age, unless the owner already chose another short form. Remove everything puts it back.
	 */
	private static function show_age(): void {
		foreach ( ( new \BuddyNext\Profile\ProfileService() )->get_fields( true ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				if ( 'birth_date' === $field['field_key'] && 'date' === \BuddyNext\Profile\FieldType::date_display_mode( $field ) ) {
					Snapshot::write( 'bn_field_options:' . $field['id'], wp_json_encode( array( 'display' => 'age' ) + (array) $field['options'] ), true );
				}
			}
		}
	}

	/**
	 * Profiles, avatars and covers for ten people.
	 *
	 * @param int     $offset Offset.
	 * @param Context $ctx    Context.
	 */
	private function profiles( int $offset, Context $ctx ): void {
		$profiles = new \BuddyNext\Profile\ProfileService();
		$storage  = new \BuddyNext\Media\ImageStorageService();
		$avatars  = new \BuddyNext\Profile\AvatarService();
		$brief    = (array) $ctx->state->get( 'brief' );
		self::show_age(); // Before any birth date is saved, so the full date is never shown.
		foreach ( array_slice( $ctx->people(), $offset, 10 ) as $user_id ) {
			$p = $ctx->profile( $user_id );
			update_user_meta( $user_id, 'bn_headline', $p['headline'] );
			update_user_meta( $user_id, 'bn_onboarding_complete', '1' );
			update_user_meta( $user_id, 'buddynext_email_verified', '1' );
			$profiles->save_profile(
				$user_id,
				array(
					'headline'        => $p['headline'],
					'bio'             => People::bio( $p, $brief ),
					'location'        => People::place( $p, $brief ),
					'birth_date'      => $p['born'] ?? '',
					'work_title'      => $p['job'],
					'work_company'    => $this->content()['companies'][ $p['index'] % count( $this->content()['companies'] ) ],
					'work_location'   => People::place( $p, $brief ),
					'work_current'    => '1',
					'work_start_date' => gmdate( 'Y-m-d', strtotime( '-' . ( 1 + $p['index'] % 6 ) . ' years' ) ),
					'edu_institution' => $p['school'],
					'edu_degree'      => $p['degree'],
					'edu_field'       => $p['field'],
					'edu_end_year'    => (string) ( 2008 + $p['index'] % 14 ),
					'edu_current'     => '0',
					'skills'          => $p['skills'],
					'social_linkedin' => 'https://www.linkedin.com/in/' . str_replace( '.', '', $p['login'] ),
					'social_twitter'  => 0 === $p['index'] % 3 ? '' : 'https://x.com/' . str_replace( '.', '', $p['login'] ),
				)
			);
			$avatar = $storage->store( $ctx->media( $p['avatar'] ), 'avatar', 'user', $user_id );
			if ( is_wp_error( $avatar ) ) {
				$ctx->warn_photo( $this->id(), $p['avatar'], $avatar );
			} else {
				$avatars->save_avatar_url( $user_id, esc_url_raw( (string) $avatar ) );
			}
			$cover = $storage->store( $ctx->media( $p['cover'] ), 'cover', 'user', $user_id );
			if ( is_wp_error( $cover ) ) {
				$ctx->warn_photo( $this->id(), $p['cover'], $cover );
			} else {
				$avatars->save_cover_url( $user_id, (string) $cover );
			}
			if ( ! is_wp_error( $avatar ) || ! is_wp_error( $cover ) ) {
				$ctx->record( $this->id(), 'profile_images', $user_id );
			}
		}
	}

	/** BuddyNext icon of each sample Space category; without one they all show the same house. */
	private const CATEGORY_ICONS = array(
		'design'          => 'palette',
		'web-development' => 'code',
		'books'           => 'book-open',
		'running'         => 'activity',
		'startups'        => 'rocket',
		'photography'     => 'camera',
		'introductions'   => 'users',
		'announcements'   => 'megaphone',
		'general'         => 'message-circle',
	);

	/**
	 * Space categories, spaces, sub-spaces and memberships.
	 *
	 * @param Context $ctx Context.
	 */
	private function spaces( Context $ctx ): void {
		$c       = $this->content();
		$cats    = new \BuddyNext\Spaces\SpaceCategoryService();
		$spaces  = new \BuddyNext\Spaces\SpaceService();
		$members = new \BuddyNext\Spaces\SpaceMemberService();
		$storage = new \BuddyNext\Media\ImageStorageService();

		$cat_ids = $this->existing_categories();
		foreach ( $c['categories'] as $slug => $name ) {
			if ( isset( $cat_ids[ $slug ] ) ) {
				continue;
			}
			$id = $cats->create(
				array(
					'name'     => $name,
					'slug'     => $slug,
					'icon_svg' => isset( self::CATEGORY_ICONS[ $slug ] ) ? \BuddyNext\Core\IconService::render( self::CATEGORY_ICONS[ $slug ] ) : '',
				)
			);
			if ( ! is_wp_error( $id ) ) {
				$cat_ids[ $slug ] = (int) $id;
				$ctx->record( $this->id(), 'space_category', (int) $id, 'setup' );
			}
		}

		$by  = array();
		$all = array_merge( $c['spaces'], $c['subspaces'] );
		$new = (array) ( ( (array) $ctx->state->get( 'ai_maps' ) )[ $this->id() ] ?? array() ); // Names the AI wrote: the address follows the name.
		foreach ( $all as $i => $s ) {
			$slug  = Context::named_slug( $s['name'], $s['slug'], $new );
			$owner = isset( $s['owner'] ) ? $ctx->person( $s['owner'] ) : $ctx->person( $i + 3 );
			$data  = array(
				'name'        => $s['name'],
				'slug'        => $slug,
				'type'        => $s['type'],
				'description' => $s['desc'],
			);
			if ( ! empty( $s['category'] ) ) {
				$data['category_id'] = $cat_ids[ $s['category'] ] ?? 0;
			}
			if ( ! empty( $s['parent'] ) ) {
				if ( empty( $by[ $s['parent'] ] ) ) {
					continue;
				}
				$data['parent_id'] = $by[ $s['parent'] ];
			}
			// A space kept from an earlier demo is reused as is (not recorded, its look untouched);
			// this demo only adds members and posts to it. One with another name was made for another kind of site:
			// it stays as it is, and this demo makes its own.
			$kept = $spaces->get_by_slug( $slug );
			if ( $kept && $kept['name'] !== $s['name'] ) {
				$data['slug'] = Context::free_slug( $s['name'], array( $spaces, 'get_by_slug' ) );
				$kept         = null;
			}
			if ( $kept ) {
				$id               = (int) $kept['id'];
				$by[ $s['slug'] ] = $id;
				$this->join_members( $ctx, $members, $id, $i, (int) $kept['owner_id'], $s, count( $all ) );
				continue;
			}
			// Opened before its first posts, so "Created" on the space reads as part of the story.
			$data['created_at'] = $ctx->date( $i, count( $all ) + 4, 90 );
			Clock::set( $data['created_at'] );
			$id = $spaces->create( $owner, $data );
			if ( is_wp_error( $id ) ) {
				continue;
			}
			$id               = (int) $id;
			$by[ $s['slug'] ] = $id;
			$ctx->record( $this->id(), 'space', $id, 'setup', array( 'owner' => $owner ) );

			// A space shows its own photo (avatar and cover), never a sample person's face.
			$image  = $s['image'] ?? sprintf( 'covers/cover-%02d.jpg', ( ( $i + 3 ) % 8 ) + 1 );
			$avatar = $storage->store( $ctx->media( $image ), 'avatar', 'space', $id );
			$cover  = $storage->store( $ctx->media( $image ), 'cover', 'space', $id );
			if ( is_wp_error( $avatar ) || is_wp_error( $cover ) ) {
				$ctx->warn_photo( $this->id(), $image, is_wp_error( $avatar ) ? $avatar : $cover );
			}
			$spaces->update(
				$id,
				$owner,
				array_filter(
					array(
						'avatar_url'      => is_wp_error( $avatar ) ? '' : $storage->variation_url( 'avatar', 'space', $id, 'full' ),
						'cover_image_url' => is_wp_error( $cover ) ? '' : $storage->variation_url( 'cover', 'space', $id, 'full' ),
					)
				)
			);

			$this->join_members( $ctx, $members, $id, $i, $owner, $s, count( $all ) );
		}
		Clock::reset();
		$ctx->set( $this->id(), 'spaces', $by );

		$profiles = new \BuddyNext\Profile\ProfileService();
		foreach ( $ctx->people() as $uid ) {
			$ids = array();
			foreach ( (array) ( $ctx->profile( $uid )['topics'] ?? array() ) as $slug ) {
				if ( isset( $cat_ids[ $slug ] ) ) {
					$ids[] = $cat_ids[ $slug ];
				}
			}
			if ( $ids ) {
				$profiles->save_profile( $uid, array( 'interests' => $ids ) );
			}
		}
	}

	/**
	 * Ten feed posts with comments and reactions.
	 *
	 * @param int     $offset Offset.
	 * @param Context $ctx    Context.
	 */
	private function posts( int $offset, Context $ctx ): void {
		$c      = $this->content();
		$total  = count( $c['posts'] );
		$spaces = (array) $ctx->get( $this->id(), 'spaces', array() );
		$svc    = new \BuddyNext\Feed\PostService();
		foreach ( array_slice( $c['posts'], $offset, self::POSTS_PER_STEP, true ) as $i => $row ) {
			list( $who, $space, $text ) = $row;
			$author                     = $ctx->person( $who );
			$date                       = $ctx->date( $i, $total, 45 );
			$data                       = array(
				'type'       => 'text',
				'content'    => $this->mentions( $text, $ctx ),
				'created_at' => $date,
			);
			if ( $space && ! empty( $spaces[ $space ] ) ) {
				$data['space_id'] = (int) $spaces[ $space ];
				$this->ensure_member( (int) $spaces[ $space ], $author, $date );
			}
			$id = $svc->create( $author, $data );
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'post ' . $i, $id );
				continue;
			}
			$ctx->record( $this->id(), 'post', (int) $id, 'sample', array( 'author' => $author ) );
			$this->engage( (int) $id, $i, $date, $ctx );
		}
	}

	/**
	 * Authors join a space before posting in it, as a real member would.
	 *
	 * @param int    $space_id Space.
	 * @param int    $user_id  Author.
	 * @param string $date     Post date (they joined a little before).
	 */
	private function ensure_member( int $space_id, int $user_id, string $date ): void {
		$members = new \BuddyNext\Spaces\SpaceMemberService();
		if ( method_exists( $members, 'is_member' ) && $members->is_member( $space_id, $user_id ) ) {
			return;
		}
		$members->join( $space_id, $user_id, gmdate( 'Y-m-d H:i:s', strtotime( $date . ' UTC' ) - DAY_IN_SECONDS ) );
	}

	/**
	 * Comments and reactions on one post, varied so Top and Active sorts have something to rank.
	 *
	 * @param int     $post_id Post.
	 * @param int     $seq     Sequence.
	 * @param string  $date    Post date.
	 * @param Context $ctx     Context.
	 */
	private function engage( int $post_id, int $seq, string $date, Context $ctx ): void {
		$c         = $this->content();
		$people    = $ctx->people();
		$n         = count( $people );
		$comments  = new \BuddyNext\Comments\CommentService();
		$reactions = new \BuddyNext\Reactions\ReactionService();
		$emoji     = array( 'like', 'love', 'haha', 'wow', 'like', 'love' );
		$busy      = 0 === $seq % 4;
		$quiet     = 0 === $seq % 7;
		$cn        = $quiet ? 0 : ( $busy ? 4 : 1 + $seq % 2 );
		$rn        = $quiet ? 1 : ( $busy ? 9 : 2 + $seq % 4 );
		for ( $k = 0; $k < $cn; $k++ ) {
			$who = $people[ ( $seq + $k + 1 ) % $n ];
			$cid = $comments->create( $who, 'post', $post_id, $this->mentions( $c['comments'][ ( $seq + $k ) % count( $c['comments'] ) ], $ctx ), null, $ctx->after( $date, $seq + $k ) );
			// On busy posts the author answers the first comment, so threads read as a conversation.
			if ( 0 === $k && $busy && ! is_wp_error( $cid ) && ! empty( $c['replies'] ) && class_exists( '\BuddyNext\Profile\Handle' ) ) {
				$author = (int) ( ( new \BuddyNext\Feed\PostService() )->get( $post_id )['user_id'] ?? 0 );
				if ( $author && $author !== $who ) {
					$reply = sprintf( $c['replies'][ $seq % count( $c['replies'] ) ], '@' . \BuddyNext\Profile\Handle::current( $who ) );
					$comments->create( $author, 'post', $post_id, $reply, (int) $cid, $ctx->after( $date, $seq + $cn + 2 ) );
				}
			}
		}
		for ( $k = 0; $k < $rn; $k++ ) {
			$reactions->react( $people[ ( $seq + $k + 2 ) % $n ], 'post', $post_id, $emoji[ ( $seq + $k ) % count( $emoji ) ], $ctx->after( $date, $seq * 3 + $k ) );
		}
	}

	/**
	 * Poll, link posts and reshares.
	 *
	 * @param Context $ctx Context.
	 */
	private function extras( Context $ctx ): void {
		$c      = $this->content();
		$svc    = new \BuddyNext\Feed\PostService();
		$spaces = (array) $ctx->get( $this->id(), 'spaces', array() );

		foreach ( $this->polls() as $p => $poll ) {
			$author = $ctx->person( $poll['author'] );
			$date   = $ctx->date( 18 - $p * 6, 20, 20 );
			$id     = $svc->create(
				$author,
				array(
					'type'       => 'poll',
					'content'    => $this->mentions( $poll['question'], $ctx ),
					'options'    => $poll['options'],
					'created_at' => $date,
				)
			);
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'poll ' . $p, $id );
				continue;
			}
			$ctx->record( $this->id(), 'post', (int) $id, 'sample', array( 'author' => $author ) );
			$this->engage( (int) $id, 8 + $p, $date, $ctx );
			if ( class_exists( '\BuddyNext\Feed\PollService' ) ) {
				$polls   = new \BuddyNext\Feed\PollService();
				$options = array_column( $polls->results( (int) $id ), 'id' );
				foreach ( $ctx->people() as $k => $voter ) {
					// Uneven spread, a clear winner, a few people who did not vote.
					if ( $options && 0 !== ( $k + $p ) % 5 ) {
						$polls->vote( $voter, (int) $id, (int) $options[ array( 0, 1, 0, 2, 0, 3, 1 )[ ( $k + $p ) % 7 ] % count( $options ) ] );
					}
				}
			}
		}

		foreach ( $c['links'] as $i => $row ) {
			list( $who, $space, $text, $url ) = $row;
			$author                           = $ctx->person( $who );
			$date                             = $ctx->date( 5 + $i * 7, 20, 40 );
			$data                             = array(
				'type'       => 'link',
				'content'    => $text,
				'link_url'   => $url,
				'created_at' => $date,
			);
			if ( $space && ! empty( $spaces[ $space ] ) ) {
				$data['space_id'] = (int) $spaces[ $space ];
			}
			$id = $svc->create( $author, $data );
			if ( ! is_wp_error( $id ) ) {
				$ctx->record( $this->id(), 'post', (int) $id, 'sample', array( 'author' => $author ) );
				$this->engage( (int) $id, 20 + $i, $date, $ctx );
			}
		}

		if ( class_exists( '\BuddyNext\Feed\ShareService' ) ) {
			$share = new \BuddyNext\Feed\ShareService();
			$ids   = Ledger::ids( $this->id(), 'post' );
			foreach ( array( array( 3, 1, 'Worth a look, sharing with the group.' ), array( 6, 4, 'Resharing this, great thread.' ), array( 13, 9, '' ) ) as $k => $spec ) {
				if ( empty( $ids[ $spec[1] ] ) ) {
					continue;
				}
				$sharer = $ctx->person( $spec[0] );
				$sid    = $share->share( $sharer, $ids[ $spec[1] ], $spec[2], $ctx->date( 30 + $k * 4, 44, 45 ) );
				if ( is_wp_error( $sid ) ) {
					$ctx->warn( $this->id(), 'share', $sid );
				} else {
					$ctx->record( $this->id(), 'post', (int) $sid, 'sample', array( 'author' => $sharer ) );
				}
			}
		}
	}

	/**
	 * Whether BuddyNext can store media now (WPMediaVerse active): the media step and plan() both ask this.
	 */
	private static function media_ready(): bool {
		return class_exists( '\BuddyNext\Media\MediaClient' ) && \BuddyNext\Media\MediaClient::available();
	}

	/**
	 * Photo posts and space albums (needs WPMediaVerse).
	 *
	 * @param Context $ctx Context.
	 */
	private function media( Context $ctx ): void {
		if ( ! self::media_ready() ) {
			return;
		}
		$c        = $this->content();
		$uploader = \BuddyNext\Media\MediaClient::upload();
		if ( ! is_object( $uploader ) || ! method_exists( $uploader, 'handle' ) ) {
			return;
		}
		$svc    = new \BuddyNext\Feed\PostService();
		$spaces = (array) $ctx->get( $this->id(), 'spaces', array() );

		foreach ( $c['photos'] as $i => $row ) {
			list( $who, $space, $text, $img ) = $row;
			$author                           = $ctx->person( $who );
			$media_id                         = $this->upload( $uploader, $img, $author, $ctx );
			if ( ! $media_id ) {
				continue;
			}
			$date = $ctx->date( max( 0, 48 - $i * 9 ), 50, 40 ); // Newest first, so a photo is on the first screen of the feed.
			$data = array(
				'type'       => 'photo',
				'content'    => $text,
				'media_ids'  => array( $media_id ),
				'created_at' => $date,
			);
			if ( $space && ! empty( $spaces[ $space ] ) ) {
				$data['space_id'] = (int) $spaces[ $space ];
			}
			$id = $svc->create( $author, $data );
			if ( ! is_wp_error( $id ) ) {
				$ctx->record( $this->id(), 'post', (int) $id, 'sample', array( 'author' => $author ) );
				$this->engage( (int) $id, 30 + $i, $date, $ctx );
			}
		}

		$albums = \BuddyNext\Media\MediaClient::albums();
		if ( ! is_object( $albums ) || ! method_exists( $albums, 'create' ) || ! method_exists( $albums, 'add_items' ) ) {
			return;
		}
		$space_svc = new \BuddyNext\Spaces\SpaceService();
		foreach ( array_values( $c['albums'] ) as $k => $a ) {
			$space_id = (int) ( $spaces[ $a['space'] ] ?? 0 );
			if ( ! $space_id ) {
				continue;
			}
			$owner = (int) ( $space_svc->get( $space_id )['owner_id'] ?? 0 );
			$items = array();
			foreach ( $a['images'] as $img ) {
				$mid = $this->upload( $uploader, $img, $owner, $ctx );
				if ( $mid ) {
					$items[] = $mid;
				}
			}
			if ( ! $items ) {
				continue;
			}
			// Act as the owner so other plugins (points, activity) credit the sample person, not the admin.
			$was = get_current_user_id();
			wp_set_current_user( $owner );
			$album_id = $albums->create(
				$owner,
				array(
					'title'       => $a['title'],
					'description' => $a['desc'],
					'privacy'     => 'public',
					'created_at'  => $ctx->date( max( 0, 57 - 12 * $k ), 60, 60 ), // The newest on the first screen of the feed, the rest back-dated.
				)
			);
			if ( is_wp_error( $album_id ) || (int) $album_id <= 0 ) {
				wp_set_current_user( $was );
				continue;
			}
			$album_id = (int) $album_id;
			$albums->add_items( $album_id, $items );
			if ( method_exists( $albums, 'set_cover' ) ) {
				$albums->set_cover( $album_id, $items[0] );
			}
			update_space_meta( $space_id, 'mvs_media_tab', '1' );
			\BuddyNext\Media\Galleries::assign_album_to_space( $album_id, $space_id );
			wp_set_current_user( $was );
			$ctx->record( $this->id(), 'album', $album_id );
		}
	}

	/**
	 * Upload one media pack image through the WPMediaVerse upload path.
	 *
	 * @param object  $uploader Upload service.
	 * @param string  $img      Path under media/.
	 * @param int     $author   Owner.
	 * @param Context $ctx      Context.
	 */
	private function upload( object $uploader, string $img, int $author, Context $ctx ): int {
		$tmp = $ctx->temp_copy( $img );
		if ( ! $tmp ) {
			$ctx->warn_photo( $this->id(), $img );
			return 0;
		}
		$was = get_current_user_id();
		wp_set_current_user( $author );
		$id = $uploader->handle(
			array(
				'tmp_name' => $tmp,
				'name'     => basename( $img ),
				'type'     => 'image/png',
				'size'     => (int) filesize( $tmp ),
				'error'    => 0,
			),
			$author,
			array()
		);
		wp_set_current_user( $was );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		if ( is_wp_error( $id ) || (int) $id <= 0 ) {
			$ctx->warn_photo( $this->id(), $img, $id );
			return 0;
		}
		$ctx->record( $this->id(), 'media', (int) $id );
		return (int) $id;
	}

	/**
	 * Follows, connections, bookmarks and direct messages between sample people only.
	 *
	 * @param Context $ctx Context.
	 */
	private function social( Context $ctx ): void {
		$people  = $ctx->people();
		$n       = count( $people );
		$follows = new \BuddyNext\SocialGraph\FollowService();
		$conns   = new \BuddyNext\SocialGraph\ConnectionService();
		foreach ( $people as $i => $uid ) {
			foreach ( array( 1, 2, 5 ) as $k => $hop ) {
				$follows->follow( $uid, $people[ ( $i + $hop ) % $n ], $ctx->date( $i * 3 + $k, $n * 3, 60 ) );
			}
			$other = $people[ ( $i + 3 ) % $n ];
			if ( true === $conns->send_request( $uid, $other, '', $ctx->date( $i, $n, 50 ) ) ) {
				$conns->accept_request( $other, $uid );
			}
		}

		if ( class_exists( '\BuddyNext\Feed\BookmarkService' ) ) {
			$bookmarks = new \BuddyNext\Feed\BookmarkService();
			$posts     = Ledger::ids( $this->id(), 'post' );
			if ( $posts ) {
				foreach ( $people as $i => $uid ) {
					for ( $b = 0; $b < 3; $b++ ) {
						$bookmarks->bookmark( $uid, $posts[ ( $i * 2 + $b ) % count( $posts ) ] );
					}
				}
			}
		}

		$messaging = class_exists( '\BuddyNext\Media\MediaClient' ) ? \BuddyNext\Media\MediaClient::messaging() : null;
		if ( is_object( $messaging ) && method_exists( $messaging, 'find_or_create_conversation' ) && method_exists( $messaging, 'send_message' ) ) {
			foreach ( $this->content()['threads'] as $t ) {
				list( $a, $b, $messages ) = $t;
				$a                        = $ctx->person( $a );
				$b                        = $ctx->person( $b );
				$conv                     = $messaging->find_or_create_conversation( $a, $b );
				$cid                      = is_array( $conv ) ? (int) ( $conv['conversation_id'] ?? 0 ) : 0;
				if ( ! $cid ) {
					continue;
				}
				foreach ( $messages as $k => $body ) {
					$messaging->send_message( $cid, 0 === $k % 2 ? $a : $b, array( 'content' => $body ) );
				}
			}
		}
	}

	/**
	 * Index hashtags now (normally deferred to Action Scheduler) and record tags this build introduced.
	 *
	 * @param Context $ctx Context.
	 */
	private function hashtags( Context $ctx ): void {
		if ( ! function_exists( 'buddynext_feature_enabled' ) || ! buddynext_feature_enabled( 'hashtags' ) ) {
			return;
		}
		$svc     = new \BuddyNext\Hashtags\HashtagService();
		$indexer = new \BuddyNext\Hashtags\HashtagListener( $svc );
		foreach ( Ledger::ids( $this->id(), 'post' ) as $pid ) {
			$indexer->async_index_hashtags( 'post', (int) $pid, '' );
		}
		foreach ( (array) $ctx->state->ref( $this->id(), 'new_tags', array() ) as $slug ) {
			$slug = (string) $slug;
			$tag  = $svc->get_by_slug( $slug );
			if ( $tag && ! empty( $tag['id'] ) && ! Ledger::has( $this->id(), 'hashtag', (int) $tag['id'] ) ) {
				$ctx->record( $this->id(), 'hashtag', (int) $tag['id'], 'sample', array( 'slug' => $slug ) );
			}
		}
	}

	/**
	 * Hashtags in the sample posts, slug => true when the site does not have it yet.
	 *
	 * @return array<string,bool>
	 */
	private function hashtag_slugs(): array {
		if ( ! class_exists( '\BuddyNext\Hashtags\HashtagService' ) || ! function_exists( 'buddynext_feature_enabled' ) || ! buddynext_feature_enabled( 'hashtags' ) ) {
			return array();
		}
		$svc  = new \BuddyNext\Hashtags\HashtagService();
		$read = method_exists( $svc, 'extract' ) ? 'extract' : 'extract_from_text'; // extract() since BuddyNext 1.3.1.
		$tags = array();
		// Every text this provider posts (feed posts, link and photo captions, comments, replies): any of them may
		// carry a hashtag, also after an AI pack rewrote them.
		$content = $this->content();
		array_walk_recursive(
			$content,
			static function ( $text ) use ( $svc, $read, &$tags ): void {
				if ( is_string( $text ) && str_contains( $text, '#' ) ) {
					foreach ( $svc->$read( $text ) as $slug ) {
						$tags[ $slug ] = $tags[ $slug ] ?? null === $svc->get_by_slug( $slug );
					}
				}
			}
		);
		return $tags;
	}

	/**
	 * Polls from content; the 1.0 single 'poll' key is still read so a wbcom_demo_content filter written for it works.
	 *
	 * @return array<int,array{author:int,question:string,options:string[]}>
	 */
	private function polls(): array {
		$c = $this->content();
		return (array) ( $c['polls'] ?? ( isset( $c['poll'] ) ? array( $c['poll'] ) : array() ) );
	}

	/**
	 * Turn {@N} into a mention of sample person N, using their BuddyNext handle so the mention links and notifies.
	 *
	 * @param string  $text Text.
	 * @param Context $ctx  Context.
	 */
	private function mentions( string $text, Context $ctx ): string {
		return (string) preg_replace_callback(
			'/\{@(\d+)\}/',
			static function ( $m ) use ( $ctx ) {
				$uid = $ctx->person( (int) $m[1] );
				if ( ! $uid ) {
					return '';
				}
				return class_exists( '\BuddyNext\Profile\Handle' ) ? '@' . \BuddyNext\Profile\Handle::current( $uid ) : (string) get_the_author_meta( 'display_name', $uid );
			},
			$text
		);
	}

	/**
	 * Space category slugs already on the site (reused, not created).
	 *
	 * @return array<string,int>
	 */
	private function existing_categories(): array {
		$out = array();
		if ( class_exists( '\BuddyNext\Spaces\SpaceCategoryService' ) ) {
			foreach ( ( new \BuddyNext\Spaces\SpaceCategoryService() )->get_all() as $cat ) {
				$out[ (string) $cat['slug'] ] = (int) $cat['id'];
			}
		}
		return $out;
	}

	/**
	 * Remove one object.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		switch ( $row->object_type ) {
			case 'post':
				$svc = new \BuddyNext\Feed\PostService();
				if ( ! $svc->get( $id ) ) {
					return true;
				}
				$author = (int) ( $row->meta['author'] ?? 0 );
				$result = $svc->delete( $id, $author > 0 ? $author : get_current_user_id() );
				return ! is_wp_error( $result ) || ! $svc->get( $id );
			case 'media':
				$repo = \BuddyNext\Media\MediaClient::available() ? \BuddyNext\Media\MediaClient::repo() : null;
				if ( ! is_object( $repo ) || ! method_exists( $repo, 'delete_cascade' ) ) {
					return false; // MediaVerse is off: the media waits for it.
				}
				$repo->delete_cascade( $id );
				return ! method_exists( $repo, 'exists' ) || ! $repo->exists( $id );
			case 'album':
				return 'mvs_album' !== get_post_type( $id ) || self::delete_post( $id );
			case 'space':
				$svc   = new \BuddyNext\Spaces\SpaceService();
				$space = $svc->get( $id );
				if ( ! $space ) {
					return true;
				}
				$storage = new \BuddyNext\Media\ImageStorageService();
				$storage->delete( 'avatar', 'space', $id );
				$storage->delete( 'cover', 'space', $id );
				$result = $svc->delete( $id, (int) $space['owner_id'] );
				return ! is_wp_error( $result );
			case 'space_category':
				$result = ( new \BuddyNext\Spaces\SpaceCategoryService() )->delete( $id );
				return ! is_wp_error( $result );
			case 'profile_images':
				$storage = new \BuddyNext\Media\ImageStorageService();
				$storage->delete( 'avatar', 'user', $id );
				$storage->delete( 'cover', 'user', $id );
				return true;
			case 'plan':
				if ( ! has_action( 'buddynext_demo_remove' ) ) {
					return false; // BuddyNext Pro is off: the plan waits for it.
				}
				/** This action is documented in BuddyNext, includes/Demo/DemoDataService.php */
				do_action( 'buddynext_demo_remove', $row->meta ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyNext's own hook.
				return ! ( new \BuddyNextPro\Membership\MembershipTierService() )->get_tier( $id );
			case 'hashtag':
				return $this->remove_hashtag( $id, (string) ( $row->meta['slug'] ?? '' ) );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function late_types(): array {
		return array( 'hashtag' );
	}

	/**
	 * Sample people join a space (none for a secret one).
	 *
	 * @param Context              $ctx     Context.
	 * @param object               $members BuddyNext SpaceMemberService.
	 * @param int                  $id      Space id.
	 * @param int                  $i       Space index.
	 * @param int                  $owner   Owner, skipped.
	 * @param array<string, mixed> $s       Space content.
	 * @param int                  $total   Number of spaces.
	 */
	private function join_members( Context $ctx, object $members, int $id, int $i, int $owner, array $s, int $total ): void {
		if ( 'secret' === $s['type'] ) {
			return;
		}
		$people = $ctx->people();
		$n      = count( $people );
		$want   = (int) ( $s['members'] ?? (int) ( $n / 3 ) );
		$joined = 0;
		for ( $k = 0; $k < $n && $joined < $want; $k++ ) {
			$uid = $people[ ( $i + $k ) % $n ];
			if ( $uid === $owner ) {
				continue;
			}
			$members->join( $id, $uid, $ctx->date( $i + $k, $n + $total, 80 ) );
			++$joined;
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $row Ledger row.
	 */
	public function settings_kept_with( object $row ): array {
		return 'plan' === $row->object_type ? array( 'buddynext_features' ) : array();
	}

	/**
	 * A space one of the site's own members posted in or made an album in, a category a kept space uses, or a plan a member is on.
	 *
	 * @param object $row Ledger row.
	 * @param bool   $ask Only asking, for the list before a removal: change nothing.
	 */
	public function kept_for_owner( object $row, bool $ask = false ): string {
		$id = (int) $row->object_id;
		if ( 'plan' === $row->object_type ) {
			$tiers = '\\BuddyNextPro\\Membership\\MembershipTierService';
			return self::real_holder( $id ) ? (string) ( ( new $tiers() )->get_tier( $id )['name'] ?? '' ) : '';
		}
		if ( 'space_category' === $row->object_type ) {
			$svc    = new \BuddyNext\Spaces\SpaceCategoryService();
			$spaces = new \BuddyNext\Spaces\SpaceService();
			$going  = 0;
			foreach ( $ask ? Ledger::rows_of( $this->id(), 'space' ) : array() as $space ) {
				if ( (int) ( $spaces->get( (int) $space->object_id )['category_id'] ?? 0 ) === $id && '' === $this->kept_for_owner( $space, true ) ) {
					++$going;
				}
			}
			return $svc->count_spaces_using( $id ) > $going ? (string) ( $svc->get_by_id( $id )['name'] ?? '' ) : '';
		}
		$space = 'space' === $row->object_type ? ( new \BuddyNext\Spaces\SpaceService() )->get( $id ) : null;
		if ( ! $space ) {
			return '';
		}
		global $wpdb;
		// BuddyNext has no count of a space's posts by author; the sample people's own posts are gone by now or go with them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$used = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i p LEFT JOIN %i m ON m.user_id = p.user_id AND m.meta_key = %s WHERE p.space_id = %d AND m.umeta_id IS NULL LIMIT 1', $wpdb->prefix . 'bn_posts', $wpdb->usermeta, People::FLAG, $id ) );
		foreach ( $used ? array() : get_posts(
			array(
				'post_type'      => 'mvs_album',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'meta_key'       => \BuddyNext\Media\Galleries::SPACE_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		) as $album ) {
			$used = $used || ! get_user_meta( (int) $album->post_author, People::FLAG, true );
		}
		return $used ? (string) $space['name'] : '';
	}

	/**
	 * Kept spaces get the site owner as owner before their sample owners are removed.
	 *
	 * @param string[] $kept     Kept keys.
	 * @param int      $owner_id Site owner.
	 */
	public function handover( array $kept, int $owner_id ): void {
		if ( ! in_array( 'buddynext:space', $kept, true ) ) {
			return;
		}
		$svc = new \BuddyNext\Spaces\SpaceService();
		foreach ( Ledger::ids( $this->id(), 'space' ) as $space_id ) {
			$space = $svc->get( $space_id );
			if ( $space && (int) $space['owner_id'] !== $owner_id && get_user_meta( (int) $space['owner_id'], People::FLAG, true ) ) {
				$svc->assign_owner( $space_id, $owner_id, $owner_id );
			}
		}
	}

	/**
	 * Remove a hashtag this build introduced, only when nothing uses or follows it.
	 *
	 * BuddyNext has no public delete for a hashtag registry row yet (card filed), so this deletes
	 * exactly this id and nothing else.
	 *
	 * @param int    $id   Hashtag id.
	 * @param string $slug Slug.
	 */
	private function remove_hashtag( int $id, string $slug ): bool {
		wp_cache_delete( 'hashtag_' . $slug, 'buddynext_hashtags' );
		$svc = new \BuddyNext\Hashtags\HashtagService();
		$svc->recount( array( $id ) );
		wp_cache_delete( 'hashtag_' . $slug, 'buddynext_hashtags' );
		$tag = $slug ? $svc->get_by_slug( $slug ) : null;
		if ( ! $tag || (int) $tag['id'] !== $id ) {
			return true;
		}
		if ( (int) ( $tag['post_count'] ?? 0 ) > 0 || (int) ( $tag['follower_count'] ?? 0 ) > 0 ) {
			return true; // Real members use it now: it stays.
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'bn_hashtags', array( 'id' => $id ), array( '%d' ) );
		wp_cache_delete( 'hashtag_' . $slug, 'buddynext_hashtags' );
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		$page = static function ( string $key ): string {
			$id = (int) get_option( 'buddynext_page_' . $key );
			return $id ? (string) get_permalink( $id ) : '';
		};
		if ( '' === $page( 'activity' ) ) {
			return array();
		}
		$t      = $this->content()['guide'];
		$member = People::user_id( '', 0 );
		$admin  = static fn( string $slug ): string => admin_url( 'admin.php?page=' . $slug );
		$links  = array();
		foreach ( array_keys( $t['member'] ) as $key ) {
			$links[ $key ] = '' !== $page( $key ) ? $page( $key ) : null;
		}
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
				$links,
				array(
					'activity'      => array(
						'public'    => true,
						'as'        => 'member',
						'highlight' => true,
					),
					'spaces'        => array(
						'public' => true,
						'as'     => 'member',
					),
					'people'        => array(
						'public' => true,
						'as'     => 'member',
					),
					'messages'      => array( 'as' => 'member' ),
					'notifications' => array( 'as' => 'member' ),
				)
			),
			'owner'        => self::guide_steps(
				$t['owner'],
				array(
					'start'      => $admin( 'buddynext' ),
					'members'    => $admin( 'buddynext-members' ),
					'spaces'     => $admin( 'buddynext-spaces' ),
					'moderation' => $admin( 'buddynext-moderation' ),
				)
			),
			'highlights'   => self::guide_highlights( $t['highlights'] ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function community(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_skip_keys(): array {
		return array( 'people_for' ); // Lines for a site the AI did not write, by starting point.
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
	 * The members and spaces part of the designed home page; its hero is used only on a community-only site.
	 *
	 * @param Context $ctx See parent.
	 */
	public function home( Context $ctx ): array {
		if ( ! function_exists( 'buddynext_member_url' ) || ! class_exists( '\BuddyNext\Spaces\SpaceService' ) ) {
			return array();
		}
		$h    = (array) ( $this->content()['home'] ?? array() );
		$pick = array(
			'source' => 'popular',
			'count'  => 3,
		);
		$line = $ctx->any_subject_line( $this->id(), (array) ( $h['people_for'] ?? array() ) );
		if ( '' !== $line ) {
			$h['people'][1] = $line;
			$ids            = array_values( array_map( 'intval', array_intersect_key( (array) $ctx->get( $this->id(), 'spaces' ), array_flip( $h['neutral'] ) ) ) );
			$pick           = 3 === count( $ids ) ? array(
				'source'   => 'picked',
				'spaceIds' => $ids,
				'count'    => 3,
			) : $pick;
		}
		$page = static function ( string $key ): string {
			$id = (int) get_option( 'buddynext_page_' . $key );
			return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
		};
		// Section data: people (name, profile, photo), the busiest spaces and the links under them.
		$people = array();
		foreach ( array_slice( $ctx->people(), 0, 8 ) as $id ) {
			$people[] = array( (string) ( $ctx->profile( $id )['name'] ?? get_the_author_meta( 'display_name', $id ) ), buddynext_member_url( $id ), buddynext_user_avatar_url( $id, 192 ) );
		}
		$svc     = new \BuddyNext\Spaces\SpaceService();
		$spaces  = $svc->list_spaces_with_total(
			array(
				'per_page' => 3,
				'orderby'  => 'member_count',
				'viewer'   => 0,
			)
		);
		$buttons = array_values(
			array_filter(
				array(
					'' !== $page( 'activity' ) ? array( (string) $h['join'], $page( 'activity' ) ) : null,
					'' !== $page( 'spaces' ) ? array( (string) $h['spaces'], $page( 'spaces' ) ) : null,
				)
			)
		);

		$more    = array();
		$own     = array();
		$heading = Blocks::head( (string) $h['people'][0], (string) $h['people'][1], '' !== $page( 'people' ) ? (string) $h['all_members'] : '', $page( 'people' ) );
		$section = $heading;
		if ( Blocks::has( 'buddynext/members-showcase' ) ) {
			// BuddyNext's own blocks: live, server-rendered, edited in the block editor like any block.
			$sampled  = \WbcomDemo\Ai\Pack::sampled( $this->id() ); // Posts the AI did not finish are about another subject: members only.
			$members  = Blocks::dynamic(
				'buddynext/members-showcase',
				array(
					// The sample people with their portraits, by id: other products' demos add members of their own
					// (students, instructors) who would otherwise be the newest.
					'source'  => 'picked',
					'userIds' => array_slice( array_map( 'intval', $ctx->people() ), 0, $sampled ? 8 : 6 ),
					'count'   => $sampled ? 8 : 6, // Full rows of four, or beside the feed.
					'layout'  => $sampled ? 'grid' : 'list',
				)
			);
			$section .= $sampled ? $members : Blocks::split(
				$members,
				Blocks::dynamic(
					'buddynext/community-activity',
					array(
						'count'         => 4,
						'show'          => 'posts', // What members wrote; album and event cards read as one-line notices.
						'showSpaceName' => true,
					)
				)
			);
			$more[]   = Blocks::head( (string) $h['popular'], (string) $h['popular_text'], '' !== $page( 'spaces' ) ? (string) $h['spaces'] : '', $page( 'spaces' ) ) . Blocks::dynamic(
				'buddynext/spaces-showcase',
				$pick + array( 'layout' => 'grid' ) // Three across at the page's 1140px width, one row.
			);
			$own      = $this->opening( $ctx, $h, $buttons, $heading, $section, $more[0] );
			if ( ! $sampled ) {
				// Without an opening of its own the community is one section: who is in it, what they say and where.
				$faces = self::faces( $ctx, count( $ctx->people() ) >= 8 ? 4 : 0 ); // The first four open services sites as sellers.
				$talk  = Blocks::dynamic(
					'buddynext/community-activity',
					array(
						'count'         => 3,
						'show'          => 'posts',
						'showSpaceName' => true,
					)
				);
				$where = Blocks::dynamic(
					'buddynext/spaces-showcase',
					$pick + array( 'layout' => 'list' )
				);
				$more  = array();
				// The sample posts are about design and code: on a site about something else, the groups alone.
				$section = $heading . $faces . ( '' !== $line ? Blocks::dynamic( 'buddynext/spaces-showcase', $pick + array( 'layout' => 'grid' ) ) : Blocks::split( $talk, $where, 58 ) );
			}
		} else {
			$section .= Blocks::people( $people );
			$cards    = array();
			foreach ( (array) $spaces['items'] as $s ) {
				$url     = \BuddyNext\Core\PageRouter::space_url( (int) $s['id'] );
				$cards[] = Blocks::link_heading( (string) $s['name'], $url, 3 ) . Blocks::paragraph( wp_strip_all_tags( (string) $s['description'] ) ) . Blocks::button( (string) $h['enter'], $url );
			}
			if ( $cards ) {
				$section .= Blocks::heading( (string) $h['popular'], 3 ) . Blocks::columns( $cards );
			}
		}
		if ( $buttons && ! Blocks::has( 'buddynext/members-showcase' ) ) {
			$section .= Blocks::buttons( $buttons ); // The blocks carry their own links; the hero and closing carry these.
		}
		return array(
			'hero'     => array(
				'title'   => (string) $h['title'],
				'text'    => (string) $h['text'],
				'image'   => (string) $h['image'],
				'buttons' => $buttons,
				'closing' => (string) $h['closing'],
			),
			'stats'    => array(
				// The numbers a visitor sees on the members and spaces directories.
				array( ( new \BuddyNext\Profile\MemberDirectoryService() )->directory_total( 0 ), __( 'members', 'wbcom-demo-installer' ) ),
				array( method_exists( $svc, 'directory_total' ) ? $svc->directory_total( 0 ) : (int) $spaces['total'], __( 'spaces', 'wbcom-demo-installer' ) ),
			),
			'sections' => array_merge( array( $section ), $more ),
			'lead'     => $own,
		);
	}

	/**
	 * Four members, four across: BuddyNext's full member card, where the whole headline shows.
	 *
	 * @param Context $ctx  Build context.
	 * @param int     $from The first of them.
	 */
	private static function faces( Context $ctx, int $from = 0 ): string {
		return Blocks::columns(
			array_map(
				static fn( int $id ): string => Blocks::dynamic(
					'buddynext/member-card',
					array(
						'userId' => $id,
						'size'   => 'full',
					)
				),
				array_slice( array_map( 'intval', array_values( $ctx->people() ) ), $from, 4 )
			)
		);
	}

	/**
	 * A community opens with what is going on in it, not with a photo. The community demos differ only in theme and products, so
	 * each opens with another part of the community: its posts, its spaces, its members, or members beside posts.
	 *
	 * @param Context             $ctx     Build context.
	 * @param array<string,mixed> $h       Home page texts.
	 * @param array<int,string[]> $buttons Label and URL pairs.
	 * @param string              $heading Heading of the members section.
	 * @param string              $people  The members section.
	 * @param string              $spaces  The spaces section.
	 * @return array{opening:string,sections:string[]}
	 */
	private function opening( Context $ctx, array $h, array $buttons, string $heading, string $people, string $spaces ): array {
		$words = Blocks::intro( (string) $h['title'], (string) $h['text'] ) . ( $buttons ? Blocks::buttons( $buttons ) : '' );
		$ids   = array_map( 'intval', array_values( $ctx->people() ) );
		$cards = self::faces( $ctx );
		$posts = static fn( int $count ): string => Blocks::dynamic(
			'buddynext/community-activity',
			array(
				'count'         => $count,
				'show'          => 'posts',
				'showSpaceName' => true,
			)
		);
		switch ( (string) $ctx->state->get( 'demo_id' ) ) {
			case 'reign-buddynext':
				return array(
					'opening'  => $words . Blocks::dynamic(
						'buddynext/spaces-showcase',
						array(
							'source' => 'popular',
							'count'  => 3,
							'layout' => 'grid',
						)
					),
					'sections' => array( $people ),
				);
			case 'buddyx-buddynext':
				return array(
					'opening'  => $words . $cards,
					'sections' => array( $spaces, Blocks::head( (string) $h['now'][0], (string) $h['now'][1] ) . $posts( 4 ) ),
				);
			case 'buddyxpro-buddynext':
				return array(
					'opening'  => $words . Blocks::split(
						$posts( 3 ),
						Blocks::dynamic(
							'buddynext/members-showcase',
							array(
								'source'  => 'picked',
								'userIds' => array_slice( $ids, 0, 4 ),
								'count'   => 4,
								'layout'  => 'list',
							)
						),
						55
					),
					'sections' => array( $spaces ),
				);
			default:
				if ( \WbcomDemo\Ai\Pack::sampled( $this->id() ) ) { // No posts about another subject: see home().
					return array(
						'opening'  => $words . $cards,
						'sections' => array( $spaces ),
					);
				}
				return array(
					'opening'  => Blocks::split( $words, $posts( 3 ), 50, true ),
					'sections' => array( $spaces, $heading . $cards ),
				);
		}
	}

	/**
	 * Pages for the menu.
	 */
	public function menu_items(): array {
		$links = self::page_links(
			array(
				'buddynext_page_activity' => __( 'Activity', 'wbcom-demo-installer' ),
				'buddynext_page_people'   => __( 'Members', 'wbcom-demo-installer' ),
				'buddynext_page_spaces'   => __( 'Spaces', 'wbcom-demo-installer' ),
			)
		);
		if ( has_filter( 'buddynext_demo_extras' ) ) {
			foreach ( self::page_links( array( 'buddynext_pro_page_membership' => __( 'Membership', 'wbcom-demo-installer' ) ) ) as $link ) {
				$links[] = $link + array( 'minor' => true );
			}
		}
		return $links;
	}

	/**
	 * {@inheritDoc}
	 */
	public function member_items(): array {
		return self::page_links(
			array(
				'buddynext_page_messages'      => __( 'Messages', 'wbcom-demo-installer' ),
				'buddynext_page_notifications' => __( 'Notifications', 'wbcom-demo-installer' ),
			)
		);
	}

	/**
	 * Menu links to BuddyNext's published pages.
	 *
	 * @param array<string,string> $pages Page option => link text.
	 * @return array<int,array{title:string,page_id:int}>
	 */
	private static function page_links( array $pages ): array {
		$items = array();
		foreach ( $pages as $option => $title ) {
			$page = (int) get_option( $option );
			if ( $page && 'publish' === get_post_status( $page ) ) {
				$items[] = array(
					'title'   => $title,
					'page_id' => $page,
				);
			}
		}
		return $items;
	}

	/**
	 * {@inheritDoc}
	 */
	public function front_page(): int {
		$page = (int) get_option( 'buddynext_page_activity' );
		return $page && 'publish' === get_post_status( $page ) ? $page : 0;
	}
}
