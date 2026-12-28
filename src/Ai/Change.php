<?php
/**
 * What a change asked for in the Ask box would do: every setting with its old value, new value and place, and
 * whether the owner has to confirm it first. Decided here, never by the AI.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * One planned change.
 */
final class Change {

	/**
	 * Keys whose values never go to the AI service or the screen (payment keys, API keys, licence keys, passwords).
	 */
	public const SECRET = '/secret|token|password|passwd|api[_-]?key|private|webhook|licen[cs]e|salt|signature|credential/i';

	/**
	 * Settings screens of the products that name the place in words only.
	 */
	private const SCREENS = array(
		'eventonomy'      => 'eventonomy-settings',
		'jetonomy'        => 'jetonomy-settings',
		'learnomy'        => 'learnomy-settings',
		'listora'         => 'listora-settings',
		'career-board'    => 'wcb-settings',
		'connectpress'    => 'wpconnectpress-settings',
		'kanbanomy'       => 'kanbanomy-settings',
		'product-roadmap' => 'roadmap-settings',
	);

	/**
	 * The only settings changed without asking: how things look and how many show, found in the id and name. A setting
	 * this does not match waits for the owner, so a new or unknown one is safe by default.
	 */
	private const DISPLAY = '/per[_ -]?(page|row|slot)|column|layout|width|height|zoom|colou?r|accent|(date|time)[_ ]format|week[_ ]start|week starts|default[_ ](view|sort)|font|typograph|spacing|padding|margin|radius|border|excerpt|highlight|thumbnail|breadcrumb|sticky|alignment|\bstyle\b|_style(_|\b)|kudos_daily_limit/i';

	/**
	 * What makes a setting sensitive even when it looks like a display one, and the reason the owner reads. Looked for
	 * in the id, name and place.
	 */
	private const SENSITIVE = array(
		'money'   => '/pric(e|ing)|cost|budget|currenc|\btax|_tax|\bvat|payment|paypal|stripe|razorpay|gateway|checkout|\bfees?\b|_fees?(_|\b)|commission|payout|refund|billing|invoice|coupon|credits|wallet|business/i',
		'keys'    => '/secret|token|passw|\bapi|_api|_keys?(_|\b)|\bkeys?\b|webhook|licen[cs]e|credential|signature/i',
		'people'  => '/role|capabilit|public|visitor|show who|attendee|submission|messag|comment|report|permission|who can|who_can|creator|access|visib|privat|privac|guest|regist|reg_|sign.?up|\blog.?in|_login|\bjoin|invit|approv|moderat|publish|allow|verif|block|members.only|\bage_|min_age/i',
		'email'   => '/e-?mail|sender|smtp|from_name|from_address/i',
		'removes' => '/delet|remov|erase|uninstall|retention|keep .*history|expir|purge|anonymi|cleanup|trash|reset/i',
		'site'    => '/slug|permalink|front_page|on_front|homepage|modules?[._:]|features?[._:]|extensions?:|integrations?[_:]|performance|google_fonts|storage|bucket|cdn|cloud|provider|tracking|analytics|\bscripts?\b|_scripts?\b|_js\b|css|html|coming.?soon|maintenance/i',
	);

