<?php
/**
 * Server render for the soge-lookup/company block — delegates to the
 * shortcode renderer so block and shortcode stay identical.
 *
 * @package SogeLookup
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$soge_lookup_block_html = Soge_Lookup_Shortcode::company(
	array( 'cvr' => (string) ( $attributes['cvr'] ?? '' ) )
);
echo $soge_lookup_block_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer escapes internally.
