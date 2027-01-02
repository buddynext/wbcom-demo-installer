<?php
/**
 * Jetonomy: forum categories, spaces, discussions, replies, accepted answers, votes and ideas.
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
 * Jetonomy provider. Uses Jetonomy models only.
 */
final class Jetonomy extends Provider {

	private const TOPICS_PER_STEP = 5;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'jetonomy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Jetonomy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'JETONOMY_VERSION' ) && class_exists( '\Jetonomy\Models\Post' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'JETONOMY_VERSION' ) ? (string) JETONOMY_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '2.0.7'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'forum';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 30;
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_names(): array {
		return array( 'spaces', 'title' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'JETONOMY_PRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		$c      = $this->content();
		$spaces = array_sum( array_map( static fn( $cat ) => count( $cat['spaces'] ), $c['categories'] ) );
		return sprintf(
			/* translators: 1: categories, 2: spaces, 3: discussions */
			__( '%1$d forum categories, %2$d forum spaces, %3$d discussions with replies, accepted answers, votes and ideas', 'wbcom-demo-installer' ),
			count( $c['categories'] ),
			$spaces,
			count( $c['topics'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'jetonomy_activation_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		$settings = array( 'jetonomy_setup_complete' => true );
		if ( has_filter( 'jetonomy_demo_seed_extra' ) ) {
			// Jetonomy Pro starts with these off: its content would be there and never show.
			$settings['jetonomy_pro_extensions'] = self::missing_from( 'jetonomy_pro_extensions', array( 'custom-badges', 'polls', 'reactions' ) );
		}
		// Our themes have their own space around the forum: with Jetonomy's as well it is narrower than the header.
		// Before Jetonomy 2.2.3 None also took the theme's space away.
		$saved = get_option( 'jetonomy_settings', array() );
		if ( defined( 'JETONOMY_VERSION' ) && version_compare( JETONOMY_VERSION, '2.2.3', '>=' ) && Theme::content_width() && 'theme' === ( is_array( $saved ) ? $saved['padding_preset'] ?? 'theme' : 'theme' ) ) {
			$settings['jetonomy_settings'] = array( 'padding_preset' => 'none' );
			if ( 'theme' === ( is_array( $saved ) ? $saved['container_width'] ?? 'theme' : 'theme' ) ) {
				$settings['jetonomy_settings'] += array(
					'container_width'        => 'custom',
					'container_width_custom' => Theme::content_width(),
				);
			}
		}
		return $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function reload_after_settings(): bool {
		return (bool) has_filter( 'jetonomy_demo_seed_extra' ); // An extension loads on the request after it is switched on.
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		$c      = $this->content();
		$spaces = array_sum( array_map( static fn( $cat ) => count( $cat['spaces'] ), $c['categories'] ) );
		return array(
			'category' => array( count( $c['categories'] ), 'setup', __( 'forum categories', 'wbcom-demo-installer' ) ),
			'space'    => array( $spaces, 'setup', __( 'forum spaces', 'wbcom-demo-installer' ) ),
			'tag'      => array( count( $c['tags'] ), 'setup', __( 'forum tags', 'wbcom-demo-installer' ) ),
			'post'     => array( count( $c['topics'] ), 'sample', __( 'discussions', 'wbcom-demo-installer' ) ),
		) + ( has_filter( 'jetonomy_demo_seed_extra' ) ? array( 'extras' => array( 1, 'sample', __( 'set of forum reactions, badges and polls', 'wbcom-demo-installer' ) ) ) : array() );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		$steps = array( 'structure' );
		for ( $i = 0, $n = count( $this->content()['topics'] ); $i < $n; $i += self::TOPICS_PER_STEP ) {
			$steps[] = 'topics:' . $i;
		}
		$steps[] = 'votes';
		if ( has_filter( 'jetonomy_demo_seed_extra' ) ) {
			$steps[] = 'extras';
		}
		return $steps;
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		list( $name, $arg ) = array_pad( explode( ':', $step, 2 ), 2, '0' );
		match ( $name ) {
			'structure' => $this->structure( $ctx ),
			'topics'    => $this->topics( (int) $arg, $ctx ),
			'votes'     => $this->votes( $ctx ),
			'extras'    => $this->extras( $ctx ),
			default     => null,
		};
	}

	/**
	 * Categories, spaces, memberships and tags.
	 *
	 * @param Context $ctx Context.
	 */
	private function structure( Context $ctx ): void {
		$c      = $this->content();
		$people = $ctx->people();
		$mods   = $ctx->people( 'moderator' );
		$spaces = array();
		$new    = (array) ( ( (array) $ctx->state->get( 'ai_maps' ) )[ $this->id() ] ?? array() ); // Names the AI wrote: the address follows the name.
		foreach ( $c['categories'] as $cat ) {
			$cat['slug'] = Context::named_slug( $cat['name'], $cat['slug'], $new );
			// A category or space kept from an earlier demo (Start my real site) is reused as the
			// container. It is not recorded, so a later Finish removes only this demo's content in it. One with
			// another name was made for another kind of site: it stays as it is, and this demo makes its own.
			$found = \Jetonomy\Models\Category::find_by_slug( $cat['slug'] );
			if ( $found && $found->name !== $cat['name'] ) {
				$cat['slug'] = Context::free_slug( $cat['name'], array( \Jetonomy\Models\Category::class, 'find_by_slug' ) );
				$found       = null;
			}
			$cat_id = $found ? (int) $found->id : \Jetonomy\Models\Category::create(
				array(
					'name'        => $cat['name'],
					'slug'        => $cat['slug'],
					'description' => $cat['desc'],
					'visibility'  => 'public',
				)
			);
			if ( $cat_id <= 0 ) {
				$ctx->warn( $this->id(), 'category ' . $cat['slug'], 'not created' );
				continue;
			}
			if ( ! $found ) {
				$ctx->record( $this->id(), 'category', (int) $cat_id, 'setup' );
			}
			foreach ( $cat['spaces'] as $s ) {
				$owner = $mods ? $mods[ count( $spaces ) % count( $mods ) ] : $people[0];
				$slug  = Context::named_slug( $s['title'], $s['slug'], $new );
				$kept  = \Jetonomy\Models\Space::find_by_slug( $slug );
				if ( $kept && $kept->title !== $s['title'] ) {
					$slug = Context::free_slug( $s['title'], array( \Jetonomy\Models\Space::class, 'find_by_slug' ) );
					$kept = null;
				}
				$space_id = $kept ? (int) $kept->id : \Jetonomy\Models\Space::create(
					array(
						'category_id' => (int) $cat_id,
						'author_id'   => $owner,
						'type'        => $s['type'],
						'title'       => $s['title'],
						'slug'        => $slug,
						'description' => $s['desc'],
						'icon'        => $s['icon'],
						'visibility'  => 'public',
						'join_policy' => 'open',
					),
					$owner
				);
				if ( is_wp_error( $space_id ) || $space_id <= 0 ) {
					$ctx->warn( $this->id(), 'space ' . $s['slug'], is_wp_error( $space_id ) ? $space_id : 'not created' );
					continue;
				}
				if ( ! $kept ) {
					$ctx->record( $this->id(), 'space', (int) $space_id, 'setup' );
				}
				$spaces[ $s['slug'] ] = array(
					'id'   => (int) $space_id,
					'type' => $kept ? (string) $kept->type : $s['type'],
				);
				foreach ( $people as $k => $uid ) {
					\Jetonomy\Models\SpaceMember::add( (int) $space_id, $uid, $uid === $owner ? 'admin' : ( in_array( $uid, $mods, true ) ? 'moderator' : 'member' ) );
				}
			}
		}
		$ctx->set( $this->id(), 'spaces', $spaces );
		foreach ( $people as $uid ) {
			\Jetonomy\Models\UserProfile::find_or_create( $uid );
		}

		$tags = array();
		foreach ( $c['tags'] as $name ) {
			$slug    = sanitize_title( $name );
			$existed = \Jetonomy\Models\Tag::exists( $slug );
			$tid     = \Jetonomy\Models\Tag::find_or_create( $name );
			if ( $tid > 0 ) {
				$tags[ $name ] = $tid;
				if ( ! $existed ) {
					$ctx->record( $this->id(), 'tag', $tid, 'setup' );
				}
			}
		}
		$ctx->set( $this->id(), 'tags', $tags );
	}

	/**
	 * Five discussions with replies and accepted answers.
	 *
	 * @param int     $offset Offset.
	 * @param Context $ctx    Context.
	 */
	private function topics( int $offset, Context $ctx ): void {
		$c      = $this->content();
		$spaces = (array) $ctx->get( $this->id(), 'spaces', array() );
		$tags   = (array) $ctx->get( $this->id(), 'tags', array() );
		$people = $ctx->people();
		$n      = count( $people );
		$total  = count( $c['topics'] );
		foreach ( array_slice( $c['topics'], $offset, self::TOPICS_PER_STEP, true ) as $i => $t ) {
			// Replies: a count drawn from the shared pool, or the topic's own lines. Accepted: the answer text or false.
			list( $space, $who, $title, $body, $replies, $accepted ) = $t;
			$lines = is_array( $replies ) ? $replies : array();
			$count = $lines ? count( $lines ) : (int) $replies;
			if ( empty( $spaces[ $space ] ) ) {
				continue;
			}
			$author = $ctx->person( $who );
			$date   = $ctx->date( $ctx->spread( $i, $total ), $total, 50 );
			$type   = match ( $spaces[ $space ]['type'] ) {
				'qa'    => 'question',
				'ideas' => 'idea',
				'feed'  => 'status',
				default => 'topic',
			};
			// Bridges (the BuddyNext feed post for a new discussion) get the discussion's date.
			Clock::set( $date );
			$post_id = \Jetonomy\Models\Post::create(
				array(
					'space_id'      => (int) $spaces[ $space ]['id'],
					'author_id'     => $author,
					'type'          => $type,
					'title'         => $title,
					'slug'          => sanitize_title( $title ) . '-' . ( $i + 1 ),
					'content'       => wpautop( $body ),
					'content_plain' => $body,
					'status'        => 'publish',
					'created_at'    => $date,
				)
			);
			Clock::reset();
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				$ctx->warn( $this->id(), 'discussion ' . $i, is_wp_error( $post_id ) ? $post_id : 'not created' );
				continue;
			}
			$post_id = (int) $post_id;
			$ctx->record( $this->id(), 'post', $post_id, 'sample', array( 'author' => $author ) );
			// Tags that fit the discussion: its own, else its space's.
			$names = (array) ( $c['topic_tags'][ $i ] ?? $c['space_tags'][ $space ] ?? array() );
			foreach ( array_intersect_key( $tags, array_flip( $names ) ) as $tid ) {
				\Jetonomy\Models\Tag::attach_to_post( $post_id, (int) $tid );
			}
			if ( 'idea' === $type && $i % 2 ) {
				\Jetonomy\Models\Post::set_idea_status( $post_id, array( 'planned', 'in_progress' )[ $i % 2 ] );
			}
			$last = $date;
			for ( $r = 0; $r < $count; $r++ ) {
				$text = $lines ? $lines[ $r ] : $c['replies'][ ( $i + $r ) % count( $c['replies'] ) ];
				$last = $ctx->after( $last, $i + $r );
				$rid  = \Jetonomy\Models\Reply::create(
					array(
						'post_id'       => $post_id,
						'author_id'     => $people[ ( $who + $r + 1 ) % $n ],
						'content'       => wpautop( $text ),
						'content_plain' => $text,
						'status'        => 'publish',
						'created_at'    => $last,
					)
				);
				if ( is_wp_error( $rid ) ) {
					$ctx->warn( $this->id(), 'reply', $rid );
				} elseif ( 0 === $r ) {
					$ctx->set( $this->id(), 'first_replies', array_merge( (array) $ctx->get( $this->id(), 'first_replies', array() ), array( (int) $rid ) ) );
				}
			}
			$active = (array) $ctx->get( $this->id(), 'active', array() );
			if ( is_string( $accepted ) && '' !== $accepted ) {
				$body = $accepted;
				$aid  = \Jetonomy\Models\Reply::create(
					array(
						'post_id'       => $post_id,
						'author_id'     => $people[ ( $who + 7 ) % $n ],
						'content'       => wpautop( $body ),
						'content_plain' => $body,
						'status'        => 'publish',
						'created_at'    => $ctx->after( $last, $i ),
					)
				);
				if ( ! is_wp_error( $aid ) && $aid ) {
					\Jetonomy\Models\Reply::mark_accepted( (int) $aid );
					\Jetonomy\Models\Post::accept_reply( $post_id, (int) $aid );
					$last = $ctx->after( $last, $i );
				}
			}
			// Replies made "now" would mark every discussion as active seconds ago.
			\Jetonomy\Models\Post::update( $post_id, array( 'last_reply_at' => $last ) );
			$sid            = (int) $spaces[ $space ]['id'];
			$active[ $sid ] = max( (string) ( $active[ $sid ] ?? '' ), $last );
			$ctx->set( $this->id(), 'active', $active );
		}
	}

	/**
	 * Jetonomy Pro's own sample reactions, badges and polls, on this demo's discussions.
	 *
	 * @param Context $ctx Context.
	 */
	private function extras( Context $ctx ): void {
		$people = $ctx->people();
		$posts  = array_map( 'intval', Ledger::ids( $this->id(), 'post' ) );
		if ( count( $people ) < 5 || ! $posts ) {
			return;
		}
		// Jetonomy Pro gives its higher badges to people it knows by these names: here the first five sample people.
		$names = array_merge( array( 'maya', 'theo', 'alice', 'bob', 'priya' ), array_map( static fn( int $id ): string => 'person-' . $id, array_slice( $people, 5 ) ) );
		$polls = array();
		foreach ( (array) ( $this->content()['polls'] ?? array() ) as $topic => $poll ) {
			$post = isset( $posts[ $topic ] ) ? \Jetonomy\Models\Post::find( $posts[ $topic ] ) : null;
			if ( $post ) {
				$polls[ $posts[ $topic ] ] = $poll + array( 'created_by' => (int) $post->author_id );
			}
		}
		$demo = array(
			'posts'       => $posts,
			'replies'     => (array) $ctx->get( $this->id(), 'first_replies', array() ),
			'poll_topics' => $polls,
		);
		/** This filter is documented in Jetonomy, includes/admin/ajax/class-demo-seeder.php */
		$made = (array) apply_filters( 'jetonomy_demo_seed_extra', array(), $people[0], array_combine( $names, $people ), $demo, gmdate( 'Y-m-d H:i:s' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Jetonomy's own hook.
		// Its sample chats are about its own demo's topics.
		do_action( 'jetonomy_demo_cleanup', array( 'threads' => $made['threads'] ?? array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Jetonomy's own hook, documented there.
		$ctx->record(
			$this->id(),
			'extras',
			1,
			'sample',
			array(
				'posts'   => $posts,
				'replies' => $demo['replies'],
				'users'   => $people,
				'polls'   => $made['polls'] ?? array(),
				'badges'  => $made['badges'] ?? array(),
			)
		);
	}

	/**
	 * Votes on discussions, then a recount so every counter is right.
	 *
	 * @param Context $ctx Context.
	 */
	private function votes( Context $ctx ): void {
		$people = $ctx->people();
		$n      = count( $people );
		foreach ( Ledger::ids( $this->id(), 'post' ) as $k => $post_id ) {
			$post   = \Jetonomy\Models\Post::find( $post_id );
			$author = $post ? (int) $post->author_id : 0;
			$votes  = 2 + ( $k * 5 ) % 9;
			for ( $v = 0; $v < $votes; $v++ ) {
				$result = \Jetonomy\Models\Vote::cast( $people[ ( $k + $v * 3 ) % $n ], 'post', $post_id, 1 );
				// The vote REST route awards the author's reputation, the model does not; do what the route does
				// so the community leaderboards rank the sample people.
				if ( $author && is_array( $result ) && 'created' === $result['action'] ) {
					\Jetonomy\Trust\Reputation::award(
						$author,
						'post_upvoted',
						array(
							'object_type' => 'post',
							'object_id'   => $post_id,
						)
					);
				}
			}
		}
		if ( class_exists( '\Jetonomy\Recount' ) ) {
			\Jetonomy\Recount::run( 'all' );
		}
		foreach ( (array) $ctx->get( $this->id(), 'active', array() ) as $sid => $when ) {
			\Jetonomy\Models\Space::update( (int) $sid, array( 'last_activity_at' => $when ) );
		}
		delete_transient( 'jetonomy_community_pulse' );
	}

	/**
	 * A forum with a topic by one of the site's own members, or a category a kept forum is in. The sample topics are
	 * removed first, so any topic left is a real one.
	 *
	 * @param object $row Ledger row.
	 * @param bool   $ask Only asking, for the list before a removal: change nothing.
	 */
	public function kept_for_owner( object $row, bool $ask = false ): string {
		$id = (int) $row->object_id;
		if ( 'space' === $row->object_type ) {
			$space = \Jetonomy\Models\Space::find( $id );
			if ( ! $space ) {
				return '';
			}
			if ( $ask ) {
				global $wpdb;
				// The sample topics and replies are still there: is any topic by somebody who is not a sample person?
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i p LEFT JOIN %i m ON m.user_id = p.author_id AND m.meta_key = %s WHERE p.space_id = %d AND m.umeta_id IS NULL LIMIT 1', $wpdb->prefix . 'jt_posts', $wpdb->usermeta, People::FLAG, $id ) ) ? (string) $space->title : '';
			}
			// Before Jetonomy 2.2.2 there is only the forum's own counter.
			$left = version_compare( $this->version(), '2.2.2', '>=' ) ? \Jetonomy\Models\Post::count_in_spaces_excluding( array( $id ), Ledger::ids( $this->id(), 'post' ), array() ) : (int) $space->post_count;
			return $left > 0 ? (string) $space->title : '';
		}
		if ( 'category' === $row->object_type ) {
			$category = \Jetonomy\Models\Category::find( $id );
			$going    = 0;
			foreach ( $ask ? Ledger::rows_of( $this->id(), 'space' ) : array() as $space ) {
				if ( (int) ( \Jetonomy\Models\Space::find( (int) $space->object_id )->category_id ?? 0 ) === $id && '' === $this->kept_for_owner( $space, true ) ) {
					++$going;
				}
			}
			return $category && \Jetonomy\Models\Space::count_by_category( $id, get_current_user_id() ) > $going ? (string) $category->name : '';
		}
		return '';
	}

	/**
	 * Kept forums get the site owner before their sample owners are removed: Jetonomy archives a forum nobody runs.
	 *
	 * @param string[] $kept     Kept keys.
	 * @param int      $owner_id Site owner.
	 */
	public function handover( array $kept, int $owner_id ): void {
		if ( ! in_array( 'jetonomy:space', $kept, true ) ) {
			return;
		}
		foreach ( Ledger::ids( $this->id(), 'space' ) as $space_id ) {
			$space = \Jetonomy\Models\Space::find( $space_id );
			if ( $space && get_user_meta( (int) $space->author_id, People::FLAG, true ) ) {
				\Jetonomy\Models\Space::hand_over( $space_id, $owner_id );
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
			case 'post':
				if ( ! \Jetonomy\Models\Post::find( $id ) ) {
					return true;
				}
				return ! is_wp_error( \Jetonomy\Models\Post::delete( $id ) );
			case 'space':
				if ( ! \Jetonomy\Models\Space::find( $id ) ) {
					return true;
				}
				return ! is_wp_error( \Jetonomy\Models\Space::delete( $id ) );
			case 'category':
				if ( ! \Jetonomy\Models\Category::find( $id ) ) {
					return true;
				}
				return ! is_wp_error( \Jetonomy\Models\Category::delete( $id ) );
			case 'extras':
				if ( ! has_action( 'jetonomy_demo_cleanup' ) ) {
					return false; // Jetonomy Pro is off: they wait for it.
				}
				/** This action is documented in Jetonomy, includes/admin/ajax/class-demo-seeder.php */
				do_action( 'jetonomy_demo_cleanup', $row->meta ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Jetonomy's own hook.
				return true;
			case 'tag':
				if ( \Jetonomy\Models\Tag::find( $id ) ) {
					\Jetonomy\Models\Tag::delete_with_relations( $id );
				}
				return ! \Jetonomy\Models\Tag::find( $id );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function late_types(): array {
		return array( 'tag' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		if ( ! function_exists( '\\Jetonomy\\route_url' ) || ! class_exists( '\\Jetonomy\\Models\\Post' ) ) {
			return array();
		}
		$t = $this->content()['guide'];
		// The discussion with the most replies in a public space, so a visitor lands on a lively thread.
		$best = null;
		foreach ( \Jetonomy\Models\Post::list_by_status( array( 'publish' ), 50 ) as $post ) {
			$space = \Jetonomy\Models\Space::find( (int) $post->space_id );
			if ( $space && 'public' === ( $space->visibility ?? '' ) && ( ! $best || (int) $post->reply_count > (int) $best[0]->reply_count ) ) {
				$best = array( $post, $space );
			}
		}
		$home   = (string) \Jetonomy\base_url();
		$member = People::user_id( 'moderator' );
		$admin  = static fn( string $page ): string => admin_url( 'admin.php?page=' . $page );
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
					'community'     => $home,
					'discussion'    => $best ? (string) \Jetonomy\route_url( 'post', (string) $best[1]->slug, (string) $best[0]->slug ) : $home,
					'notifications' => (string) \Jetonomy\route_url( 'notifications' ),
					'leaderboard'   => (string) \Jetonomy\route_url( 'leaderboard' ),
				),
				array(
					'community'     => array(
						'public' => true,
						'as'     => 'member',
					),
					'discussion'    => array(
						'public'    => true,
						'as'        => 'member',
						'highlight' => true,
					),
					'notifications' => array( 'as' => 'member' ),
					'leaderboard'   => array(
						'public' => true,
						'as'     => 'member',
					),
				)
			),
			'owner'        => self::guide_steps(
				$t['owner'],
				array(
					'spaces'     => $admin( 'jetonomy-spaces' ),
					'content'    => $admin( 'jetonomy-content' ),
					'moderation' => $admin( 'jetonomy-moderation' ),
					'settings'   => $admin( 'jetonomy-settings' ),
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
	 * The latest discussions in Jetonomy's own block and the discussion count. Forums lead the page (the hero)
	 * only when no community platform is in the demo; with one they are part of the community.
	 *
	 * @param Context $ctx See parent.
	 */
	public function home( Context $ctx ): array {
		if ( ! function_exists( '\Jetonomy\base_url' ) || ! class_exists( '\Jetonomy\Models\Post' ) ) {
			return array();
		}
		$h      = (array) ( $this->content()['home'] ?? array() );
		$forums = (string) \Jetonomy\base_url();
		$feed   = array( 'count' => 5 );
		// Without AI the sample topics are about design and code: a site about something else shows the forum that fits any subject.
		$start = (int) ( $ctx->get( $this->id(), 'spaces', array() )[ (string) ( $h['general'] ?? '' ) ]['id'] ?? 0 );
		if ( $start && $ctx->any_subject( $this->id() ) ) {
			$feed['spaceId'] = $start;
		}
		// The block in a group of its own: the feed drops the gap a theme puts above it, the leaderboard keeps it.
		$panel = static fn( string $key, string $block ): string => Blocks::heading( (string) $h[ $key ], 3, false, true )
			. '<!-- wp:group {"layout":{"type":"default"}} --><div class="wp-block-group">' . $block . '</div><!-- /wp:group -->';
		$lead  = ! array_filter( Registry::all(), static fn( Provider $p ): bool => $p->community() && $ctx->includes( $p->id() ) );
		$part  = array(
			'stats'    => array( array( \Jetonomy\Models\Post::count_by_status( array( 'publish' ) ), __( 'discussions', 'wbcom-demo-installer' ) ) ),
			'sections' => array(
				Blocks::head( (string) $h['latest'][0], (string) $h['latest'][1], (string) $h['all'], $forums )
					. Blocks::split(
						$panel( 'recent', Blocks::dynamic( 'jetonomy/forum-feed', $feed ) ),
						$panel( 'helpers', Blocks::dynamic( 'jetonomy/leaderboard', array( 'count' => 7 ) ) )
					),
			),
		);
		if ( $lead ) {
			$part['hero'] = array(
				'title'   => (string) $h['title'],
				'text'    => (string) $h['text'],
				'image'   => (string) $h['image'],
				'buttons' => array( array( (string) $h['browse'], $forums ) ),
				'closing' => (string) $h['closing'],
			);
		}
		return $part;
	}

	/**
	 * Menu item.
	 */
	public function menu_items(): array {
		return function_exists( '\Jetonomy\base_url' )
			? array(
				array(
					'title' => __( 'Forums', 'wbcom-demo-installer' ),
					'url'   => \Jetonomy\base_url(),
				),
			)
			: array();
	}
}
