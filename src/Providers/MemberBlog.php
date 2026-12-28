<?php
/**
 * WB Member Blog: posts by members, posts waiting for review, comments and views.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Blocks;
use WbcomDemo\Core\Context;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Member Blog provider. The plugin sets itself up and builds its own demo (Core\AbilityDemo), so there is no
 * second copy of its content here; without the Abilities API (WordPress before 6.9) it is not offered.
 */
final class MemberBlog extends Provider {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'memberblog';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ability_ns(): string {
		return 'member-blog';
	}

	/**
	 * {@inheritDoc}
	 */
	public function ability_types(): array {
		return array( 'posts' => 'post' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WB Member Blog';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'BUDDYPRESS_MEMBER_BLOG_VERSION' ) && function_exists( 'wp_get_ability' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'BUDDYPRESS_MEMBER_BLOG_VERSION' ) ? (string) BUDDYPRESS_MEMBER_BLOG_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '4.7.0'; // The first version that builds its own demo.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'pen';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 75;
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'BuddyPress_Member_Blog_Pro_PLUGIN_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return __( 'Posts by the sample people with photos and comments, and posts waiting for your review', 'wbcom-demo-installer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx Context.
	 */
	public function steps( Context $ctx ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the contract passes it.
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the plugin builds its own demo.

	/**
	 * {@inheritDoc}
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the plugin removes its own demo.
		return false;
	}

	/**
	 * One of the plugin's own pages, '' when it is not there.
	 *
	 * @param string $setting Setting that holds the page id.
	 */
	private static function page( string $setting ): string {
		$settings = (array) get_option( 'bp_member_blog_gen_stngs', array() );
		$page     = (int) ( $settings[ $setting ] ?? 0 );
		return $page && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function member_items(): array {
		$url = self::page( 'bp_dashboard_page' );
		return '' === $url ? array() : array(
			array(
				'title' => __( 'My posts', 'wbcom-demo-installer' ),
				'url'   => $url,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		$t     = $this->content()['guide'];
		$write = self::page( 'bp_post_page' );
		$posts = array_filter( Ledger::ids( $this->id(), 'post' ), static fn( int $id ): bool => 'publish' === get_post_status( $id ) );
		$first = $posts ? (int) reset( $posts ) : 0;
		return array(
			'name'       => $t['name'],
			'tab'        => $t['tab'],
			'roles'      => $first ? array(
				array(
					'key'    => 'writer',
					'user'   => (int) get_post_field( 'post_author', $first ),
					'label'  => $t['roles']['writer'][0],
					'points' => $t['roles']['writer'][1],
				),
			) : array(),
			'member'     => self::guide_steps(
				$t['member'],
				array(
					'read'  => $first ? (string) get_permalink( $first ) : null,
					'write' => '' !== $write ? $write : null,
				),
				array(
					'read'  => array( 'public' => true ),
					'write' => array( 'as' => 'writer' ),
				)
			),
			'owner'      => self::guide_steps(
				$t['owner'],
				array(
					'review'   => admin_url( 'edit.php?post_status=pending&post_type=post' ),
					'settings' => admin_url( 'admin.php?page=buddypress-member-blog' ),
				)
			),
			'highlights' => self::guide_highlights( $t['highlights'] ),
		);
	}

	/**
	 * Home page section: the newest posts. Wbcom Essential's pages bring their own blog section.
	 *
	 * @param Context $ctx Build context.
	 */
	public function home( Context $ctx ): array {
		if ( $ctx->includes( 'pages' ) && \WbcomDemo\Core\Registry::get( 'pages' )?->available() ) {
			return array();
		}
		$h = (array) $this->content()['home'];
		return array( 'sections' => array( Blocks::head( (string) $h['posts'][0], (string) $h['posts'][1] ) . Blocks::query( 'post', 3 ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function offers_home(): bool {
		return true;
	}
}
