<?php
/**
 * Ask the Assistant: the owner asks in plain words, the AI reads each product's own abilities to answer, and any
 * change it suggests comes back as a proposal the owner applies (never run by the AI itself).
 *
 * @package WbcomDemo
 */

namespace WbcomDemo\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * One question, answered with the products' own abilities.
 */
final class Ask {

	/**
	 * Most model turns per question (each turn may read several abilities).
	 */
	private const ROUNDS = 6;

	/**
	 * Management abilities every Collection product offers (Central Command standard), by name ending.
	 */
	private const ENDINGS = array( 'describe', 'get-settings', 'update-settings', 'read-settings', 'get-setup-state', 'run-setup' );

	/**
	 * Products whose every ability is for the site owner: the theme's design and Essential's pages and posts.
	 */
	private const WHOLE = array( 'reign', 'wbcom-essential' );

	/**
	 * The Collection products whose management abilities the Assistant uses; other plugins' abilities are never sent.
	 */
	private const PRODUCTS = array( 'eventonomy', 'jetonomy', 'learnomy', 'listora', 'wpmediaverse', 'wb-gamification', 'buddynext', 'career-board', 'mediashield' );

	/**
	 * Keys whose values never go to the AI service (payment keys, API keys, licence keys, passwords).
	 */
	private const SECRET = '/secret|token|password|passwd|api_?key|apikey|private|webhook|licen[cs]e|salt|signature|credential/i';

