<?php
/**
 * WooCommerce integration.
 *
 * Two front-end features, both opt-in and both keeping strictly inside our lane
 * (we never register or mutate a WooCommerce checkout field — that is
 * dk-accounting's job):
 *
 *   1. Product "fits your car?" box — on a single product page the visitor types
 *      a Danish plate; we look up the vehicle (DMR) and, if the shop tags parts
 *      with a make attribute, tell them whether it looks like a match. The
 *      looked-up vehicle is broadcast as a JS CustomEvent + PHP action so YMM
 *      catalogues can react. We never hide products by default.
 *
 *   2. Company autofill target — the [soge_prefill] engine already fills
 *      #billing_company / address on classic & block checkout; here we only add
 *      server-side detection helpers and the neutral B2B action.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_WooCommerce {

	/**
	 * Wire up hooks (only when WooCommerce is present).
	 */
	public static function register() {
		// The shortcode works with or without WooCommerce (block themes place it
		// directly in the product template), so register it regardless.
		add_shortcode( 'soge_fitment', array( __CLASS__, 'shortcode' ) );

		if ( ! self::active() ) {
			return;
		}
		// Classic product templates: auto-inject above the add-to-cart form.
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'render_fitment_box' ) );
	}

	/**
	 * [soge_fitment] — render the "fits your car?" box anywhere (block themes,
	 * product descriptions). Makes come from the `make` attribute (comma list)
	 * or, on a product page, the product's make attribute.
	 *
	 * @param array|string $atts Attributes: make="RENAULT,BMW".
	 * @return string HTML.
	 */
	public static function shortcode( $atts ): string {
		$atts  = shortcode_atts( array( 'make' => '' ), $atts, 'soge_fitment' );
		$makes = array();
		if ( '' !== trim( (string) $atts['make'] ) ) {
			$makes = array_values( array_filter( array_map( 'trim', explode( ',', (string) $atts['make'] ) ) ) );
		} elseif ( self::active() && function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( get_the_ID() );
			if ( $product ) {
				$makes = self::product_makes( $product );
			}
		}
		if ( '' === soge_lookup_settings()['api_key'] ) {
			return '';
		}
		return self::fitment_html( $makes );
	}

	/**
	 * Is WooCommerce active?
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Whether the product "fits your car" box is enabled in settings.
	 *
	 * @return bool
	 */
	public static function fitment_enabled(): bool {
		$state = Soge_Lookup_Integrations::state();
		return ! empty( $state['woo_fitment'] );
	}

	/**
	 * The product attribute (taxonomy) that holds the vehicle make, e.g.
	 * `pa_maerke` or `pa_make`. Shops can change it with the filter.
	 *
	 * @return string
	 */
	public static function make_attribute(): string {
		/**
		 * Filter the product attribute used to match a looked-up vehicle's make.
		 *
		 * @param string $taxonomy Default 'pa_maerke'.
		 */
		return (string) apply_filters( 'soge_lookup_fitment_attribute', 'pa_maerke' );
	}

	/**
	 * The make terms assigned to the current product (names), used to hint fit.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int,string>
	 */
	private static function product_makes( $product ): array {
		$taxonomy = self::make_attribute();
		if ( '' === $taxonomy || ! function_exists( 'wc_get_product_terms' ) ) {
			return array();
		}
		$terms = wc_get_product_terms( $product->get_id(), $taxonomy, array( 'fields' => 'names' ) );
		return is_array( $terms ) ? array_values( array_filter( array_map( 'strval', $terms ) ) ) : array();
	}

	/**
	 * Render the "fits your car?" lookup box above the add-to-cart form.
	 */
	public static function render_fitment_box() {
		if ( ! self::fitment_enabled() ) {
			return;
		}
		if ( '' === soge_lookup_settings()['api_key'] ) {
			return;
		}
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
		if ( ! $product ) {
			return;
		}

		echo self::fitment_html( self::product_makes( $product ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
	}

	/**
	 * Build the fitment box markup (escaped).
	 *
	 * @param array<int,string> $makes Product make terms to match against.
	 * @return string HTML.
	 */
	private static function fitment_html( array $makes ): string {
		wp_enqueue_style( 'soge-lookup' );
		wp_enqueue_style( 'soge-lookup-integrations' );
		wp_enqueue_script( 'soge-lookup-integrations' );

		static $instance = 0;
		++$instance;
		$id = 'soge-fitment-input-' . $instance;

		$label  = __( 'Enter your registration number to check fit', 'lynbro-soge-lookup' );
		$button = __( 'Check my car', 'lynbro-soge-lookup' );

		$html  = '<div class="soge-fitment soge-lookup-widget" data-soge-makes="' . esc_attr( (string) wp_json_encode( array_values( $makes ) ) ) . '">';
		$html .= '<div class="soge-prefill-row" data-soge-kind="vehicle">';
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$html .= '<input type="text" id="' . esc_attr( $id ) . '" data-soge-input="vehicle" maxlength="20" placeholder="' . esc_attr( $label ) . '" autocomplete="off">';
		$html .= '<button type="button" class="soge-lookup-button" data-soge-lookup="vehicle">' . esc_html( $button ) . '</button>';
		$html .= '</div>';
		$html .= '<div class="soge-fitment-result soge-prefill-status" aria-live="polite"></div>';
		$html .= '</div>';
		return $html;
	}
}
