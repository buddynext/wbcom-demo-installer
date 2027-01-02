<?php
/**
 * The one place the installer talks to an AI model: WordPress core's AI client and the connectors the owner set up.
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Core AI only (owner, 10 November 2026): Settings > Connectors holds the owner's own key for Anthropic, Google or
 * OpenAI and core passes it to `wp_ai_client_prompt()`. No adapters, keys or settings of our own.
 */
final class Assistant {

	/**
	 * Seconds one request may take; a build step must finish well inside one PHP request.
	 */
	private const TIMEOUT = 90;

	/**
	 * Whether a connector can generate text on this site right now.
	 */
	public static function available(): bool {
		$ok = function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai()
			&& true === wp_ai_client_prompt( 'ping' )->is_supported_for_text_generation();
		/**
		 * Filter whether the AI site builder is offered (lab tests answer through wbcom_demo_ai_pre_json).
		 *
		 * @param bool $ok Whether a core AI connector can generate text.
		 */
		return (bool) apply_filters( 'wbcom_demo_ai_available', $ok );
	}

	/**
	 * What the site check shows about AI.
	 *
	 * @return array{available:bool,connectors:string[],url:string,manage:bool}
	 */
	public static function overview(): array {
		$names = array();
		if ( function_exists( 'wp_get_connectors' ) ) {
			foreach ( wp_get_connectors() as $connector ) {
				if ( 'ai_provider' === $connector['type'] && self::connected( $connector ) ) {
					$names[] = (string) $connector['name'];
				}
			}
		}
		return array(
			'available'  => self::available(),
			'connectors' => $names,
			// Connectors arrived in WordPress 7.0; older sites get no link (the card says to update).
			'url'        => function_exists( 'wp_get_connectors' ) ? admin_url( 'options-connectors.php' ) : '',
			'manage'     => current_user_can( 'manage_options' ),
		);
	}

	/**
	 * Whether a connector can answer: its plugin is active and a key is saved, defined or in the environment.
	 * Only whether the key is empty is checked; it is never read further.
	 *
	 * @param array<string,mixed> $connector A core connector.
	 */
	private static function connected( array $connector ): bool {
		$auth = (array) ( $connector['authentication'] ?? array() );
		if ( empty( $connector['plugin']['is_active'] ) ) {
			return false;
		}
		if ( 'api_key' !== ( $auth['method'] ?? 'api_key' ) ) {
			return true; // Another sign-in method: core and the provider plugin decide.
		}
		$setting  = (string) ( $auth['setting_name'] ?? '' );
		$constant = (string) ( $auth['constant_name'] ?? '' );
		$env      = (string) ( $auth['env_var_name'] ?? '' );
		return ( '' !== $setting && '' !== (string) get_option( $setting, '' ) )
			|| ( '' !== $constant && defined( $constant ) && '' !== (string) constant( $constant ) )
			|| ( '' !== $env && '' !== (string) getenv( $env ) );
	}

