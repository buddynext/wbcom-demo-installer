<?php
/**
 * MediaShield: protected videos (Blender open movies on YouTube) and a playlist.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Providers;

use WbcomDemo\Core\Context;
use WbcomDemo\Core\Ledger;
use WbcomDemo\Core\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * MediaShield provider. Videos are a post type; playlist items go through MediaShield's REST route.
 */
final class MediaShield extends Provider {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'mediashield';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'MediaShield';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'MEDIASHIELD_VERSION' ) && post_type_exists( 'mediashield_video' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'MEDIASHIELD_VERSION' ) ? (string) MEDIASHIELD_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '1.4.2'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'shield';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 70;
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_skip_keys(): array {
		return array( 'videos' ); // Real open films: titles and descriptions describe them.
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'MEDIASHIELD_PRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return sprintf(
			/* translators: %d: videos */
			__( '%d protected videos (Blender open movies) and a playlist', 'wbcom-demo-installer' ),
			count( $this->content()['videos'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'ms_activation_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		return array( 'ms_wizard_completed' => true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		return array(
			'video'    => array( count( $this->content()['videos'] ), 'sample', __( 'videos', 'wbcom-demo-installer' ) ),
			'playlist' => array( 1, 'sample', __( 'playlist', 'wbcom-demo-installer' ) ),
			'lesson'   => array( 0, 'sample', __( 'lessons playing a protected video', 'wbcom-demo-installer' ) ), // Its name on Finish; only with Learnomy, so not counted here.
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		return array( 'videos' );
	}

	/**
	 * Videos and a playlist.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		$author = $ctx->person( 0, 'instructor' );
		foreach ( $this->content()['videos'] as $i => $v ) {
			list( $yt, $title, $desc, $secs ) = $v;
			$id                               = wp_insert_post(
				array(
					'post_type'    => 'mediashield_video',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => wpautop( $desc ),
					'post_author'  => $author,
					// time-ok: WordPress stores this field in site time beside its _gmt column; the build works in UTC.
					'post_date'    => get_date_from_gmt( $ctx->date( $i, 4, 40 ) ),
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$ctx->warn( $this->id(), 'video ' . $title, $id );
				continue;
			}
			foreach ( array(
				'_ms_platform'          => 'youtube',
				'_ms_platform_video_id' => $yt,
				'_ms_source_url'        => 'https://www.youtube.com/watch?v=' . $yt,
				'_ms_duration'          => $secs,
				'_ms_protection_level'  => 0 === $i ? 'standard' : 'basic',
			) as $key => $value ) {
				update_post_meta( $id, $key, $value );
			}
			if ( class_exists( '\MediaShield\CPT\VideoPostType' ) ) {
				\MediaShield\CPT\VideoPostType::normalize_platform( (int) $id );
			}
			$ctx->record( $this->id(), 'video', (int) $id );
		}

		$playlist = wp_insert_post(
			array(
				'post_type'   => 'mediashield_playlist',
				'post_status' => 'publish',
				'post_title'  => __( 'Open Movie Night', 'wbcom-demo-installer' ),
				'post_author' => $author,
			),
			true
		);
		if ( is_wp_error( $playlist ) ) {
			return;
		}
		$ctx->record( $this->id(), 'playlist', (int) $playlist );
		update_post_meta( $playlist, '_ms_autoplay', '1' );
		foreach ( Ledger::ids( $this->id(), 'video' ) as $video_id ) {
			$req = new \WP_REST_Request( 'POST', '/mediashield/v1/playlists/' . $playlist . '/items' );
			$req->set_param( 'video_id', $video_id );
			$res = rest_do_request( $req );
			if ( $res->is_error() ) {
				$ctx->warn( $this->id(), 'playlist item', $res->as_error() );
			}
		}
		$this->lessons( $ctx );
	}

	/**
	 * Play a protected video in the free preview lesson of a few sample courses, so a visitor sees MediaShield at work.
	 *
	 * @param Context $ctx Context.
	 */
	private function lessons( Context $ctx ): void {
		$model = '\\Learnomy\\Models\\Lesson';
		if ( ! $ctx->includes( 'learnomy' ) || ! is_callable( array( $model, 'where' ) ) || ! is_callable( array( '\\Learnomy\\Models\\Course', 'find_published_in' ) ) ) {
			return;
		}
		$videos = Ledger::ids( $this->id(), 'video' );
		sort( $videos );
		// The courses with the most students first: those are the ones on the home page.
		$courses = \Learnomy\Models\Course::find_published_in( Ledger::ids( 'learnomy', 'course' ) );
		usort( $courses, static fn( $a, $b ): int => (int) $b->student_count <=> (int) $a->student_count );
		foreach ( $courses as $course ) {
			if ( ! $videos ) {
				return;
			}
			$found  = array_filter( $model::where( array( 'course_id' => (int) $course->id ), 'sort_order', 'ASC', 100 ), static fn( $l ): bool => ! empty( $l->is_preview ) && 'text' === $l->content_type );
			$lesson = reset( $found );
			if ( ! $lesson ) {
				continue;
			}
			$was   = array(
				'content_type'     => (string) $lesson->content_type,
				'video_url'        => (string) $lesson->video_url,
				'duration_seconds' => (int) $lesson->duration_seconds,
			);
			$video = (int) array_shift( $videos );
			$model::update(
				(int) $lesson->id,
				array(
					'content_type'     => 'mediashield',
					'video_url'        => (string) $video,
					'duration_seconds' => (int) get_post_meta( $video, '_ms_duration', true ),
				)
			);
			$ctx->record( $this->id(), 'lesson', (int) $lesson->id, 'sample', $was );
		}
	}

	/**
	 * Remove one object (MediaShield cascades tags, sessions and playlist items).
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		if ( 'lesson' === $row->object_type ) {
			// The lesson is Learnomy's (gone with its demo, or kept): it only gets back what it was.
			$model  = '\\Learnomy\\Models\\Lesson';
			$lesson = is_callable( array( $model, 'find' ) ) ? $model::find( (int) $row->object_id ) : null;
			if ( $lesson && 'mediashield' === $lesson->content_type ) {
				$model::update( (int) $lesson->id, (array) $row->meta );
			}
			return true;
		}
		return self::delete_post( (int) $row->object_id );
	}
	/**
	 * {@inheritDoc}
	 */
	public function guide(): array {
		$t      = $this->content()['guide'];
		$lesson = null;
		// A lesson that plays a protected video, preview lessons first (Learnomy orders them so), when Learnomy is here.
		// Learnomy 2.4 renamed the lookup (the old name is deprecated); a partner rename skips the link, never the page.
		$model  = '\\Learnomy\\Models\\Lesson';
		$lookup = is_callable( array( $model, 'naming_mediashield_video' ) ) ? array( $model, 'naming_mediashield_video' ) : array( $model, 'for_mediashield_video' );
		if ( is_callable( $lookup ) && is_callable( array( $model, 'get_permalink' ) ) ) {
			foreach ( get_posts(
				array(
					'post_type'   => 'mediashield_video',
					'post_status' => 'publish',
					'fields'      => 'ids',
					'numberposts' => 20,
				)
			) as $video ) {
				// Every row that names the video, any status: keep a published Protected video preview.
				foreach ( (array) call_user_func( $lookup, (int) $video ) as $row ) {
					if ( ! empty( $row->is_preview ) && 'published' === (string) ( $row->status ?? 'published' ) && 'mediashield' === (string) ( $row->content_type ?? 'mediashield' ) ) {
						$lesson = (string) call_user_func( array( $model, 'get_permalink' ), $row );
						break 2;
					}
				}
			}
		}
		return array(
			'name'       => $t['name'],
			'member'     => self::guide_steps( $t['member'], array( 'watch' => $lesson ), array( 'watch' => array( 'public' => true ) ) ),
			'owner'      => self::guide_steps( $t['owner'], array( 'protect' => admin_url( 'admin.php?page=mediashield' ) ) ),
			'highlights' => self::guide_highlights( $t['highlights'] ),
		);
	}
}