	/**
	 * The abilities the Assistant may use: the owner's management abilities, never member or demo ones.
	 *
	 * @return array<string,\WP_Ability> Keyed by name.
	 */
	public static function abilities(): array {
		$out = array();
		if ( ! function_exists( 'wp_get_abilities' ) ) { // Abilities API: WordPress 6.9.
			return $out;
		}
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			$ns   = strtok( $name, '/' );
			$end  = substr( $name, strlen( $ns ) + 1 );
			$own  = in_array( preg_replace( '/^(buddynext)-[a-z]+$/', '$1', $ns ), self::PRODUCTS, true ); // BuddyNext splits its abilities by area: buddynext-community, buddynext-members...
			if ( in_array( $ns, self::WHOLE, true ) || ( $own && ( in_array( $end, self::ENDINGS, true ) || self::totals( $ability, $end ) ) ) || 'core/get-site-info' === $name ) {
				$out[ $name ] = $ability;
			}
		}
		/**
		 * The abilities the Assistant's Ask box may read or propose.
		 *
		 * @param array<string,\WP_Ability> $out Keyed by ability name.
		 */
		return (array) apply_filters( 'wbcom_demo_ask_abilities', $out );
	}

	/**
	 * A product's site-wide totals (overview, stats, counts), so "how many events do I have" gets a real number;
	 * read-only and small, never a member's own view.
	 *
	 * @param \WP_Ability $ability Ability.
	 * @param string      $end     Name after the product namespace.
	 */
	private static function totals( \WP_Ability $ability, string $end ): bool {
		return self::reads( $ability ) && 1 === preg_match( '/^(get-[a-z-]*(overview|stats|counts)|count-[a-z-]+)$/', $end ) && ! preg_match( '/(^|-)my-|notification/', $end );
	}

	/**
	 * Whether the ability only reads: those the AI runs itself, every other one waits for the owner.
	 *
	 * @param \WP_Ability $ability Ability.
	 */
	public static function reads( \WP_Ability $ability ): bool {
		return ! empty( ( (array) ( $ability->get_meta()['annotations'] ?? array() ) )['readonly'] );
	}

	/**
	 * Answer a question.
	 *
	 * @param string                          $question The owner's words.
	 * @param array<int,array<string,string>> $history  Earlier turns: q and a.
	 * @return array<string,mixed>|\WP_Error answer (text), proposals [{ability, label, destructive, input}], read (ability labels used).
	 */
	public static function answer( string $question, array $history = array() ) {
		if ( ! Assistant::available() ) {
			return new \WP_Error( 'wbcom_demo_ai_off', __( 'No AI connector is set up. Add one in Settings > Connectors.', 'wbcom-demo-installer' ), array( 'status' => 409 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 240 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$all     = self::abilities();
		$earlier = '';
		foreach ( array_slice( $history, -3 ) as $turn ) {
			$earlier .= 'Owner: ' . sanitize_textarea_field( (string) ( $turn['q'] ?? '' ) ) . "\nAssistant: " . sanitize_textarea_field( (string) ( $turn['a'] ?? '' ) ) . "\n\n";
		}
		$first     = new \WordPress\AiClient\Messages\DTO\MessagePart( ( '' !== $earlier ? "Earlier in this conversation:\n\n" . $earlier . "Now the owner asks:\n" : '' ) . $question );
		$messages  = array();
		$parts     = array( $first );
		$proposals = array();
		$read      = array();
		$options   = new \WordPress\AiClient\Providers\Http\DTO\RequestOptions();
		$options->setTimeout( 90.0 );
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$builder = wp_ai_client_prompt()
				->using_system_instruction( self::system() )
				->using_max_tokens( 2000 )
				->using_request_options( $options )
				->using_function_declarations( ...self::declarations( $all ) );
			if ( $messages ) {
				$builder->with_history( ...$messages );
			}
			$builder->with_message_parts( ...$parts );
			$result = $builder->generate_text_result();
			if ( is_wp_error( $result ) ) {
				/* translators: %s: error from the AI connector. */
				return new \WP_Error( 'wbcom_demo_ai_failed', sprintf( __( 'The AI connector did not answer: %s', 'wbcom-demo-installer' ), $result->get_error_message() ), array( 'status' => 502 ) );
			}
			$reply      = $result->toMessage();
			$messages[] = new \WordPress\AiClient\Messages\DTO\UserMessage( $parts );
			$messages[] = $reply;
			if ( ! self::calls( $reply ) ) {
				return array(
					'answer'    => trim( self::text( $reply ) ),
					'proposals' => array_values( $proposals ),
					'read'      => array_values( array_unique( $read ) ),
				);
			}
			$parts = array();
			foreach ( self::calls( $reply ) as $call ) {
				$name    = \WP_AI_Client_Ability_Function_Resolver::function_name_to_ability_name( (string) $call->getName() );
				$ability = $all[ $name ] ?? null;
				if ( $ability && self::reads( $ability ) ) {
					$read[]  = $ability->get_label();
					$found   = $ability->execute( $call->getArgs() ? $call->getArgs() : null );
					$parts[] = new \WordPress\AiClient\Messages\DTO\MessagePart(
						new \WordPress\AiClient\Tools\DTO\FunctionResponse( $call->getId(), $call->getName(), is_wp_error( $found ) ? array( 'error' => $found->get_error_message() ) : self::redact( $found ) )
					);
					continue;
				}
				if ( $ability ) {
					$ann = (array) ( $ability->get_meta()['annotations'] ?? array() );
					$proposals[ $name . wp_json_encode( $call->getArgs() ) ] = array(
						'ability'     => $name,
						'label'       => $ability->get_label(),
						'about'       => $ability->get_description(),
						'destructive' => ! empty( $ann['destructive'] ),
						'input'       => (array) ( $call->getArgs() ?? array() ),
					);
				}
				$parts[] = new \WordPress\AiClient\Messages\DTO\MessagePart(
					new \WordPress\AiClient\Tools\DTO\FunctionResponse(
						$call->getId(),
						$call->getName(),
						$ability
							? array(
								'status' => 'shown_to_owner',
								'note'   => 'Not run. The owner sees this change with an Apply button. Do not call it again; say what it will do.',
							)
							: array( 'error' => 'Not available to the Assistant.' )
					)
				);
			}
		}
		return array(
			'answer'    => __( 'That took too many steps to answer in one go. Try asking about one product or one setting at a time.', 'wbcom-demo-installer' ),
			'proposals' => array_values( $proposals ),
			'read'      => array_values( array_unique( $read ) ),
		);
	}

	/**
	 * Run a change the owner approved. The ability itself checks the capability and the input.
	 *
	 * @param string              $name  Ability name.
	 * @param array<string,mixed> $input Its input, as proposed.
	 * @return mixed|\WP_Error The ability's result.
	 */
	public static function apply( string $name, array $input ) {
		$ability = self::abilities()[ $name ] ?? null;
		if ( ! $ability || self::reads( $ability ) ) {
			return new \WP_Error( 'wbcom_demo_ask_not_allowed', __( 'The Assistant cannot run that change.', 'wbcom-demo-installer' ), array( 'status' => 400 ) );
		}
		$result = $ability->execute( $input ? $input : null );
		return is_wp_error( $result ) ? $result : array( 'result' => $result );
	}

	/**
	 * The abilities as tools, as core's using_abilities() builds them, with one repair: a schema whose properties
	 * is an empty list (PHP array()) is sent as an object, which providers require; one such ability would
	 * otherwise make the provider refuse the whole request.
	 *
	 * @param array<string,\WP_Ability> $all Abilities.
	 * @return \WordPress\AiClient\Tools\DTO\FunctionDeclaration[]
	 */
	private static function declarations( array $all ): array {
		$out = array();
		foreach ( $all as $ability ) {
			$schema = $ability->get_input_schema();
			if ( function_exists( 'wp_prepare_json_schema_for_client' ) ) { // WordPress 7.1; 7.0 sends the schema as registered.
				$schema = wp_prepare_json_schema_for_client( $schema );
			}
			if ( isset( $schema['properties'] ) && array() === $schema['properties'] ) {
				$schema['properties'] = new \stdClass();
			}
			$out[] = new \WordPress\AiClient\Tools\DTO\FunctionDeclaration(
				\WP_AI_Client_Ability_Function_Resolver::ability_name_to_function_name( $ability->get_name() ),
				$ability->get_description(),
				$schema ? $schema : null
			);
		}
		return $out;
	}

	/**
	 * An ability's answer with every secret-looking value replaced, so keys never reach the AI service.
	 *
	 * @param mixed $data Ability result.
	 * @return mixed
	 */
	private static function redact( $data ) {
		if ( is_object( $data ) ) {
			$data = (array) $data;
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		foreach ( $data as $key => $value ) {
			$data[ $key ] = is_string( $key ) && preg_match( self::SECRET, $key ) && '' !== $value && null !== $value && ! is_bool( $value ) ? '[hidden]' : self::redact( $value );
		}
		return $data;
	}

	/**
	 * The model's function calls in a reply.
	 *
	 * @param \WordPress\AiClient\Messages\DTO\Message $message Reply.
	 * @return \WordPress\AiClient\Tools\DTO\FunctionCall[]
	 */
	private static function calls( $message ): array {
		$out = array();
		foreach ( $message->getParts() as $part ) {
			if ( $part->getFunctionCall() ) {
				$out[] = $part->getFunctionCall();
			}
		}
		return $out;
	}

	/**
	 * The visible text of a reply (thoughts left out).
	 *
	 * @param \WordPress\AiClient\Messages\DTO\Message $message Reply.
	 */
	private static function text( $message ): string {
		$out = '';
		foreach ( $message->getParts() as $part ) {
			if ( null !== $part->getText() && 'thought' !== (string) $part->getChannel()->value ) {
				$out .= $part->getText();
			}
		}
		return $out;
	}

	/**
	 * How the Assistant behaves.
	 */
	private static function system(): string {
		return 'You are Wbcom Assistant inside the WordPress admin of "' . get_bloginfo( 'name' ) . '". You help the site owner set up and run the site with its Wbcom products (theme, plugins). '
			. 'Use the tools to look things up before you answer: describe and get-setup-state say what a product does and what is left to set up; get-settings shows its current settings. Never guess a setting name or value: read it first. '
			. 'When the owner wants something changed, call the change tool with the exact input. It is NOT run: the owner sees it with an Apply button. Propose only what the owner asked for, one call per change. '
			. 'Answer in plain words a non-technical owner understands, in the language of the question, short: a few sentences or a short numbered list. Say where in wp-admin to find things. Do not use tables or code. '
			. 'If something needs a product that is not active, say so. If the question is not about this site, say briefly that you only help with this site.';
	}
}
