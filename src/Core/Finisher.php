<?php
/**
 * Finish demo: remove what the owner chose, newest first, then verify.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

use WbcomDemo\Providers\People;

defined( 'ABSPATH' ) || exit;

/**
 * Removal in reverse creation order through each product's own delete functions.
 */
final class Finisher {

	private const BATCH = 25;

	/**
	 * Work out what each mode removes and keeps.
	 *
	 * @param string             $mode   'keep' (keep setup), 'custom' or 'all'.
	 * @param array<string,bool> $custom "provider:type" => remove? (custom mode only).
	 * @return array{remove:string[],keep:string[],people:bool}
	 */
	public static function selection( string $mode, array $custom = array() ): array {
		$remove = array();
		$keep   = array();
		// A product that seeded itself (AbilityDemo) is removed whole by its remove-demo: one ticked kind takes all of it.
		$whole = array();
		foreach ( Ledger::counts() as $row ) {
			if ( AbilityDemo::BUILD === $row->object_type ) {
				$whole[ $row->provider ] = false;
			}
		}
		foreach ( array_keys( array_filter( $custom ) ) as $key ) {
			$prov = strtok( (string) $key, ':' );
			if ( isset( $whole[ $prov ] ) ) {
				$whole[ $prov ] = true;
			}
		}
		foreach ( Ledger::counts() as $row ) {
			$key = $row->provider . ':' . $row->object_type;
			if ( 'people:user' === $key || in_array( $key, $remove, true ) || in_array( $key, $keep, true ) ) {
				continue;
			}
			if ( 'all' === $mode ) {
				$del = true;
			} elseif ( 'custom' === $mode ) {
				$del = $whole[ $row->provider ] ?? ! empty( $custom[ $key ] );
			} else {
				$del = 'sample' === $row->kind;
			}
			if ( $del ) {
				$remove[] = $key;
			} else {
				$keep[] = $key;
			}
		}
		// People go only when nothing they made is kept.
		$people = true;
		foreach ( Ledger::counts() as $row ) {
			$key = $row->provider . ':' . $row->object_type;
			if ( 'sample' === $row->kind && in_array( $key, $keep, true ) ) {
				$people = false;
			}
		}
		if ( 'custom' === $mode && isset( $custom['people:user'] ) && ! $custom['people:user'] ) {
			$people = false;
		}
		if ( $people ) {
			$remove[] = 'people:user';
		}
		return array(
			'remove' => $remove,
			'keep'   => $keep,
			'people' => $people,
		);
	}

	/**
	 * Dry run: counts per key for the wizard.
	 *
	 * @param string             $mode   Mode.
	 * @param array<string,bool> $custom Custom choices.
	 * @return array<string,mixed>
	 */
	public static function preview( string $mode, array $custom = array() ): array {
		$sel   = self::selection( $mode, $custom );
		$rows  = array(
			'remove' => array(),
			'keep'   => array(),
		);
		$yours = array();
		foreach ( Ledger::counts() as $row ) {
			if ( AbilityDemo::BUILD === $row->object_type ) {
				continue; // Internal: stands for the product's whole demo.
			}
			$key   = $row->provider . ':' . $row->object_type;
			$side  = in_array( $key, $sel['remove'], true ) ? 'remove' : 'keep';
			$p     = Registry::get( $row->provider );
			$stays = 'remove' === $side && $p && $p->available() ? self::stays( $p, $row->object_type ) : array();
			$count = $row->n - count( $stays );
			if ( $stays ) {
				$yours[ $p->label() ] = array_merge( $yours[ $p->label() ] ?? array(), array_values( array_unique( $stays ) ) );
			}
			if ( $count <= 0 ) {
				continue;
			}
			$rows[ $side ][] = array(
				'key'       => $key,
				'product'   => $p ? $p->label() : $row->provider,
				'label'     => Engine::type_label( $row->provider, $row->object_type ),
				'kind'      => $row->kind,
				'count'     => $count,
				'available' => $p ? $p->available() : false,
			);
		}
		return $rows + array(
			// No sample content stays, so what does stay becomes the owner's and the demo ends: settle().
			'ends'    => 'all' !== $mode && $rows['keep'] && ! in_array( 'sample', array_column( $rows['keep'], 'kind' ), true ),
			'people'  => $sel['people'],
			'yours'   => $yours,
			'restore' => 'all' === $mode,
		);
	}

