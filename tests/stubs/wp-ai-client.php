<?php
/**
 * PHPStan stubs: WordPress 7.0 AI client helpers, newer than the WordPress stubs. Never loaded at runtime.
 *
 * @package WbcomDemo
 */

/** Stub. */
class WP_AI_Client_Ability_Function_Resolver {
	/**
	 * Stub.
	 *
	 * @param string $ability_name Ability name.
	 */
	public static function ability_name_to_function_name( string $ability_name ): string {
		return $ability_name;
	}

	/**
	 * Stub.
	 *
	 * @param string $function_name Function name.
	 */
	public static function function_name_to_ability_name( string $function_name ): string {
		return $function_name;
	}
}

/**
 * Stub.
 *
 * @param array<string,mixed> $schema         Schema.
 * @param string              $schema_profile Profile.
 * @return array<string,mixed>
 */
function wp_prepare_json_schema_for_client( array $schema, string $schema_profile = 'draft-04' ): array {
	return $schema;
}
