<?php
/**
 * Server render for the soge-lookup/vehicle block — delegates to the
 * shortcode renderer so block and shortcode stay identical.
 *
 * @package SogeLookup
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$soge_lookup_block_html = Soge_Lookup_Shortcode::vehicle(
	array( 'identifier' => (string) ( $attributes['identifier'] ?? '' ) )
);
echo $soge_lookup_block_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer escapes internally.
