<?php
/**
 * Base class every provider extends: one product's sample content.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Provider contract.
 *
 * A provider creates its product's content only through that product's public services,
 * asks the roster for people and the timeline for dates, records every object it creates,
 * and removes objects through the product's own delete functions.
 */
abstract class Provider {

	/** Ledger types that are Media Library files (Context::attachment()). */
	public const PHOTOS = array( 'attachment', 'image', 'category_image', 'logo' );

	/**
	 * Loaded content, see content().
	 *
	 * @var array<int|string,mixed>|null
	 */
	private ?array $content = null;

	/**
	 * How a visitor gets going with this product, for a home page that shows steps: title, one line, then the steps.
	 *
	 * @return array<int,mixed> Empty when the product has none.
	 */
	public function how_to_start(): array {
		return (array) ( $this->content()['home']['steps'] ?? array() );
	}

	/**
	 * This provider's sample content: content/<id>.php, through the wbcom_demo_content filter so an add-on or a
	 * generated content pack can replace or extend it without touching the provider.
	 *
	 * @return array<int|string,mixed>
	 */
	protected function content(): array {
		if ( null === $this->content ) {
			$file = WBCOM_DEMO_DIR . 'content/' . $this->id() . '.php';
			$data = is_readable( $file ) ? require $file : array();
			// A demo with a niche (a store community) swaps in its own version of the keys its niche file sets.
			$niche = sanitize_key( (string) ( new State() )->get( 'niche' ) );
			$file  = WBCOM_DEMO_DIR . 'content/niches/' . $niche . '/' . $this->id() . '.php';
			if ( '' !== $niche && is_readable( $file ) ) {
				$data = array_replace( (array) $data, (array) require $file );
			}
			/**
			 * Sample content for one provider.
			 *
			 * @param array  $data Content, in the shape of content/<id>.php.
			 * @param string $id   Provider id.
			 */
			$this->content = (array) apply_filters( 'wbcom_demo_content', (array) $data, $this->id() );
		}
		return $this->content;
	}

	/**
	 * Pages besides the menu items that get the theme's full-width, no-sidebar layout (the Theme provider applies
	 * it), for example content pages that are not in the menu.
	 *
	 * @return int[] Page ids.
	 */
	public function layout_pages(): array {
		return array();
	}

	/**
	 * This provider's part of the designed home page, built once its content exists. All keys are optional:
	 * - 'hero': title, text, image (a media path), buttons (label, link), closing (the heading over the last
	 *   call to action) and cta (its button; the first button when not set) when this is the site's main product;
	 * - 'stats': counts to show under the hero, as [ count, label ];
	 * - 'sections': block markup, one entry per home page section, in order;
	 * - 'lead': used when this is the site's main product: 'opening' (block markup of its own first screen, in place of the
	 *   photo and the numbers), 'sections' (in place of the ones above) and 'skip' (ids of products to leave off the page).
	 *
	 * @param Context $ctx Context.
	 * @return array{hero?:array{title:string,text:string,image:string,buttons:array<int,array{0:string,1:string}>,closing?:string,cta?:array{0:string,1:string},links?:array<int,array{0:string,1:string}>},stats?:array<int,array{0:int,1:string}>,sections?:string[],more?:string[],lead?:array{opening:string,sections?:string[],skip?:string[]}}
	 */
	public function home( Context $ctx ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the contract passes it for providers that record what they add.
		return array();
	}

	/**
	 * Whether home() adds to the designed home page (for exact Review counts before anything is built).
	 */
	public function offers_home(): bool {
		return false;
	}

	/**
	 * A community platform (members, groups, activity): its home section follows the products' sections.
	 */
	public function community(): bool {
		return false;
	}

	/**
	 * Post types whose archive, taxonomy archives and single pages the theme shows without sidebars, on themes
	 * that keep a layout per type (Reign). A directory or catalogue brings its own columns, filters and map.
	 *
	 * @return string[] Post type names.
	 */
	public function full_width_archives(): array {
		return array();
	}

