<?php
/**
 * WP Sell Services: freelancers selling services with packages, orders from buyers and reviews.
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
 * Sell Services provider. Uses VendorService, ServiceManager, the standalone order provider,
 * OrderService and ReviewService.
 */
final class SellServices extends Provider {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'sellservices';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WP Sell Services';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return defined( 'WPSS_VERSION' ) && class_exists( '\WPSellServices\Services\ServiceManager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return defined( 'WPSS_VERSION' ) ? (string) WPSS_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function min_version(): string {
		return '1.9.3'; // Latest release; the site check updates an older copy.
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'store';
	}

	/**
	 * {@inheritDoc}
	 */
	public function share_type(): string {
		return 'service';
	}

	/**
	 * {@inheritDoc}
	 */
	public function share_post_type(): string {
		return 'wpss_service';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 60;
	}

	/**
	 * {@inheritDoc}
	 */
	public function ai_names(): array {
		return array( 'services', 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function pro_label(): string {
		return defined( 'WPSS_PRO_VERSION' ) ? __( 'Pro add-on active', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function summary(): string {
		return sprintf(
			/* translators: %d: services */
			__( '%d services from sample freelancers with packages, completed orders from buyers and reviews', 'wbcom-demo-installer' ),
			count( $this->content()['services'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function activation_redirects(): array {
		return array( 'wpss_activation_redirect' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings(): array {
		$settings = array(
			'wpss_setup_wizard_completed' => time(),
		);
		// The plugin's own short checkout for digital work (name, email, country): street, city and postcode are
		// a reason to abandon a services checkout, and a visitor trying the demo should reach Test Gateway at once.
		if ( function_exists( 'wpss_get_digital_billing_field_preset' ) ) {
			$settings['wpss_billing_field_settings'] = array( 'enabled' => wpss_get_digital_billing_field_preset() );
		}
		return $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function plan(): array {
		return array(
			'term'       => array( self::missing_terms( array( 'wpss_service_category' => array_column( $this->content()['services'], 2 ) ) ), 'setup', __( 'service categories', 'wbcom-demo-installer' ) ),
			'service'    => array( count( $this->content()['services'] ), 'sample', __( 'services', 'wbcom-demo-installer' ) ),
			'order'      => array( $this->order_count(), 'sample', __( 'orders', 'wbcom-demo-installer' ) ),
			'attachment' => array( count( $this->content()['services'] ), 'sample', __( 'service images', 'wbcom-demo-installer' ) ),
			'review'     => array( $this->order_count( true ), 'sample', __( 'reviews', 'wbcom-demo-installer' ) ),
		);
	}

	/**
	 * Services whose seller gets enough completed, reviewed orders to reach Sell Services' Rising level
	 * (5 completed orders, 3 reviews, 4.0 or better): the first and the fourth, so the marketplace shows
	 * New and Rising sellers side by side instead of every card reading "New vendor".
	 */
	private const RISING = array( 0, 3 );

	/**
	 * The orders orders() places, in order: [ service position, buyer roster index, reviewed ]. One or two per
	 * service from the buyers (five for a Rising seller), never by the service's own seller. plan() counts the same list.
	 *
	 * @return array<int,array{0:int,1:int,2:bool}>
	 */
	private function order_plan(): array {
		$buyers = People::indexes( 'buyer' );
		$total  = count( $buyers );
		$out    = array();
		foreach ( array_values( $this->content()['services'] ) as $k => $s ) {
			$want = in_array( $k, self::RISING, true ) ? 5 : 1 + $k % 2;
			$made = 0;
			for ( $o = 0; $o < $total && $made < $want; $o++ ) {
				$buyer = $buyers[ ( $k + $o ) % $total ];
				if ( $buyer === $s[0] ) {
					continue;
				}
				$out[] = array( $k, $buyer, $made < ( in_array( $k, self::RISING, true ) ? 3 : 1 ) );
				++$made;
			}
		}
		return $out;
	}

	/**
	 * How many orders (or reviewed orders) orders() places.
	 *
	 * @param bool $reviewed Count only the reviewed ones.
	 */
	private function order_count( bool $reviewed = false ): int {
		return count( array_filter( $this->order_plan(), static fn( array $o ): bool => ! $reviewed || $o[2] ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Context $ctx See parent.
	 */
	public function steps( Context $ctx ): array {
		return array( 'vendors', 'orders' );
	}

	/**
	 * Run a step.
	 *
	 * @param string  $step Step.
	 * @param Context $ctx  Context.
	 */
	public function run( string $step, Context $ctx ): void {
		'orders' === $step ? $this->orders( $ctx ) : $this->vendors( $ctx );
	}

	/**
	 * WP Sell Services keeps its own copy of the site title (general > platform name, set on activation) and shows it
	 * on marketplace screens. When the build gave the site the owner's own name and that copy still holds the old
	 * title, follow the new name; a platform name the owner chose stays untouched (issue #4).
	 *
	 * @param Context $ctx Context.
	 */
	private function platform_name( Context $ctx ): void {
		$old = \WbcomDemo\Core\Snapshot::before( 'blogname' );
		if ( ! $ctx->state->get( 'own_name' ) || ! is_string( $old ) ) {
			return;
		}
		$general = get_option( 'wpss_general' );
		if ( ! is_array( $general ) || ( $general['platform_name'] ?? '' ) !== $old ) {
			return;
		}
		$general['platform_name'] = (string) get_option( 'blogname' );
		\WbcomDemo\Core\Snapshot::write( 'wpss_general', $general );
	}

	/**
	 * Vendors and their services.
	 *
	 * @param Context $ctx Context.
	 */
	private function vendors( Context $ctx ): void {
		$this->platform_name( $ctx );
		$vendors  = new \WPSellServices\Services\VendorService();
		$services = new \WPSellServices\Services\ServiceManager();
		$done     = array();
		foreach ( $this->content()['services'] as $i => $s ) {
			list( $who, $title, $cat, $base, $desc, $image ) = $s;
			$vendor = $ctx->person( $who );
			if ( ! isset( $done[ $vendor ] ) ) {
				// "Member since" on the seller card reads the profile's created_at: the sample person's join date, not today.
				$since = (string) get_userdata( $vendor )->user_registered;
				$join  = static fn( $data ) => array( 'created_at' => $since ) + (array) $data;
				add_filter( 'wpss_pre_vendor_register', $join );
				$vendors->register( $vendor, array( 'status' => 'active' ) );
				remove_filter( 'wpss_pre_vendor_register', $join );
				update_user_meta( $vendor, '_wpss_vendor_since', $since );
				$p = $ctx->profile( $vendor );
				if ( method_exists( $vendors, 'update_profile' ) ) {
					$vendors->update_profile(
						$vendor,
						array(
							'tagline' => $p['headline'] ?? '',
							'bio'     => sprintf( '%s based in %s.', $p['job'] ?? '', $p['location'] ?? '' ),
							'country' => substr( (string) ( $p['location'] ?? '' ), -2 ),
						)
					);
				}
				$done[ $vendor ] = true;
			}
			$term = $this->ensure_term( $cat, 'wpss_service_category', $ctx );
			$icon = (string) ( $this->content()['icons'][ $cat ] ?? '' );
			if ( $term && '' !== $icon && ! get_term_meta( $term, '_wpss_icon', true ) ) {
				update_term_meta( $term, '_wpss_icon', $icon ); // Without one every category shows the same folder.
			}
			// Sell Services publishes only marketplace-ready services, and that includes an image.
			$thumb = $ctx->attachment( $image, $vendor, $this->id() );
			\WbcomDemo\Core\Clock::set( $ctx->date( $i, count( $this->content()['services'] ), 70 ) );
			$id = $services->create(
				array(
					'title'      => $title,
					'content'    => wpautop( $desc ),
					'excerpt'    => $desc,
					'author'     => $vendor,
					'categories' => $term ? array( $term ) : array(),
					'packages'   => array(
						array(
							'name'          => 'Basic',
							'description'   => 'Everything you need to get started.',
							'price'         => $base,
							'delivery_days' => 3,
							'revisions'     => 1,
						),
						array(
							'name'          => 'Standard',
							'description'   => 'The popular choice.',
							'price'         => $base * 2,
							'delivery_days' => 5,
							'revisions'     => 3,
						),
						array(
							'name'          => 'Premium',
							'description'   => 'The full package with priority support.',
							'price'         => $base * 3,
							'delivery_days' => 7,
							'revisions'     => 5,
						),
					),
					'gallery'    => $thumb ? array( $thumb ) : array(),
					'status'     => 'publish',
				)
			);
			\WbcomDemo\Core\Clock::reset();
			if ( ! $id ) {
				$ctx->warn( $this->id(), 'service ' . $title, 'not created' );
				continue;
			}
			if ( 'publish' !== get_post_status( $id ) ) {
				$why = function_exists( 'wpss_get_service_publish_errors' ) ? wpss_get_service_publish_errors( (int) $id ) : array();
				$ctx->warn( $this->id(), 'service ' . $title, 'saved as ' . get_post_status( $id ) . ( $why ? ': ' . implode( ' ', $why ) : '' ) );
			}
			$date = $ctx->date( $i, count( $this->content()['services'] ), 70 );
			wp_update_post(
				array(
					'ID'            => $id,
					// time-ok: WordPress stores this field in site time beside its _gmt column; the build works in UTC.
					'post_date'     => get_date_from_gmt( $date ),
					'post_date_gmt' => $date,
					'edit_date'     => true,
				)
			);
			$ctx->record( $this->id(), 'service', (int) $id, 'sample', array( 'vendor' => $vendor ) );
		}
	}

	/**
	 * Buyers order services; most orders are completed and reviewed.
	 *
	 * @param Context $ctx Context.
	 */
	private function orders( Context $ctx ): void {
		if ( ! class_exists( '\WPSellServices\Integrations\Standalone\StandaloneOrderProvider' ) ) {
			return;
		}
		$provider = new \WPSellServices\Integrations\Standalone\StandaloneOrderProvider();
		$orders   = new \WPSellServices\Services\OrderService();
		$reviews  = new \WPSellServices\Services\ReviewService();
		$repo     = class_exists( '\WPSellServices\Database\Repositories\OrderRepository' ) ? new \WPSellServices\Database\Repositories\OrderRepository() : null;
		$texts    = array( 'Clear communication and delivered early. Would hire again.', 'Exactly what we needed, thank you!', 'Great quality and very patient with my changes.' );
		$path     = array( 'pending_requirements', 'in_progress', 'pending_approval', 'completed' );
		$was      = get_current_user_id();
		// Each order's placed, started and completed times, so sellers do not all read "Last delivery: seconds ago".
		// Sell Services 1.9.3+ stamps every order column through wpss_order_timestamp; older versions keep "now".
		/**
		 * Order column => UTC time for the order being made.
		 *
		 * @var array<string,string> $at
		 */
		$at    = array();
		$stamp = static function ( $now, $field ) use ( &$at ) {
			return $at[ $field ] ?? $now;
		};
		add_filter( 'wpss_order_timestamp', $stamp, 10, 2 );
		// Those completions are days to weeks old, past the review window; the sample buyers review them anyway.
		add_filter( 'wpss_review_window_days', '__return_zero' );
		$services = Ledger::ids( $this->id(), 'service' );
		$sellers  = array();
		$n        = array();
		foreach ( $this->order_plan() as list( $k, $slot, $reviewed ) ) {
			$service_id = (int) ( $services[ $k ] ?? 0 );
			$buyer      = $ctx->person( $slot ); // The buyer's roster slot; a taken demo login falls to the next person.
			$seller     = (int) get_post_field( 'post_author', $service_id );
			if ( ! $service_id || ! $buyer || $seller === $buyer ) {
				continue;
			}
			$o       = $n[ $k ] ?? 0;
			$n[ $k ] = $o + 1;
			// Placed after the service went live, then started and completed a little later, never in the future.
			$seq                = $k * 6 + $o;
			$at['created_at']   = $ctx->after( (string) get_post_field( 'post_date_gmt', $service_id ), $seq );
			$at['started_at']   = $ctx->after( $at['created_at'], $seq + 1 );
			$at['completed_at'] = $ctx->after( $ctx->after( $at['started_at'], $seq + 2 ), $seq + 3 );
			wp_set_current_user( $buyer );
			$order = $provider->create_order(
				array(
					'service_id'     => $service_id,
					'package_id'     => 0,
					'customer_id'    => $buyer,
					'payment_method' => 'test', // As WP Sell Services' own seeder: from 2.0 any other method is real money and turns the Test gateway off.
					'subtotal'       => (float) get_post_meta( $service_id, '_wpss_starting_price', true ),
				)
			);
			if ( ! $order ) {
				$ctx->warn( $this->id(), 'order', 'not created' );
				continue;
			}
			$order_id = (int) $order->id;
			$ctx->record( $this->id(), 'order', $order_id, 'sample', array( 'buyer' => $buyer ) );
			wp_set_current_user( $was );
			// Paid through Sell Services' own payment step, so the order earns: without it every row read "No earnings"
			// beside the seller's total. It moves the order on to the brief or the work; the walk continues from there.
			if ( $provider->mark_as_paid( $order_id, 'demo-' . $order_id, 'test' ) ) {
				if ( $repo ) {
					// The payment step stamps "now"; the sample order was paid when it was placed, weeks ago.
					$repo->update(
						$order_id,
						array(
							'paid_at'    => $at['created_at'],
							'started_at' => $at['started_at'],
						)
					);
				}
				$now  = (string) ( wpss_get_order( $order_id )->status ?? '' );
				$from = array_search( $now, $path, true );
				$walk = false === $from ? $path : array_slice( $path, (int) $from + 1 );
			} else {
				$ctx->warn( $this->id(), 'order payment', 'refused' );
				$walk = $path;
			}
			// The natural path an order takes: brief received, worked on, delivered, accepted.
			foreach ( $walk as $status ) {
				if ( ! $orders->update_status( $order_id, $status ) ) {
					$ctx->warn( $this->id(), 'order status ' . $status, 'refused' );
					break;
				}
			}
			$sellers[ $seller ] = true;
			wp_set_current_user( $buyer );
			if ( $reviewed ) {
				$review = $reviews->create(
					$order_id,
					$buyer,
					array(
						'rating'  => 5 - ( $k + $o ) % 2,
						'content' => $texts[ ( $k + $o ) % count( $texts ) ],
					)
				);
				if ( ! $review ) {
					$ctx->warn( $this->id(), 'review', 'not created' );
				} else {
					$ctx->record( $this->id(), 'review', (int) $review->id, 'sample', array( 'order' => $order_id ) );
					// Written a little after the order completed, not at build time.
					( new \WPSellServices\Database\Repositories\ReviewRepository() )->update( (int) $review->id, array( 'created_at' => $ctx->after( $at['completed_at'], $seq + 4 ) ) );
				}
			}
		}
		remove_filter( 'wpss_order_timestamp', $stamp, 10 );
		remove_filter( 'wpss_review_window_days', '__return_zero' );
		wp_set_current_user( $was );
		// Levels follow the orders and reviews just made (Sell Services recalculates on completion, before the reviews).
		if ( class_exists( '\WPSellServices\Services\SellerLevelService' ) ) {
			$levels = new \WPSellServices\Services\SellerLevelService();
			foreach ( array_keys( $sellers ) as $seller ) {
				$levels->recalculate( (int) $seller );
			}
		}
	}

	/**
	 * The sample people's orders, reviews and wallet rows go with them: Sell Services keeps a deleted member's shared
	 * records by default, for the other party's accounts.
	 *
	 * @param Context $ctx Context.
	 */
	public function boot( Context $ctx ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the shared signature.
		add_filter( 'wpss_cascade_preserve_shared_records', static fn( $keep, $user_id ) => $keep && ! get_user_meta( (int) $user_id, People::FLAG, true ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function keeps_logs(): string {
		return __( 'WP Sell Services keeps its audit log as a record of what the marketplace did, with no names in it.', 'wbcom-demo-installer' );
	}

	/**
	 * Remove one object.
	 *
	 * @param object $row Ledger row.
	 */
	public function remove( object $row ): bool {
		$id = (int) $row->object_id;
		switch ( $row->object_type ) {
			case 'term':
				return self::remove_unused_term( $id, 'wpss_service_category' );
			case 'attachment':
				return self::delete_post( $id, true );
			case 'service':
				return self::delete_post( $id );
			case 'order':
			case 'review':
				// Orders and their reviews are removed with the buyer (Sell Services cascades orders, reviews and wallet rows on user delete).
				return true;
		}
		return true;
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
		if ( ! function_exists( 'wpss_get_page_url' ) ) {
			return array();
		}
		$t        = $this->content()['guide'];
		$services = Ledger::ids( $this->id(), 'service' );
		$browse   = (string) wpss_get_page_url( 'services_page' );
		$first    = $services ? (string) get_permalink( (int) min( $services ) ) : $browse;
		$board    = (string) wpss_get_page_url( 'dashboard' );
		$buyer    = People::user_id( 'buyer' );
		// The seller of the first service, so the switch lands on someone with orders to deliver.
		$seller = People::user_id( 'vendor', (int) ( $this->content()['services'][0][0] ?? -1 ) );
		$admin  = static fn( string $page ): string => admin_url( 'admin.php?page=' . $page );
		return array(
			'name'         => $t['name'],
			'tab'          => $t['tab'],
			'member_label' => $t['member_label'],
			'owner_points' => $t['owner_points'],
			'roles'        => array(
				array(
					'key'    => 'buyer',
					'user'   => $buyer,
					'label'  => $t['roles']['buyer'][0],
					'points' => $t['roles']['buyer'][1],
				),
				array(
					'key'    => 'seller',
					'user'   => $seller,
					'label'  => $t['roles']['seller'][0],
					'points' => $t['roles']['seller'][1],
				),
			),
			'member'       => self::guide_steps(
				$t['member'],
				array(
					'browse' => $browse,
					'order'  => $first,
					'pay'    => $first,
					'follow' => $board,
					'sell'   => $board,
				),
				array(
					'browse' => array(
						'public' => true,
						'as'     => 'buyer',
					),
					'order'  => array(
						'public' => true,
						'as'     => 'buyer',
					),
					'pay'    => array(
						'as'        => 'buyer',
						'highlight' => true,
					),
					'follow' => array( 'as' => 'buyer' ),
					'sell'   => array( 'as' => 'seller' ),
				)
			),
			'owner'        => self::guide_steps(
				$t['owner'],
				array(
					'orders'      => $admin( 'wpss-orders' ),
					'vendors'     => $admin( 'wpss-vendors' ),
					'withdrawals' => $admin( 'wpss-withdrawals' ),
					'payments'    => $admin( 'wpss-settings&tab=payments' ),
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
	 * A services marketplace: the hero, service and category counts, search, categories and the newest services
	 * in WP Sell Services' own blocks.
	 *
	 * @param Context $ctx See parent.
	 */
	public function home( Context $ctx ): array {
		if ( ! function_exists( 'wpss_get_page_url' ) ) {
			return array();
		}
		$h      = (array) ( $this->content()['home'] ?? array() );
		$browse = (string) wpss_get_page_url( 'services_page' );
		$sell   = (string) wpss_get_page_url( 'become_vendor' );
		$cats   = array( 'maxItems' => 4 ); // One row.
		$grid   = array(
			'perPage'        => 3,
			'showPagination' => false,
		);
		$block  = static fn( string $name, array $attrs = array() ): string => get_comment_delimited_block_content( $name, $attrs, '' );
		// The three sellers with the most services on offer; on a tie the earliest, since the newest are in the services row.
		$listed = get_posts(
			array(
				'post_type'   => 'wpss_service',
				'numberposts' => 50,
				'order'       => 'ASC',
			)
		);
		$offers = array_count_values( array_map( 'intval', wp_list_pluck( $listed, 'post_author' ) ) );
		arsort( $offers );
		$sellers = array_map(
			static fn( int $id ): string => $block(
				'wpss/seller-card',
				array(
					'userId'       => $id,
					'showServices' => false,
					'showStats'    => false, // A new seller has no response time yet, and the row would say N/A.
				)
			),
			array_slice( array_keys( $offers ), 0, 3 )
		);
		return array(
			'hero'     => array(
				'title'   => (string) $h['title'],
				'text'    => (string) $h['text'],
				'image'   => (string) $h['image'],
				'buttons' => $sell ? array( array( (string) $h['browse'], $browse ), array( (string) $h['sell'], $sell ) ) : array( array( (string) $h['browse'], $browse ) ),
				'closing' => (string) $h['closing'],
				'cta'     => $sell ? array( (string) $h['sell'], $sell ) : array(),
			),
			'stats'    => array(
				array( (int) ( wp_count_posts( 'wpss_service' )->publish ?? 0 ), __( 'services', 'wbcom-demo-installer' ) ),
				array(
					(int) wp_count_terms(
						array(
							'taxonomy'   => 'wpss_service_category',
							'hide_empty' => true,
						)
					),
					__( 'categories', 'wbcom-demo-installer' ),
				),
			),
			'sections' => array(
				Blocks::head( (string) $h['popular'][0], (string) $h['popular'][1], (string) $h['all'], $browse )
					. get_comment_delimited_block_content( 'wpss/service-grid', $grid, '' ),
			),
			// A marketplace opens with its people: the search, then sellers to hire.
			'lead'     => array(
				'skip'     => array( 'mediaverse' ),
				'opening'  => Blocks::intro( (string) $h['title'], (string) $h['text'] ) . Blocks::narrow( $block( 'wpss/service-search' ) ) . Blocks::columns( $sellers ),
				'sections' => array(
					Blocks::head( (string) $h['topics'][0], (string) $h['topics'][1], (string) $h['all'], $browse ) . $block( 'wpss/service-categories', $cats ),
					Blocks::head( (string) $h['popular'][0], (string) $h['popular'][1] ) . $block( 'wpss/service-grid', $grid ),
				),
			),
			'more'     => array(
				Blocks::split(
					Blocks::head( (string) $h['cats'][0], (string) $h['cats'][1] ),
					get_comment_delimited_block_content( 'wpss/service-search', array(), '' )
				)
					. get_comment_delimited_block_content( 'wpss/service-categories', $cats, '' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_items(): array {
		$url = function_exists( 'wpss_get_page_url' ) ? (string) wpss_get_page_url( 'services_page' ) : '';
		return $url
			? array(
				array(
					'title' => __( 'Services', 'wbcom-demo-installer' ),
					'url'   => $url,
				),
			)
			: array();
	}
}
