<?php
/**
 * PHPStan: what BuddyX and BuddyX Pro say about their own palettes, and the cache Reign keeps its colours in.
 *
 * @package WbcomDemo
 */

// phpcs:disable -- declarations of other products' functions.
/** @return array<string,mixed> */
function buddyx_ability_palette_values( string $slug ): array {}
/** @return array<string,mixed> */
function buddyxpro_ability_palette_values( string $slug ): array {}
class Reign_Theme_Structure {
	public static function instance(): self {}
	public function clear_inline_css_cache(): void {}
}