	/**
	 * Read the content again on next use (a content pack was added during this request).
	 */
	public function forget_content(): void {
		$this->content = null;
	}

	/** Bump when the contract changes; the registry skips providers on another version. */
	public const CONTRACT = 1;

	/**
	 * Unique id, e.g. "buddynext".
	 */
	abstract public function id(): string;

	/**
	 * Product name shown to the owner.
	 */
	abstract public function label(): string;

	/**
	 * Whether the product is active.
	 */
	abstract public function available(): bool;

	/**
	 * Active product version, '' when unknown.
	 */
	public function version(): string {
		return '';
	}

	/**
	 * Lowest product version this provider was tested with. Older versions are not offered.
	 */
	public function min_version(): string {
		return '';
	}

	/**
	 * Whether the active version is supported.
	 */
	public function supported(): bool {
		$min = $this->min_version();
		$ok  = '' === $min || '' === $this->version() || version_compare( $this->version(), $min, '>=' );
		/**
		 * Whether a provider may run on the active product version.
		 *
		 * @param bool     $ok       Supported.
		 * @param Provider $provider Provider.
		 */
		return (bool) apply_filters( 'wbcom_demo_provider_supported', $ok, $this );
	}

	/**
	 * Lucide icon id for the wizard.
	 */
	public function icon(): string {
		return 'plug';
	}

	/**
	 * One line: what the owner gets.
	 */
	abstract public function summary(): string;

	/**
	 * Label of the Pro extras when the Pro add-on is active, '' otherwise.
	 */
	public function pro_label(): string {
		return '';
	}

	/**
	 * Build order. Lower runs first; finish runs in reverse.
	 */
	public function order(): int {
		return 50;
	}

	/**
	 * What a build creates, for the review screen and Finish choices.
	 *
	 * @return array<string,array{0:int,1:string,2:string}> object_type => [count, kind, label]
	 */
	abstract public function plan(): array;

	/**
	 * Ordered step keys. Each step must finish well inside one request.
	 *
	 * @param Context $ctx Build context.
	 * @return string[]
	 */
	abstract public function steps( Context $ctx ): array;

	/**
	 * Run one step.
	 *
	 * @param string  $step Step key.
	 * @param Context $ctx  Build context.
	 */
	abstract public function run( string $step, Context $ctx ): void;

	/**
	 * Remove one recorded object through the product's own delete function.
	 *
	 * @param object $row Ledger row (object_type, object_id, meta).
	 * @return bool True when removed or already gone.
	 */
	abstract public function remove( object $row ): bool;

	/**
	 * The product's abilities namespace when it can set itself up and seed its own demo (AbilityDemo), or ''.
	 * Its own content in content/<id>.php stays the fallback for product versions without those abilities.
	 */
	public function ability_ns(): string {
		return '';
	}

	/**
	 * The product's seed-demo kind names mapped to this provider's ledger types, where they differ
	 * ("courses" => "course"), so guide() and home() find what the product seeded. '*' maps every other kind.
	 *
	 * @return array<string,string>
	 */
	public function ability_types(): array {
		return array();
	}

	/**
	 * What a build creates: the product's own dry run when it seeds itself, else plan().
	 *
	 * @return array<string,array{0:int,1:string,2:string}>
	 */
	final public function build_plan(): array {
		$ns = AbilityDemo::ns( $this );
		return '' !== $ns ? AbilityDemo::plan( $this, $ns ) : $this->plan();
	}

	/**
	 * Build steps: the product's setup and seed when it seeds itself, else steps().
	 *
	 * @param Context $ctx Build context.
	 * @return string[]
	 */
	final public function build_steps( Context $ctx ): array {
		return '' !== AbilityDemo::ns( $this ) ? AbilityDemo::steps() : $this->steps( $ctx );
	}

