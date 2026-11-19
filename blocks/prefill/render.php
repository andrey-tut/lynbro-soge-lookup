<?php
/**
 * Server render for soge-lookup/prefill — expands the role→selector maps into
 * the [soge_prefill] attributes and delegates to the shared, audited renderer.
 *
 * @package SogeLookup
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$soge_atts = array(
	'fields'         => in_array( ( $attributes['fields'] ?? 'both' ), array( 'both', 'vehicle', 'company' ), true ) ? $attributes['fields'] : 'both',
	'auto'           => ( isset( $attributes['auto'] ) && false === $attributes['auto'] ) ? '0' : '1',
	'vehicle_label'  => sanitize_text_field( (string) ( $attributes['vehicleLabel'] ?? '' ) ),
	'company_label'  => sanitize_text_field( (string) ( $attributes['companyLabel'] ?? '' ) ),
	'vehicle_button' => sanitize_text_field( (string) ( $attributes['vehicleButton'] ?? '' ) ),
	'company_button' => sanitize_text_field( (string) ( $attributes['companyButton'] ?? '' ) ),
);

$soge_roles = Soge_Lookup_Integrations::roles(); // Allowlist of valid role keys.

foreach ( array(
	'vehicle' => 'v_',
	'company' => 'c_',
) as $soge_type => $soge_prefix ) {
	$soge_map = (array) ( $attributes[ $soge_type . 'Map' ] ?? array() );
	foreach ( $soge_map as $soge_role => $soge_sel ) {
		if ( isset( $soge_roles[ $soge_type ][ $soge_role ] ) && '' !== trim( (string) $soge_sel ) ) {
			$soge_atts[ $soge_prefix . $soge_role ] = sanitize_text_field( (string) $soge_sel );
		}
	}
}

echo Soge_Lookup_Integrations::render( $soge_atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer escapes internally.