	/**
	 * The change, looked at without saving anything.
	 *
	 * @param \WP_Ability         $ability Ability.
	 * @param array<string,mixed> $input   Its input.
	 * @return array{input:array<string,mixed>,changes:array<int,array<string,mixed>>,sensitive:bool,why:string,known:bool}|\WP_Error Input without the AI's own confirm.
	 */
	public static function preview( \WP_Ability $ability, array $input ) {
		unset( $input['confirm'], $input['dry_run'] ); // The owner confirms, not the AI.
		$fields = (array) ( $ability->get_input_schema()['properties'] ?? array() );
		if ( str_ends_with( $ability->get_name(), '/compose-page' ) && isset( $fields['status'] ) ) {
			$input['status'] = 'draft'; // A new page is never public before the owner has seen it.
		}
		$out = array(
			'input'     => $input,
			'changes'   => array(),
			'sensitive' => true,
			'why'       => ! empty( ( (array) ( $ability->get_meta()['annotations'] ?? array() ) )['destructive'] ) ? __( 'This removes or replaces something on your site.', 'wbcom-demo-installer' ) : '',
			'known'     => false,
		);
		// Only a settings change that can be tried without saving is understood well enough to run on its own.
		if ( ! str_ends_with( $ability->get_name(), '/update-settings' ) || ! isset( $fields['dry_run'] ) ) {
			return $out;
		}
		$tried = $ability->execute( array( 'dry_run' => true ) + $input );
		if ( is_wp_error( $tried ) ) {
			return $tried;
		}
		$tried = json_decode( (string) wp_json_encode( $tried ), true );
		$rows  = self::rows( is_array( $tried ) ? $tried : array() );
		if ( null === $rows ) {
			return $out;
		}
		$why   = array();
		$ns    = strtok( $ability->get_name(), '/' );
		$marks = array_map( 'strval', array_filter( (array) ( $tried['needs_confirm'] ?? array() ), 'is_scalar' ) );
		foreach ( $rows as $row ) {
			$about  = self::about( $ns, $row['id'] );
			$label  = (string) ( $row['label'] ?? $about['label'] ?? '' );
			$where  = (string) ( $row['where'] ?? $about['where'] ?? $about['group'] ?? '' );
			$url    = (string) ( $about['link'] ?? $where );
			$secret = ! empty( $about['secret'] ) || ( preg_match( self::SECRET, $row['id'] ) && ! ( is_bool( $row['old'] ) && is_bool( $row['new'] ) ) ); // An on/off switch holds no key.
			$words  = $row['id'] . ' ' . $label . ' ' . $where . ' ' . ( $about['section'] ?? '' );
			$flag   = ! empty( $row['confirm'] ) || ! empty( $row['needs_confirm'] ) || ! empty( $about['confirm'] ) || ! empty( $about['needs_confirm'] ) || in_array( $row['id'], $marks, true );
			$kind   = $secret ? 'keys' : self::kind( $words );
			if ( '' === $kind && $flag ) {
				$kind = 'marked';
			}
			if ( '' === $kind && ! preg_match( self::DISPLAY, $row['id'] . ' ' . $label ) ) {
				$kind = 'other';
			}
			if ( '' === $kind && ! self::plain( $row['new'], $about ) ) {
				$kind = 'text';
			}
			if ( '' !== $kind ) {
				$why[ $kind ] = self::why( $kind );
			}
			$out['changes'][] = array(
				'label' => sanitize_text_field( '' !== $label ? $label : ucfirst( str_replace( array( '_', '-' ), ' ', $row['id'] ) ) ),
				'where' => preg_match( '#^https?://#', $where ) ? '' : sanitize_text_field( $where ),
				'url'   => str_starts_with( $url, admin_url() ) ? esc_url_raw( $url ) : ( isset( self::SCREENS[ $ns ] ) ? admin_url( 'admin.php?page=' . self::SCREENS[ $ns ] ) : '' ), // Only links into this site's admin.
				'old'   => $secret ? '[hidden]' : self::value( $row['old'], $about ),
				'new'   => $secret ? '[hidden]' : self::value( $row['new'], $about ),
			);
		}
		$out['known']     = true;
		$out['sensitive'] = (bool) $why;
		$out['why']       = implode( ' ', $why );
		return $out;
	}