	/**
	 * Run one build step. True when the same step must run again (the product has more to seed).
	 *
	 * @param string  $step Step key.
	 * @param Context $ctx  Build context.
	 */
	final public function build_run( string $step, Context $ctx ): bool {
		$ns = AbilityDemo::ns( $this );
		if ( '' !== $ns && str_starts_with( $step, 'ability:' ) ) {
			return AbilityDemo::run( $this, $ns, $step, $ctx );
		}
		$this->run( $step, $ctx );
		return false;
	}

	/**
	 * Whether this row can be removed now. A row the product's own demo made needs its abilities; without them
	 * Finish keeps it waiting (and keeps the sample people who own it), like a row of an inactive product.
	 *
	 * @param object $row Ledger row.
	 */
	final public function removable( object $row ): bool {
		return $this->available() && ( ( AbilityDemo::BUILD !== $row->object_type && 'ability' !== ( $row->meta['via'] ?? '' ) ) || '' !== AbilityDemo::ns( $this ) );
	}

	/**
	 * Remove one ledger row: rows an ability build made go through the product's remove-demo.
	 *
	 * @param object $row Ledger row.
	 */
	final public function build_remove( object $row ): bool {
		if ( AbilityDemo::BUILD === $row->object_type || 'ability' === ( $row->meta['via'] ?? '' ) ) {
			// Decided by the row, never by today's settings: the provider's own remove() must not act on an id
			// the product recorded. Without the abilities the row stays, reported as not removed.
			$ns = AbilityDemo::ns( $this );
			return '' !== $ns && AbilityDemo::remove( $ns );
		}
		return $this->remove( $row );
	}

	/**
	 * The product's own sample items that take the names the idea promised, when it matters which ones do. Without it the AI
	 * gives each name to the item it suits.
	 *
	 * @param array<int|string,mixed> $content Content, in the product's own shape.
	 * @param array<string,mixed>     $brief   The idea the owner picked.
	 * @return array<string,string> Name in the sample => promised name.
	 */
	public function ai_promised( array $content, array $brief ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- for the products that need it.
		return array();
	}

