<?php
/**
 * Quiet mode: no mail while building or finishing, and never to a sample person.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Mail and notification suppression.
 *
 * Two layers:
 * 1. While a build or finish step runs, every wp_mail() is stopped (the step is short and admin-started).
 * 2. Always, mail whose recipients are all sample people is stopped. This catches mail a product queued
 *    in Action Scheduler during the build that fires later.
 */
final class QuietMode {

	/** Domain every sample person's address uses (reserved .invalid TLD, never deliverable). */
	public const DOMAIN = 'demo-people.invalid';

	/**
	 * Whether a step is running in this request.
	 *
	 * @var bool
	 */
	private static bool $active = false;

	/**
	 * Register the mail filter.
	 */
	public static function init(): void {
		add_filter( 'pre_wp_mail', array( self::class, 'filter_mail' ), 5, 2 );
	}

	/**
	 * Turn quiet mode on for the rest of this request (and the products' own switches).
	 */
	public static function on(): void {
		if ( self::$active ) {
			return;
		}
		self::$active = true;
		foreach ( self::product_filters() as $filter => $value ) {
			add_filter( $filter, $value ? '__return_true' : '__return_false', 999 );
		}
		// In-app notifications between sample people make their bells and notification pages look lived in;
		// nothing reaches a real user, and mail stays held by filter_mail().
		add_filter( 'buddynext_notification_should_send', array( self::class, 'only_sample_recipients' ), 999, 2 );
		add_filter( 'learnomy_suppress_notifications', array( self::class, 'suppress_unless_sample' ), 999, 3 );
		add_filter( 'wb_gam_before_evaluate', array( self::class, 'points_for_sample_only' ), 999, 2 );
		add_filter( 'pre_update_option_evnm_settings', array( self::class, 'without_defaults' ), 999, 2 );
	}

	/**
	 * Eventonomy fills in every default when its settings are saved, with the site's name of that moment as the sender of its
	 * emails: a demo's name would stay there. Defaults it did not have stored before are left out, so they keep following the site.
	 *
	 * @param mixed $value Settings to save.
	 * @param mixed $old   Settings stored now.
	 * @return mixed
	 */
	public static function without_defaults( $value, $old ) {
		if ( ! is_array( $value ) || ! class_exists( '\Eventonomy\Core\Settings' ) ) {
			return $value;
		}
		$defaults = \Eventonomy\Core\Settings::defaults();
		$had      = (array) ( Snapshot::before( 'evnm_settings' ) ?? $old );
		return array_filter( $value, static fn( $v, $key ): bool => array_key_exists( $key, $had ) || ! array_key_exists( $key, $defaults ) || $v !== $defaults[ $key ], ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * WB Gamification: the build runs as the site's owner, who would earn points for what it makes and lead the
	 * sample people on the leaderboard.
	 *
	 * @param mixed $proceed Whether to award.
	 * @param mixed $event   WBGam\Engine\Event.
	 */
	public static function points_for_sample_only( $proceed, $event ): bool {
		return (bool) $proceed && (bool) get_user_meta( (int) ( $event->user_id ?? 0 ), \WbcomDemo\Providers\People::FLAG, true );
	}

	/**
	 * Learnomy: keep in-app notifications for sample people only (a new review notified the site's admin and
	 * the course author, and those rows outlived Remove everything).
	 *
	 * @param mixed  $suppress Suppress already.
	 * @param string $type     Notification type.
	 * @param mixed  $user_id  Recipient.
	 */
	public static function suppress_unless_sample( $suppress, $type, $user_id ): bool {
		return (bool) $suppress || ! (bool) get_user_meta( (int) $user_id, \WbcomDemo\Providers\People::FLAG, true );
	}

	/**
	 * Products' own notification switches. Value is what the filter returns while quiet.
	 *
	 * @return array<string,bool>
	 */
	private static function product_filters(): array {
		return (array) apply_filters(
			'wbcom_demo_quiet_filters',
			array(
				'jetonomy_notification_should_send' => false,
				'wb_gam_email_enabled'              => false,
				// BuddyPress sends its own emails (friendship requests, group invites) through BP_PHPMailer, past
				// pre_wp_mail; routed through wp_mail() they reach filter_mail() like every other message.
				'bp_email_use_wp_mail'              => true,
			)
		);
	}

	/**
	 * BuddyNext notification filter while building: send only to sample people.
	 *
	 * @param mixed $send Whether to send.
	 * @param mixed $data Notification data, with recipient_id.
	 */
	public static function only_sample_recipients( $send, $data ): bool {
		$to = is_array( $data ) ? (int) ( $data['recipient_id'] ?? 0 ) : 0;
		return (bool) $send && $to > 0 && (bool) get_user_meta( $to, \WbcomDemo\Providers\People::FLAG, true );
	}

	/**
	 * Is quiet mode active in this request.
	 */
	public static function active(): bool {
		return self::$active;
	}

	/**
	 * Stop mail.
	 *
	 * @param null|bool           $short Short-circuit value from earlier filters.
	 * @param array<string,mixed> $atts  wp_mail() arguments.
	 * @return null|bool
	 */
	public static function filter_mail( $short, $atts ) {
		if ( null !== $short ) {
			return $short;
		}
		// Report the mail as handled (true), not failed: products then neither log an error
		// nor queue a retry that would fire after the build.
		if ( self::$active ) {
			return true;
		}
		$to = $atts['to'] ?? array();
		$to = is_array( $to ) ? $to : explode( ',', (string) $to );
		$to = array_filter( array_map( 'trim', $to ) );
		if ( ! $to ) {
			return null;
		}
		foreach ( $to as $address ) {
			if ( ! self::is_sample_address( $address ) ) {
				return null;
			}
		}
		return true;
	}

	/**
	 * Whether an address belongs to a sample person.
	 *
	 * @param string $address Address, possibly "Name <addr>".
	 */
	public static function is_sample_address( string $address ): bool {
		if ( preg_match( '/<([^>]+)>/', $address, $m ) ) {
			$address = $m[1];
		}
		return str_ends_with( strtolower( trim( $address ) ), '@' . self::DOMAIN );
	}
}