	/**
	 * Names of a product's items of one type that a removal leaves, because the owner or a member uses them.
	 *
	 * @param Provider $p    Provider.
	 * @param string   $type Object type.
	 * @return string[]
	 */
	private static function stays( Provider $p, string $type ): array {
		if ( 'event' === $type && 'eventonomy' === $p->id() ) {
			return AbilityDemo::stays( $p->id() );
		}
		if ( ! in_array( $type, array( 'space', 'space_category', 'category', 'page', 'menu', ...Provider::PHOTOS ), true ) ) {
			return array();
		}
		$names = array();
		foreach ( Ledger::rows_of( $p->id(), $type ) as $row ) {
			$names[] = $p->kept_for_owner( $row, true );
		}
		return array_values( array_filter( $names ) );
	}

	/**
	 * Why a removal may not start, or null. The one gate for the screen, REST and WP-CLI: once the owner chose Start
	 * my real site, the demo cannot be reset any more (owner, 25 December 2026). Only sample content that was still
	 * waiting then can be removed.
	 *
	 * @param string $mode Mode.
	 */
	public static function refusal( string $mode ): ?\WP_Error {
		self::settle();
		$now  = State::summary();
		$live = 'finished' === $now['status'] || ( 'keep' !== $mode && '' !== $now['finished_at'] && 'keep' === ( (array) ( new State() )->get( 'report' ) )['mode'] );
		if ( $live ) {
			return new \WP_Error( 'wbcom_demo_live', __( 'This is your real site now. What the demo set up is yours, so there is no demo to remove.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
		}
		if ( ! in_array( $now['status'], array( State::BUILT, State::BUILDING ), true ) ) {
			return new \WP_Error( 'wbcom_demo_none', __( 'There is no demo to finish.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
		}
		return null;
	}

	/**
	 * End a demo the owner took live: no sample content is left, so what the demo set up is theirs. Also ends the ones
	 * finished before 1.3.1, which stayed removable.
	 */
	public static function settle(): void {
		$state  = new State();
		$report = (array) $state->get( 'report' );
		if ( State::BUILT === $state->get( 'status' ) && '' !== State::summary()['finished_at'] && empty( $report['left'] ) && ! Ledger::total( 'sample' ) ) {
			self::adopt( $state );
		}
	}

	/**
	 * Start a finish.
	 *
	 * @param string             $mode   Mode.
	 * @param array<string,bool> $custom Custom choices.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start( string $mode, array $custom = array() ) {
		$mode  = in_array( $mode, array( 'keep', 'custom', 'all' ), true ) ? $mode : 'keep';
		$error = self::refusal( $mode );
		if ( $error ) {
			return $error;
		}
		$state = new State();
		$sel   = self::selection( $mode, $custom );
		// Put the previous look back first, while the demo menu and logo still exist,
		// so deleting them cannot be mistaken for an owner change. Product settings wait until complete():
		// removing content can need them (BuddyPress deletes groups only while Groups is active).
		$kept_options = 'all' === $mode ? Snapshot::restore( false ) : array();
		$name         = (string) get_option( 'blogname' );
		if ( 'keep' === $mode ) {
			// Their real site carries their own name and logo, not the demo's or the AI idea's; a name they typed stays.
			$brand = '' !== (string) $state->get( 'brand' ) ? \WbcomDemo\Providers\Theme::BRAND : array();
			$names = $state->get( 'borrowed' );
			$back  = is_array( $names ) ? array_merge( array_diff( $brand, array( 'blogname', 'blogdescription' ) ), $names ) : $brand; // Null: built before 1.3.1.
			if ( $back ) {
				Snapshot::restore( false, $back );
			}
			$state->set( 'brand', '' )->set( 'borrowed', array() );
		}
		$state->set( 'status', State::FINISHING )
			->set( 'queue', array() )
			->set(
				'finish',
				array(
					'mode'         => $mode,
					'remove'       => $sel['remove'],
					'keep'         => $sel['keep'],
					'people'       => $sel['people'],
					'skip'         => array(),
					'mine'         => array(),
					'yours'        => array(),
					'waiting'      => array(),
					'removed'      => 0,
					'kept_options' => $kept_options,
					'renamed'      => '' !== $name && get_option( 'blogname' ) !== $name ? array( $name, (string) get_option( 'blogname' ) ) : array(), // The pages say the site's own name too.
					'total'        => self::count_keys( $sel['remove'] ),
				)
			)
			->save();
		return Engine::status();
	}

	/**
	 * Rows behind a set of keys.
	 *
	 * @param string[] $keys Keys.
	 */
	private static function count_keys( array $keys ): int {
		$n = 0;
		foreach ( Ledger::counts() as $row ) {
			if ( AbilityDemo::BUILD !== $row->object_type && in_array( $row->provider . ':' . $row->object_type, $keys, true ) ) {
				$n += $row->n;
			}
		}
		return $n;
	}

	/**
	 * Give what stays a real owner in place of the sample people.
	 *
	 * @param array<string,mixed> $f Finish data.
	 */
	private static function hand_over( array $f ): void {
		$owner = (int) get_current_user_id();
		foreach ( Registry::all() as $p ) {
			if ( $owner && $p->available() ) {
				$p->handover( array_merge( $f['keep'], array_values( $f['mine'] ) ), $owner );
			}
		}
	}

	/**
	 * Remove one batch; finish up when nothing is left.
	 *
	 * @param State $state State.
	 */
	public static function step( State $state ): void {
		$f   = (array) $state->get( 'finish' );
		$ctx = new Context( $state );
		if ( ! empty( $f['trying'] ) ) {
			// The last request died while removing this row (a fatal error in the product): skip it, report it.
			$f['skip'][] = (int) $f['trying'];
			unset( $f['trying'] );
			$state->set( 'finish', $f )->save();
		}
		foreach ( Registry::all() as $p ) {
			$p->boot( $ctx );
		}
		// Order: normal rows newest first, then late types, then the people.
		$late = array();
		foreach ( Registry::all() as $id => $p ) {
			foreach ( $p->late_types() as $type ) {
				$late[] = $id . ':' . $type;
			}
		}
		$skip   = array_merge( $f['skip'], $f['waiting'], array_keys( $f['mine'] ) );
		$normal = array_values( array_diff( $f['remove'], $late, array( 'people:user' ) ) );
		$rows   = Ledger::next_batch( $normal, $skip, self::BATCH );
		if ( ! $rows ) {
			$rows = Ledger::next_batch( array_values( array_intersect( $f['remove'], $late ) ), $skip, self::BATCH );
		}
		if ( ! $rows ) {
			$rows = Ledger::next_batch( array_values( array_intersect( $f['remove'], array( 'people:user' ) ) ), $skip, self::BATCH );
		}
		if ( $rows && 'people' === $rows[0]->provider && $f['waiting'] ) {
			// A product is inactive and still holds sample content made by these people:
			// keep the people until that content can be removed too.
			foreach ( Ledger::next_batch( array( 'people:user' ), array(), 1000 ) as $person ) {
				$f['waiting'][] = (int) $person->id;
			}
			$state->set( 'finish', $f )->save();
			return;
		}
		if ( $rows && empty( $f['handed'] ) && 'people' === $rows[0]->provider ) {
			// Everything but the people is gone: give kept items a real owner first.
			self::hand_over( $f );
			$f['handed'] = true;
			$state->set( 'finish', $f )->save();
			return;
		}
		if ( $rows ) {
			$done = array();
			foreach ( $rows as $row ) {
				$p = Registry::get( $row->provider );
				if ( ! $p || ! $p->removable( $row ) ) {
					$f['waiting'][] = (int) $row->id;
					continue;
				}
				$f['trying'] = (int) $row->id;
				$state->set( 'finish', $f )->save();
				$name              = '';
				AbilityDemo::$kept = array();
				try {
					// A product that seeded itself decides this itself, in its remove-demo.
					$name = AbilityDemo::BUILD === $row->object_type || 'ability' === ( $row->meta['via'] ?? '' ) ? '' : $p->kept_for_owner( $row );
					$ok   = '' !== $name || $p->build_remove( $row );
				} catch ( \Throwable $e ) {
					$ok = false;
				}
				unset( $f['trying'] );
				foreach ( '' !== $name ? array( $name ) : AbilityDemo::$kept as $kept ) {
					$f['yours'][ $p->label() ][] = $kept;
				}
				$f['removed'] -= count( AbilityDemo::$kept );
				if ( '' !== $name && $ok ) {
					Snapshot::keep( $p->settings_kept_with( $row ) );
					$f['mine'][ (int) $row->id ] = $row->provider . ':' . $row->object_type; // Tracked until it has a real owner.
				} elseif ( $ok ) {
					$done[]        = (int) $row->id;
					$f['removed'] += AbilityDemo::BUILD === $row->object_type ? 0 : 1; // Internal row: the owner never saw it counted.
				} else {
					$f['skip'][] = (int) $row->id;
				}
			}
			Ledger::forget( $done );
			$state->set( 'finish', $f )->save();
			return;
		}
		self::complete( $state, $f );
	}

	/**
	 * Continue the last finish: remove what it was asked to remove and could not (a product was inactive,
	 * or a remove failed), with the same choices.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function resume() {
		$report = (array) ( new State() )->get( 'report' );
		$keys   = array_values( array_filter( (array) ( $report['remove'] ?? array() ), 'is_string' ) );
		if ( ! $keys || ! self::count_keys( $keys ) ) {
			return new \WP_Error( 'wbcom_demo_nothing_waiting', __( 'Nothing is waiting to be removed.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
		}
		if ( 'keep' === ( $report['mode'] ?? '' ) ) {
			return self::start( 'keep' );
		}
		if ( 'all' !== ( $report['mode'] ?? '' ) ) {
			return self::start( 'custom', array_fill_keys( $keys, true ) );
		}
		// A Remove everything that stopped part way stays one: everything left goes, then the product settings and
		// fresh_site come back in complete(). The settings the owner changed, reported by the first run, stay reported.
		$out = self::start( 'all' );
		if ( ! is_wp_error( $out ) ) {
			$state                  = new State();
			$finish                 = (array) $state->get( 'finish' );
			$finish['kept_options'] = array_values( array_unique( array_merge( (array) ( $report['kept_options'] ?? array() ), (array) ( $finish['kept_options'] ?? array() ) ) ) );
			$state->set( 'finish', $finish )->save();
		}
		return $out;
	}

	/**
	 * What the demo left becomes the owner's: the Assistant stops tracking it and the demo ends.
	 *
	 * @param State $state State.
	 */
	private static function adopt( State $state ): void {
		$keys = array();
		foreach ( Ledger::counts() as $row ) {
			$keys[] = $row->provider . ':' . $row->object_type;
		}
		Ledger::handover( $keys );
		Snapshot::forget();
		self::remove_switching( $state ); // It let the owner step into sample people, who are gone.
		$state->reset();
	}

	/**
	 * Products that keep records on purpose after the demo is removed (accounting ledger, audit log). The
	 * installer does not touch product tables, so it names them.
	 *
	 * @return string[]
	 */
	private static function product_logs(): array {
		$found = array();
		$built = (array) ( new State() )->get( 'include' );
		foreach ( Registry::all() as $p ) {
			if ( in_array( $p->id(), $built, true ) && $p->available() && $p->keeps_logs() ) {
				$found[] = $p->keeps_logs();
			}
		}
		return $found;
	}

	/**
	 * Take away the User Switching plugin the guide added (deactivate; delete when the demo installed it).
	 *
	 * @param State $state State.
	 */
	private static function remove_switching( State $state ): void {
		$how = (string) $state->get( 'switching' );
		if ( '' === $how ) {
			return; // The demo did not add it: the owner's own copy stays as it is.
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = 'user-switching/user-switching.php';
		deactivate_plugins( $file, true );
		// Deleting needs direct file access: asking for FTP details is not possible in this request. Then it stays, off.
		if ( 'installed' === $how && 'direct' === get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			delete_plugins( array( $file ) );
		}
		$state->set( 'switching', '' );
	}

	/**
	 * WordPress turns `fresh_site` off when the demo publishes a page. After "Remove everything",
	 * turn it back on, unless the owner has published something of their own since the build.
	 *
	 * @param State $state State.
	 */
	private static function restore_fresh_site( State $state ): void {
		if ( '1' !== (string) $state->get( 'fresh_site' ) || '1' === (string) get_option( 'fresh_site' ) ) {
			return;
		}
		$own = get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'date_query'     => array(
					array(
						'column' => 'post_date_gmt',
						'after'  => (string) $state->get( 'started_at' ),
					),
				),
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		if ( ! $own ) {
			update_option( 'fresh_site', '1' );
		}
	}

	/**
	 * Whether anyone other than a sample person has registered since the build began.
	 *
	 * @param string $since Start of the build, UTC.
	 */
	private static function joined( string $since ): bool {
		$found = new \WP_User_Query(
			array(
				'date_query'  => array( array( 'after' => $since ) ),
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- once, at the end of a removal.
					array(
						'key'     => People::FLAG,
						'compare' => 'NOT EXISTS',
					),
				),
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => false,
			)
		);
		return (bool) $found->get_results();
	}

	/**
	 * Wrap up: hand over kept setup, restore the look if asked, verify, report.
	 *
	 * @param State               $state State.
	 * @param array<string,mixed> $f     Finish data.
	 */
	private static function complete( State $state, array $f ): void {
		\WbcomDemo\Ai\Photos::clean_up(); // A build that never finished may have left staged photos.
		if ( $f['mine'] ) {
			if ( empty( $f['handed'] ) ) {
				self::hand_over( $f );
			}
			Ledger::forget( array_keys( $f['mine'] ) ); // The owner's from now on.
		}
		$kept_options = (array) ( $f['kept_options'] ?? array() );
		if ( 'all' === $f['mode'] ) {
			// Product settings go back only once nothing chosen is left: a retry may still need them on.
			if ( ! Ledger::next_batch( $f['remove'], array(), 1 ) ) {
				if ( 'members' === $state->get( 'access' ) && self::joined( (string) $state->get( 'started_at' ) ) ) {
					// People joined a closed site (members from before the build get the site's own old setting back): removing the demo does not open their profiles and posts to everyone.
					Snapshot::keep( array( 'buddynext_private_community' ) );
					$f['yours']['BuddyNext'][] = __( 'The members-only setting, because people have joined. You can open the site in the BuddyNext settings.', 'wbcom-demo-installer' );
				}
				$kept_options = array_merge( $kept_options, Snapshot::restore( true ) );
				delete_option( Setup::TIPS ); // The plan's tips belong to the demo that is gone.
				self::remove_switching( $state );
			}
			self::restore_fresh_site( $state ); // Last: restoring a setting can turn it off again.
		} else {
			Snapshot::keep( array( 'buddynext_private_community' ) ); // Their real site now: removing a later demo does not open it.
		}
		if ( 'all' !== $f['mode'] && $f['remove'] ) {
			\WbcomDemo\Providers\Theme::drop_home_numbers( (array) ( $f['renamed'] ?? array() ) ); // The kept pages no longer claim the sample's 20 members, or quote one.
		}
		$issues = array();
		foreach ( Registry::all() as $id => $p ) {
			if ( 'people' === $id && ! $f['people'] ) {
				continue;
			}
			if ( $p->available() ) {
				$issues = array_merge( $issues, $p->verify() );
			}
		}
		$left        = 0;
		$kept_sample = 0;
		$kept_setup  = 0;
		foreach ( Ledger::counts() as $row ) {
			if ( in_array( $row->provider . ':' . $row->object_type, $f['remove'], true ) ) {
				$left += $row->n;
			} elseif ( 'sample' === $row->kind ) {
				$kept_sample += $row->n;
			} else {
				$kept_setup += $row->n;
			}
		}
		$waiting_products = array();
		foreach ( Ledger::rows( array_map( 'intval', $f['waiting'] ) ) as $row ) {
			if ( 'people' === $row->provider ) {
				continue; // They wait for the product, not for activation of their own.
			}
			$p                                  = Registry::get( $row->provider );
			$waiting_products[ $row->provider ] = $p ? $p->label() : $row->provider;
		}
		$report = array(
			'mode'         => $f['mode'],
			'remove'       => $f['remove'],
			'removed'      => $f['removed'],
			'left'         => $left,
			'kept_sample'  => $kept_sample,
			'kept_setup'   => $kept_setup,
			'waiting_for'  => array_values( $waiting_products ),
			'leftovers'    => self::product_logs(),
			'waiting'      => count( $f['waiting'] ),
			'failed'       => count( $f['skip'] ),
			'kept'         => $f['keep'],
			'yours'        => array_map( static fn( array $names ): array => array_values( array_unique( $names ) ), $f['yours'] ),
			'kept_options' => $kept_options,
			'issues'       => $issues,
			'people_left'  => (int) ( new \WP_User_Query(
				array(
					'meta_key'    => People::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery
					'count_total' => true,
					'fields'      => 'ID',
					'number'      => 1,
				)
			) )->get_total(),
			'finished_at'  => current_time( 'mysql', true ),
			// What was finished, for wbcom_demo_status() once the state resets to idle.
			'demo_id'      => (string) $state->get( 'demo_id' ),
			'demo'         => (string) $state->get( 'demo' ),
			'built_at'     => (string) $state->get( 'built_at' ),
		);
		$state->set( 'report', $report );

		if ( Ledger::total() > 0 ) {
			// Something stays: kept by choice, waiting for a product, or failed. It is still removable.
			$state->set( 'status', State::BUILT )->set( 'finish', array() )->save();
			self::settle(); // Start my real site ends the demo: no later reset can reach what stays.
		} else {
			$state->reset();
		}
		/**
		 * A finish completed.
		 *
		 * @param array $report Report.
		 */
		do_action( 'wbcom_demo_finished', $report );
	}
}
