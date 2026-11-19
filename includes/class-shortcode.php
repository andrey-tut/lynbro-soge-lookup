<?php
/**
 * Shortcodes: [soge_vehicle] and [soge_company].
 *
 * Without attributes each renders a visitor lookup form (progressively
 * enhanced by public/soge-lookup.js). With identifier="…" / cvr="…" they
 * render a fixed, server-side card straight into the page (SEO-indexable).
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Shortcode {

	/**
	 * Register both shortcodes.
	 */
	public static function register() {
		add_shortcode( 'soge_vehicle', array( __CLASS__, 'vehicle' ) );
		add_shortcode( 'soge_company', array( __CLASS__, 'company' ) );
	}

	/**
	 * Enqueue the registered frontend assets when a shortcode is on the page.
	 */
	private static function enqueue_assets() {
		wp_enqueue_style( 'soge-lookup' );
		wp_enqueue_script( 'soge-lookup' );
	}

	/**
	 * [soge_vehicle] / [soge_vehicle identifier="AB12345"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML.
	 */
	public static function vehicle( $atts ): string {
		$atts = shortcode_atts(
			array( 'identifier' => '' ),
			$atts,
			'soge_vehicle'
		);
		self::enqueue_assets();

		$identifier = sanitize_text_field( (string) $atts['identifier'] );
		if ( '' === $identifier ) {
			return Soge_Lookup_Render::form( 'vehicle' );
		}

		return '<div class="soge-lookup-widget">' . Soge_Lookup_Render::vehicle_result_html( $identifier ) . '</div>';
	}

	/**
	 * [soge_company] / [soge_company cvr="25052943"] / [soge_company query="lego"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML.
	 */
	public static function company( $atts ): string {
		$atts = shortcode_atts(
			array(
				'cvr'   => '',
				'query' => '',
			),
			$atts,
			'soge_company'
		);
		self::enqueue_assets();

		$query = sanitize_text_field( (string) ( '' !== $atts['cvr'] ? $atts['cvr'] : $atts['query'] ) );
		if ( '' === $query ) {
			return Soge_Lookup_Render::form( 'company' );
		}

		$result = Soge_Lookup_API_Client::companies( $query );
		if ( $result['ok'] ) {
			return '<div class="soge-lookup-widget">' . Soge_Lookup_Render::company_results( $result['data'], $query ) . '</div>';
		}
		return '<div class="soge-lookup-widget">'
			. Soge_Lookup_Render::notice( Soge_Lookup_Render::error_message( $result['error'] ), 'error' )
			. '</div>';
	}
}