	/**
	 * Ask for JSON matching a schema.
	 *
	 * @param string              $system Instructions.
	 * @param string              $prompt The request.
	 * @param array<string,mixed> $schema JSON schema of the answer.
	 * @param int                 $tokens Answer size limit.
	 * @return array<string,mixed>|\WP_Error Decoded answer.
	 */
	public static function json( string $system, string $prompt, array $schema, int $tokens = 4000 ) {
		/**
		 * Answer instead of the AI (lab tests). Return an array to use it, a WP_Error to act as a failed call, null to call the model.
		 *
		 * @param array<string,mixed>|\WP_Error|null $answer Answer.
		 * @param string                             $prompt The request.
		 * @param array<string,mixed>                $schema Schema.
		 */
		$pre = apply_filters( 'wbcom_demo_ai_pre_json', null, $prompt, $schema );
		if ( is_array( $pre ) || is_wp_error( $pre ) ) {
			return $pre;
		}
		if ( ! self::available() ) {
			return self::off();
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( self::TIMEOUT + 30 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$options = new \WordPress\AiClient\Providers\Http\DTO\RequestOptions();
		$options->setTimeout( (float) self::TIMEOUT );
		for ( $try = 0; $try < 2; $try++ ) { // One retry: a dropped connection should not cost a product its text.
			$text = wp_ai_client_prompt( $prompt )
				->using_system_instruction( $system )
				->using_max_tokens( $tokens )
				->using_request_options( $options )
				->as_json_response( $schema )
				->generate_text();
			if ( ! is_wp_error( $text ) || false === stripos( $text->get_error_message(), 'cURL error' ) ) {
				break;
			}
		}
		if ( is_wp_error( $text ) ) {
			return self::failure( $text->get_error_message() );
		}
		// Some models wrap JSON in a code fence even when asked not to.
		$text = trim( (string) preg_replace( '/^```(?:json)?\s*|\s*```$/', '', trim( (string) $text ) ) );
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			return self::unreadable();
		}
		return $data;
	}

	/**
	 * What a connector's error means for the build.
	 *
	 * @param string $message Its message.
	 */
	public static function failure( string $message ): \WP_Error {
		// A model that declines sends an answer without content, which the connector reports as a broken response.
		if ( preg_match( '/missing the "content" key|\brefusal\b|PROHIBITED_CONTENT|finish.?reason.{0,20}SAFETY/i', $message ) ) {
			return new \WP_Error( 'wbcom_demo_ai_declined', __( 'The AI will not help with this request. Change the description, or pick a starting point yourself.', 'wbcom-demo-installer' ), array( 'status' => 422 ) );
		}
		if ( preg_match( '/token.?limit/i', $message ) ) { // The same request would end the same way: a caller can ask for less.
			return new \WP_Error( 'wbcom_demo_ai_long', __( 'The AI answer was too long for one request.', 'wbcom-demo-installer' ), array( 'status' => 502 ) );
		}
		if ( preg_match( '/schema_enforcement_failed|^Unexpected .{1,40} API response/i', $message ) ) { // It did answer, in a form the connector cannot read.
			return self::unreadable();
		}
		return self::no_answer( $message );
	}

	/**
	 * The error for a service that gave no answer, in words an owner can act on.
	 *
	 * @param string $message The connector's message.
	 */
	public static function no_answer( string $message ): \WP_Error {
		$text = '';
		if ( preg_match( '/\((401|403)\)|invalid.{0,8}api.?key|authentication|unauthorized/i', $message ) ) {
			$text = self::bad_key();
		} elseif ( ! preg_match( '/quota|credit|billing/i', $message ) && preg_match( '/\((408|429|5\d\d)\)|overloaded|cURL error|timed out|network error/i', $message ) ) {
			$text = __( 'The AI service is not answering right now. Try again in a few minutes.', 'wbcom-demo-installer' );
		}
		if ( '' !== $text ) {
			return new \WP_Error( 'wbcom_demo_ai_failed', $text, array( 'status' => 502 ) );
		}
		/* translators: %s: error from the AI connector. */
		return new \WP_Error( 'wbcom_demo_ai_failed', sprintf( __( 'The AI connector did not answer: %s', 'wbcom-demo-installer' ), $message ), array( 'status' => 502 ) );
	}

	/**
	 * The error when no AI can be used: none is set up, or the one that is does not work.
	 */
	public static function off(): \WP_Error {
		return new \WP_Error( 'wbcom_demo_ai_off', self::overview()['connectors'] ? self::bad_key() : __( 'No AI connector is set up. Add one in Settings > Connectors.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
	}

	/**
	 * What to do about a key the service does not take.
	 */
	private static function bad_key(): string {
		return __( 'Your AI connector is not working. Check its key in Settings > Connectors.', 'wbcom-demo-installer' );
	}

	/**
	 * The error for an answer that came but cannot be used: a caller can ask again for less.
	 */
	private static function unreadable(): \WP_Error {
		return new \WP_Error( 'wbcom_demo_ai_shape', __( 'The AI answer could not be read. Try again, or pick a starting point yourself.', 'wbcom-demo-installer' ), array( 'status' => 502 ) );
	}
}