	/**
	 * A change's input or result as the owner reads it: the page's name for its number, words for a choice's code.
	 *
	 * @param array<string|int,mixed> $input  Input or result, or part of it.
	 * @param array<string,mixed>     $schema Its schema, when there is one.
	 * @return array<string|int,mixed>
	 */
	public static function words( array $input, array $schema = array() ): array {
		$out = array();
		foreach ( $input as $key => $value ) {
			$field = (array) ( $schema['properties'][ $key ] ?? $schema['items'] ?? array() );
			$title = in_array( $key, array( 'post_id', 'page_id' ), true ) ? get_the_title( (int) $value ) : '';
			if ( '' !== $title ) {
				$key   = __( 'Page', 'wbcom-demo-installer' );
				$value = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) . ' (#' . (int) $value . ')';
			} elseif ( is_array( $value ) ) {
				$value = self::words( $value, $field );
			} elseif ( is_string( $value ) && ( isset( $field['enum'] ) || 'component' === $key || preg_match( '/^[a-z0-9]+(_[a-z0-9]+)+$/', $value ) ) ) {
				$value = ucfirst( str_replace( array( '_', '-' ), ' ', basename( $value ) ) );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * The settings a trial run says would change, in one shape: products name the list and the values differently.
	 *
	 * @param array<string,mixed> $tried The trial's answer.
	 * @return array<int,array<string,mixed>>|null Null when the answer is not understood.
	 */
	private static function rows( array $tried ): ?array {
		if ( is_array( $tried['previous'] ?? null ) && is_array( $tried['settings'] ?? null ) ) { // Jetonomy: two maps.
			$list = array();
			foreach ( $tried['settings'] as $id => $new ) {
				$list[] = array(
					'id'  => $id,
					'old' => $tried['previous'][ $id ] ?? null,
					'new' => $new,
				);
			}
		} else {
			$list = is_array( $tried['changed'] ?? null ) ? $tried['changed'] : ( $tried['changes'] ?? $tried['settings'] ?? null );
		}
		if ( ! is_array( $list ) ) {
			return null;
		}
		$out = array();
		foreach ( $list as $key => $row ) {
			$id  = is_array( $row ) ? ( $row['id'] ?? $row['key'] ?? ( is_string( $key ) ? $key : '' ) ) : '';
			$old = is_array( $row ) ? array_values( array_intersect( array( 'old', 'previous', 'from' ), array_keys( $row ) ) ) : array();
			$new = is_array( $row ) ? array_values( array_intersect( array( 'new', 'to' ), array_keys( $row ) ) ) : array();
			if ( '' === (string) $id || ! $old || ! $new ) {
				return null;
			}
			$row['id']  = (string) $id;
			$row['old'] = $row[ $old[0] ];
			$row['new'] = $row[ $new[0] ];
			if ( $row['old'] !== $row['new'] ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * How the product itself describes a setting (name, place, choices), from its settings list.
	 *
	 * @param string $ns Ability namespace.
	 * @param string $id Setting id.
	 * @return array<string,mixed>
	 */
	private static function about( string $ns, string $id ): array {
		$ability = wp_has_ability( $ns . '/get-settings' ) ? wp_get_ability( $ns . '/get-settings' ) : null;
		$fields  = $ability ? (array) ( $ability->get_input_schema()['properties'] ?? array() ) : array();
		if ( ! $ability || ( ! isset( $fields['keys'] ) && ! isset( $fields['search'] ) ) ) {
			return array();
		}
		$found = $ability->execute( isset( $fields['keys'] ) ? array( 'keys' => array( $id ) ) : array( 'search' => $id ) );
		$found = is_wp_error( $found ) ? array() : (array) json_decode( (string) wp_json_encode( $found ), true );
		$lists = array( array( array(), $found['settings'] ?? $found['items'] ?? array() ) );
		foreach ( (array) ( $found['sections'] ?? array() ) as $section ) { // Reign: settings inside sections, which have the place.
			$lists[] = array( array_intersect_key( (array) $section, array_flip( array( 'where', 'link' ) ) ), $section['settings'] ?? array() );
		}
		foreach ( $lists as list( $place, $list ) ) {
			foreach ( (array) $list as $item ) {
				if ( is_array( $item ) && in_array( $id, array( $item['id'] ?? null, $item['key'] ?? null ), true ) ) {
					return $item + $place;
				}
			}
		}
		return array();
	}

	/**
	 * Which kind of sensitive setting this is; empty when no word says so.
	 *
	 * @param string $words Id, name and place.
	 */
	private static function kind( string $words ): string {
		foreach ( self::SENSITIVE as $kind => $pattern ) {
			if ( preg_match( $pattern, $words ) ) {
				return $kind;
			}
		}
		return '';
	}

	/**
	 * Whether a new value is safe to save without asking: the product describes the setting, and the value is on or
	 * off, a number, a colour or one of its choices. Free text could carry a link or code the owner never wrote.
	 *
	 * @param mixed               $value New value.
	 * @param array<string,mixed> $about The product's description of the setting.
	 */
	private static function plain( $value, array $about ): bool {
		if ( ! $about ) {
			return false;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || ( is_string( $value ) && ( is_numeric( $value ) || sanitize_hex_color( $value ) ) ) ) {
			return true;
		}
		$choices = array_map( static fn( $c ) => is_array( $c ) ? ( $c['value'] ?? null ) : $c, (array) ( $about['choices'] ?? array() ) );
		return is_string( $value ) && in_array( $value, array_map( static fn( $c ) => is_scalar( $c ) ? (string) $c : null, $choices ), true );
	}

	/**
	 * What a sensitive change means for the site.
	 *
	 * @param string $kind Kind.
	 */
	private static function why( string $kind ): string {
		return array(
			'money'   => __( 'This affects payments, prices or tax.', 'wbcom-demo-installer' ),
			'keys'    => __( 'This changes a key or a password. The service behind it stops working if the new one is wrong.', 'wbcom-demo-installer' ),
			'people'  => __( 'This changes who can join, see or post on your site.', 'wbcom-demo-installer' ),
			'email'   => __( 'This changes the emails your members get.', 'wbcom-demo-installer' ),
			'removes' => __( 'This can remove content or history for good.', 'wbcom-demo-installer' ),
			'site'    => __( 'This changes your site\'s addresses, pages, features, code or outside services.', 'wbcom-demo-installer' ),
			'other'   => __( 'This changes how your site works, not only how it looks.', 'wbcom-demo-installer' ),
			'text'    => __( 'Read the new value: it is saved as it is written here.', 'wbcom-demo-installer' ),
		)[ $kind ] ?? __( 'The product asks for your confirmation before this change.', 'wbcom-demo-installer' );
	}

	/**
	 * A value in the owner's words: a choice by its name, on or off, a list joined.
	 *
	 * @param mixed               $value Value.
	 * @param array<string,mixed> $about The product's description of the setting.
	 */
	private static function value( $value, array $about ): string {
		foreach ( (array) ( $about['choices'] ?? array() ) as $choice ) {
			if ( is_array( $choice ) && is_scalar( $value ) && isset( $choice['value'], $choice['label'] ) && (string) $choice['value'] === (string) $value ) {
				return sanitize_text_field( (string) $choice['label'] );
			}
		}
		if ( is_bool( $value ) || in_array( $about['type'] ?? '', array( 'boolean', 'toggle' ), true ) ) {
			return $value ? __( 'On', 'wbcom-demo-installer' ) : __( 'Off', 'wbcom-demo-installer' );
		}
		if ( null === $value || '' === $value || array() === $value ) {
			return __( '(empty)', 'wbcom-demo-installer' );
		}
		if ( is_array( $value ) && array_is_list( $value ) && array_filter( $value, 'is_scalar' ) === $value ) {
			return implode( ', ', array_map( static fn( $v ): string => self::value( $v, $about ), $value ) );
		}
		// As it is, code included: the owner confirms what is saved. The screen escapes it.
		return is_array( $value ) ? (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $value;
	}
}