	/**
	 * Before the product seeds its own demo (AbilityDemo): what the sample people need for it, such as a role.
	 *
	 * @param Context $ctx Context.
	 */
	public function seeding( Context $ctx ): void {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- for the products that need it.

	/**
	 * After the product seeded its own demo (AbilityDemo): what still has to change for it to read as a real site.
	 *
	 * @param Context $ctx Context.
	 */
	public function seeded( Context $ctx ): void {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- for the products that need it.

	/**
	 * Links only a signed-in member can use (messages, notifications), for the theme's member menu.
	 *
	 * @return array<int,array{title:string,url?:string,page_id?:int}>
	 */
	public function member_items(): array {
		return array();
	}

	/**
	 * Pages and menu items this product offers to the theme adapter. 'minor' keeps one out of the short footer list.
	 *
	 * @return array<int,array{title:string,url?:string,page_id?:int,minor?:bool}>
	 */
	public function menu_items(): array {
		return array();
	}

	/**
	 * How a visitor tries this product on the "Try the demo" page (Core\Guide). Keys: name, member_label,
	 * owner_points (3 strings), roles ([ key, user, label, points ]), member and owner (tour steps from
	 * guide_steps(); a member step's `as` names a role key), highlights (from guide_highlights()). Empty: no guide.
	 *
	 * @return array<string,mixed>
	 */
	public function guide(): array {
		return array();
	}

	/**
	 * Tour steps from a content `guide` list (key => [ icon, title, text, button ]) and their links. A key whose
	 * link is null is left out; `$extra` adds per-step keys (as, public, highlight).
	 *
	 * @param array<string,array<int,string>>   $text  Step text by key.
	 * @param array<string,string|null>         $links Step URL by key.
	 * @param array<string,array<string,mixed>> $extra Extra step keys by key.
	 * @return array<int,array<string,mixed>>
	 */
	protected static function guide_steps( array $text, array $links, array $extra = array() ): array {
		$out = array();
		foreach ( $text as $key => $t ) {
			if ( array_key_exists( $key, $links ) && null === $links[ $key ] ) {
				continue;
			}
			$out[] = array_merge(
				array(
					'icon'  => (string) ( $t[0] ?? 'arrow' ),
					'title' => (string) ( $t[1] ?? '' ),
					'text'  => (string) ( $t[2] ?? '' ),
					'go'    => (string) ( $t[3] ?? '' ),
					'url'   => (string) ( $links[ $key ] ?? '' ),
				),
				$extra[ $key ] ?? array()
			);
		}
		return $out;
	}

	/**
	 * Highlights from a content `guide` list ([ icon, title, text ]).
	 *
	 * @param array<int,array<int,string>> $items Items.
	 * @return array<int,array<string,string>>
	 */
	protected static function guide_highlights( array $items ): array {
		return array_map(
			static fn( array $i ): array => array(
				'icon'  => (string) ( $i[0] ?? 'tick' ),
				'title' => (string) ( $i[1] ?? '' ),
				'text'  => (string) ( $i[2] ?? '' ),
			),
			$items
		);
	}

	/**
	 * Page id this product would make a good front page, 0 for none.
	 */
	public function front_page(): int {
		return 0;
	}

	/**
	 * Optional verify issues after a finish (orphans the product can detect).
	 *
	 * @return string[]
	 */
	public function verify(): array {
		return array();
	}

	/**
	 * Hand kept items over to the site owner before the sample people who own them are removed
	 * (for example: a kept space is owned by a sample person).
	 *
	 * @param string[] $kept     Kept "provider:type" keys.
	 * @param int      $owner_id Site owner who runs Finish.
	 */
	public function handover( array $kept, int $owner_id ): void {}

	/**
	 * Records the product keeps on purpose after the demo is removed (an accounting ledger, a security
	 * audit log), named in the finish report so the owner is not surprised. The installer never deletes
	 * product rows directly; empty when the product keeps none.
	 */
	public function keeps_logs(): string {
		return '';
	}

	/**
	 * Content keys whose values the AI must not rewrite for this provider (on top of the shared list in
	 * Ai\Pack: slugs, images, types and similar).
	 *
	 * @return string[]
	 */
	public function ai_skip_keys(): array {
		return array();
	}

	/**
	 * Exact content values the AI must not rewrite: enums the product or this provider branches on, and text
	 * that must match fixed data (an address that matches map coordinates).
	 *
	 * @return string[]
	 */
	public function ai_keep(): array {
		return array();
	}

	/**
	 * Where this product's main items and their names are in its content: the list's key, then the key or index of the
	 * name in a row. An AI idea can promise an item of this product by name, and the build gives one exactly that name.
	 *
	 * @return array<int,string|int> Empty when an idea cannot name one.
	 */
	public function ai_names(): array {
		return array();
	}

	/**
	 * Fit the sample content a product passed for its own demo to an AI build, after its text was rewritten.
	 *
	 * @param array<int|string,mixed> $content Content, in the product's own shape.
	 * @param array<string,mixed>     $brief   The idea the owner picked.
	 * @return array<int|string,mixed>
	 */
	public function ai_fit( array $content, array $brief ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- for the products that need it.
		return $content;
	}

	/**
	 * The currency of an AI site's country.
	 *
	 * @param Context $ctx Context.
	 * @return string Three-letter code, '' when the site names no country.
	 */
	protected static function ai_currency( Context $ctx ): string {
		$country = (string) ( ( (array) $ctx->state->get( 'brief' ) )['country'] ?? '' );
		$code    = '' !== $country && class_exists( '\NumberFormatter' ) ? (string) ( new \NumberFormatter( 'en_' . $country, \NumberFormatter::CURRENCY ) )->getTextAttribute( \NumberFormatter::CURRENCY_CODE ) : '';
		return preg_match( '/^[A-Z]{3}$/', $code ) && 'XXX' !== $code ? $code : '';
	}

	/**
	 * Pictures the product ships for its own demo. In an AI build the home page and the pages can use one that shows the
	 * site's subject.
	 *
	 * @return string[] Full paths, inside the plugins folder.
	 */
	public function ai_pictures(): array {
		return array();
	}

	/**
	 * Settings that present this product at its best in a demo, applied before its content.
	 * Option name => value; an array value is merged into an array option; "transient:<name>" => null
	 * clears a one-time activation redirect. "Start my real site" keeps
	 * them, "Remove everything" restores the values the owner has not changed since.
	 *
	 * @return array<string,mixed>
	 */
	public function settings(): array {
		return array();
	}

	/**
	 * The ids a Pro product's list of switched-on extensions still misses, for settings() (which merges lists).
	 *
	 * @param string   $option Option with the list.
	 * @param string[] $ids    Extensions the demo shows.
	 * @return string[]
	 */
	protected static function missing_from( string $option, array $ids ): array {
		return array_values( array_diff( $ids, (array) get_option( $option, array() ) ) );
	}

	/**
	 * Whether this provider's settings need a fresh request before its content steps (a product that loads a
	 * component's code only on the request after it is turned on). WP-CLI, which runs the whole build in one
	 * process, starts a new one after such a settings step; the wizard runs each step in its own request anyway.
	 *
	 * @return bool
	 */
	public function reload_after_settings(): bool {
		return false;
	}

	/**
	 * One-time redirects the product sets when it is activated (to its own setup wizard), as transient names,
	 * or "option:<name>" for one kept in an option. Cleared when the owner opens this wizard, and again on build.
	 *
	 * @return string[]
	 */
	public function activation_redirects(): array {
		return array();
	}

	/**
	 * Clear this product's one-time activation redirects.
	 */
	public function clear_redirects(): void {
		foreach ( $this->activation_redirects() as $key ) {
			if ( str_starts_with( $key, 'option:' ) ) {
				delete_option( substr( $key, 7 ) );
			} else {
				delete_transient( $key );
			}
		}
	}

	/**
	 * Steps that walk a list in fixed-size batches ("people:0", "people:10", ...), sized from the list itself so a
	 * pack extended through wbcom_demo_content builds every item, not just the first steps' worth.
	 *
	 * @param string $prefix Step prefix; run() reads the offset after the colon.
	 * @param int    $count  Items in the list.
	 * @param int    $size   Items per step.
	 * @return string[]
	 */
	protected static function batches( string $prefix, int $count, int $size ): array {
		return array_map( static fn( int $i ): string => $prefix . ':' . $i, range( 0, max( 0, $count - 1 ), max( 1, $size ) ) );
	}

	/**
	 * A term's id, created and recorded when the site does not have it yet (an existing term is used as is and
	 * never recorded, so Finish leaves it).
	 *
	 * @param string  $name     Term name.
	 * @param string  $taxonomy Taxonomy.
	 * @param Context $ctx      Context.
	 * @param string  $slug     Slug to look up and create with; the name when empty.
	 * @param string  $type     Ledger object type.
	 * @param string  $kind     Ledger kind: setup (kept by Keep setup) or sample (removed with the sample content).
	 * @return int Term id, 0 when it could not be created.
	 */
	protected function ensure_term( string $name, string $taxonomy, Context $ctx, string $slug = '', string $type = 'term', string $kind = 'setup' ): int {
		$found = term_exists( '' !== $slug ? $slug : $name, $taxonomy );
		if ( is_array( $found ) ) {
			return (int) $found['term_id'];
		}
		$new = wp_insert_term( $name, $taxonomy, '' !== $slug ? array( 'slug' => $slug ) : array() );
		if ( is_wp_error( $new ) ) {
			return 0;
		}
		$ctx->record( $this->id(), $type, (int) $new['term_id'], $kind, array( 'taxonomy' => $taxonomy ) );
		return (int) $new['term_id'];
	}

	/**
	 * Remove a recorded term, but only while no content uses it (the owner may have used it since).
	 *
	 * @param int    $id       Term id.
	 * @param string $taxonomy Taxonomy.
	 */
	protected static function remove_unused_term( int $id, string $taxonomy ): bool {
		$term = '' !== $taxonomy ? get_term( $id, $taxonomy ) : null;
		if ( $term instanceof \WP_Term && 0 === (int) $term->count ) {
			wp_delete_term( $id, $taxonomy );
			clean_term_cache( $id, $taxonomy );
			return ! term_exists( $id, $taxonomy );
		}
		// Gone already, or in use by the owner's content since the build: either way not ours to delete.
		return true;
	}

	/**
	 * Settings a kept object needs: they stay on when everything else goes back.
	 *
	 * @param object $row Ledger row kept_for_owner() named.
	 * @return string[]
	 */
	public function settings_kept_with( object $row ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return array();
	}

	/**
	 * The name of a demo item the site's own people use now, or '' to remove it. Asked before each removal, after
	 * everything the demo put in it is gone: a space with a member's post, a menu with the owner's link, a page the
	 * owner edited, a photo on it. Such an item stays as the owner's own and is named in the report. An override may take
	 * the demo's own parts out of it, unless it is only asked; for a type it does not know it asks this method. Before a removal the sample content is still there: do not count it.
	 *
	 * @param object $row Ledger row.
	 * @param bool   $ask Only asking, for the list before a removal: change nothing.
	 */
	public function kept_for_owner( object $row, bool $ask = false ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found, Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- overrides use it.
		return in_array( $row->object_type, self::PHOTOS, true ) && self::photo_in_use( (int) $row->object_id ) ? __( 'photos on your pages', 'wbcom-demo-installer' ) : '';
	}

	/**
	 * Title of a page or post somebody saved after the demo was built, '' when it is as the demo made it.
	 *
	 * @param int $id Post id.
	 */
	protected static function edited_title( int $id ): string {
		$built = (string) ( new State() )->get( 'built_at' );
		$post  = get_post( $id );
		return $post && '' !== $built && $post->post_modified_gmt > $built ? $post->post_title : '';
	}

	/**
	 * Whether a demo photo is on a page or post written or edited since the build, or on anything else added since
	 * then, such as the owner's own product (main image or gallery). An older item counts when it was edited since
	 * and the demo did not make it. A draft never published has only a local date.
	 *
	 * @param int $id Attachment id.
	 */
	protected static function photo_in_use( int $id ): bool {
		global $wpdb;
		$built = (string) ( new State() )->get( 'built_at' );
		$file  = pathinfo( (string) get_attached_file( $id ), PATHINFO_FILENAME );
		if ( '' === $built || '' === $file ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ( '_thumbnail_id', '_product_image_gallery' ) WHERE p.post_status <> 'trash' AND ( ( p.post_type IN ( 'page', 'post' ) AND p.post_modified_gmt > %s ) OR ( p.post_type NOT IN ( 'page', 'post', 'revision', 'attachment' ) AND ( p.post_date_gmt > %s OR ( p.post_date_gmt = '0000-00-00 00:00:00' AND p.post_date > %s ) OR ( p.post_modified_gmt > %s AND NOT EXISTS ( SELECT 1 FROM %i l WHERE l.object_id = p.ID ) ) ) ) ) AND ( p.post_content LIKE %s OR FIND_IN_SET( %s, m.meta_value ) ) LIMIT 1",
				$wpdb->posts,
				$wpdb->postmeta,
				$built,
				$built,
				get_date_from_gmt( $built ), // time-ok: compared with post_date, which WordPress stores in site time.
				$built,
				Ledger::table(),
				'%/' . $wpdb->esc_like( $file ) . '%',
				(string) $id
			)
		);
	}

	/**
	 * Delete a post or attachment the demo made; true only when it is gone afterwards.
	 *
	 * @param int  $id         Post id.
	 * @param bool $attachment Delete as an attachment (files too).
	 */
	protected static function delete_post( int $id, bool $attachment = false ): bool {
		if ( ! get_post( $id ) ) {
			return true;
		}
		$attachment ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true );
		clean_post_cache( $id );
		return false === get_post_status( $id ); // Read again after the delete.
	}

	/**
	 * How many of these terms a build would create: the ones not on the site yet. Builds create a term only
	 * when it is missing, so Review counts the same way.
	 *
	 * @param array<string,string[]> $terms Taxonomy => term names.
	 */
	protected static function missing_terms( array $terms ): int {
		$n = 0;
		foreach ( $terms as $taxonomy => $names ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			foreach ( array_unique( $names ) as $name ) {
				$n += term_exists( $name, $taxonomy ) ? 0 : 1;
			}
		}
		return $n;
	}

	/**
	 * Ledger type of the items members share on the community feed (courses, events...), '' for none.
	 */
	public function share_type(): string {
		return '';
	}

	/**
	 * Post type of the shared items when they are posts, '' when the product keeps them in its own tables
	 * (it then overrides shareables()).
	 */
	public function share_post_type(): string {
		return '';
	}

	/**
	 * Up to three of this build's items for members to share on the feed: the first, middle and newest.
	 * Each: url, title, excerpt, image, author (user id), date (UTC). Only public items are shared.
	 *
	 * @param Context $ctx Context.
	 * @return array<int,array<string,mixed>> Each: url, title, excerpt, image, author, date; posts also id.
	 */
	public function shareables( Context $ctx ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- overrides may use it.
		$type  = $this->share_post_type();
		$items = array();
		foreach ( '' === $type ? array() : self::pick( Ledger::ids( $this->id(), $this->share_type() ) ) as $id ) {
			$post = get_post( $id );
			if ( $post && $type === $post->post_type && 'publish' === $post->post_status && is_post_publicly_viewable( $post ) && '' === $post->post_password ) {
				$items[] = array(
					'id'      => (int) $post->ID,
					'url'     => (string) get_permalink( $post ),
					'title'   => get_the_title( $post ),
					'excerpt' => '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content,
					'image'   => (string) get_the_post_thumbnail_url( $post, 'large' ),
					'author'  => (int) $post->post_author,
					'date'    => $post->post_date_gmt,
				);
			}
		}
		return $items;
	}

	/**
	 * The first, middle and last of a list, each once.
	 *
	 * @param int[] $ids Ids.
	 * @return int[]
	 */
	protected static function pick( array $ids ): array {
		$n = count( $ids );
		return $n ? array_values( array_unique( array( $ids[0], $ids[ intdiv( $n, 2 ) ], $ids[ $n - 1 ] ) ) ) : array();
	}

	/**
	 * Object types to remove only after everything else (e.g. a tag registry that counts posts).
	 *
	 * @return string[]
	 */
	public function late_types(): array {
		return array();
	}

	/**
	 * Called once at the start of every build/finish request, before steps run.
	 * Providers attach capture listeners here.
	 *
	 * @param Context $ctx Context.
	 */
	public function boot( Context $ctx ): void {}

	/**
	 * Labels for object types (Finish screen).
	 *
	 * @return array<string,string>
	 */
	public function type_labels(): array {
		$labels = array();
		$ns     = AbilityDemo::ns( $this );
		if ( '' !== $ns ) {
			return AbilityDemo::type_labels( $this, $ns ); // Never the dry run: status asks on every poll.
		}
		foreach ( $this->plan() as $type => $row ) {
			$labels[ $type ] = $row[2];
		}
		return $labels;
	}
}
