<?php
/**
 * Form-prefill integrations: the [soge_prefill] shortcode/block.
 *
 * Renders a combined "vehicle + company" lookup widget whose results fill target
 * fields anywhere on the page (any form system) via CSS selectors the site owner
 * supplies. This is the vehicle × company intersection: one form where a plate
 * fills the vehicle fields and a CVR fills the company/billing fields.
 *
 * The heavy lifting is done client-side by public/integrations.js against the
 * structured /soge-lookup/v1/data route.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Integrations {

	/**
	 * Roles a lookup can fill, grouped by type. role => default label.
	 * The value the JS writes is data[role] from the /data response.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function roles(): array {
		return array(
			'vehicle' => array(
				'title'              => __( 'Vehicle (make + model)', 'lynbro-soge-lookup' ),
				'make'               => __( 'Make', 'lynbro-soge-lookup' ),
				'model'              => __( 'Model', 'lynbro-soge-lookup' ),
				'variant'            => __( 'Variant', 'lynbro-soge-lookup' ),
				'plate'              => __( 'Registration', 'lynbro-soge-lookup' ),
				'vin'                => __( 'VIN', 'lynbro-soge-lookup' ),
				'first_registration' => __( 'First registered', 'lynbro-soge-lookup' ),
				'fuel'               => __( 'Fuel', 'lynbro-soge-lookup' ),
				'model_year'         => __( 'Model year', 'lynbro-soge-lookup' ),
			),
			'company' => array(
				'name'     => __( 'Company name', 'lynbro-soge-lookup' ),
				'cvr'      => __( 'CVR number', 'lynbro-soge-lookup' ),
				'vat'      => __( 'VAT number', 'lynbro-soge-lookup' ),
				'address'  => __( 'Full address', 'lynbro-soge-lookup' ),
				'street'   => __( 'Street', 'lynbro-soge-lookup' ),
				'postcode' => __( 'Postcode', 'lynbro-soge-lookup' ),
				'city'     => __( 'City', 'lynbro-soge-lookup' ),
				'form'     => __( 'Legal form', 'lynbro-soge-lookup' ),
				'branch'   => __( 'Industry', 'lynbro-soge-lookup' ),
			),
		);
	}

	/**
	 * The plugins the prefill engine has a dedicated adapter for, plus the
	 * plugin-wide feature toggles. Drives the admin "Integrations" tab and the
	 * "detected on this site" hints. Adapter ids match COMPANY_ADAPTERS in
	 * public/integrations.js.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function registry(): array {
		$registry = array(
			array(
				'id'     => 'woocommerce',
				'label'  => __( 'WooCommerce checkout & account', 'lynbro-soge-lookup' ),
				'note'   => __( 'A CVR fills the billing company, address, postcode and city — classic checkout and the Checkout Block.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return class_exists( 'WooCommerce' );
				},
			),
			array(
				'id'     => 'wpforms',
				'label'  => __( 'WPForms', 'lynbro-soge-lookup' ),
				'note'   => __( 'Fills the WPForms Address field (street, postcode, city) from a CVR.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return function_exists( 'wpforms' ) || defined( 'WPFORMS_VERSION' );
				},
			),
			array(
				'id'     => 'gravityforms',
				'label'  => __( 'Gravity Forms', 'lynbro-soge-lookup' ),
				'note'   => __( 'Fills the Gravity Forms Address field (street, city, ZIP) from a CVR.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return class_exists( 'GFForms' );
				},
			),
			array(
				'id'     => 'fluentform',
				'label'  => __( 'Fluent Forms', 'lynbro-soge-lookup' ),
				'note'   => __( 'Fills the Fluent Forms Address field (street, city, ZIP) from a CVR.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return defined( 'FLUENTFORM_VERSION' ) || function_exists( 'wpFluentForm' );
				},
			),
			array(
				'id'     => 'formidable',
				'label'  => __( 'Formidable Forms', 'lynbro-soge-lookup' ),
				'note'   => __( 'Fills the Formidable Address field (line, city, ZIP) from a CVR.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return class_exists( 'FrmHooksController' );
				},
			),
			array(
				'id'     => 'edd',
				'label'  => __( 'Easy Digital Downloads', 'lynbro-soge-lookup' ),
				'note'   => __( 'Fills the EDD billing address (street, city, ZIP) from a CVR.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return class_exists( 'Easy_Digital_Downloads' );
				},
			),
			array(
				'id'     => 'contactform7',
				'label'  => __( 'Contact Form 7', 'lynbro-soge-lookup' ),
				'note'   => __( 'Auto-matches company/address fields, or target them with a selector.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return defined( 'WPCF7_VERSION' );
				},
			),
			array(
				'id'     => 'elementor',
				'label'  => __( 'Elementor Forms', 'lynbro-soge-lookup' ),
				'note'   => __( 'A drag-and-drop “Soge Lookup Prefill” widget, plus auto-matching of form fields.', 'lynbro-soge-lookup' ),
				'detect' => static function () {
					return defined( 'ELEMENTOR_VERSION' );
				},
			),
		);

		/**
		 * Filter the integration registry.
		 *
		 * @param array<int,array<string,mixed>> $registry Integration entries.
		 */
		return apply_filters( 'soge_lookup_integrations', $registry );
	}

	/**
	 * Whether a registry entry's target plugin is active on this site.
	 *
	 * @param array<string,mixed> $integration Registry entry.
	 * @return bool
	 */
	public static function detected( array $integration ): bool {
		return ! empty( $integration['detect'] ) && is_callable( $integration['detect'] )
			&& (bool) call_user_func( $integration['detect'] );
	}

	/**
	 * Feature/adapter state used by the front-end engine and admin.
	 *
	 * @return array<string,bool>
	 */
	public static function state(): array {
		$s     = soge_lookup_settings();
		$saved = (array) $s['integrations'];
		$state = array(
			'auto_target' => ! empty( $s['auto_target'] ),
			'woo_fitment' => ! empty( $s['woo_fitment'] ),
		);
		foreach ( self::registry() as $it ) {
			$id = $it['id'];
			// Default enabled; only an explicit false disables an adapter.
			$state[ $id ] = ! array_key_exists( $id, $saved ) || false !== $saved[ $id ];
		}
		return $state;
	}

	/**
	 * Ready-made field-mapping presets for common forms (selectors per role),
	 * shared by the block editor UI, the Elementor widget and the admin help.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function presets(): array {
		return array(
			'woo_classic' => array(
				'label'   => __( 'WooCommerce checkout (classic)', 'lynbro-soge-lookup' ),
				'company' => array(
					'name'     => '#billing_company',
					'street'   => '#billing_address_1',
					'postcode' => '#billing_postcode',
					'city'     => '#billing_city',
				),
			),
			'woo_blocks'  => array(
				'label'   => __( 'WooCommerce checkout (Blocks)', 'lynbro-soge-lookup' ),
				'company' => array(
					'name'     => '#billing-company',
					'street'   => '#billing-address_1',
					'postcode' => '#billing-postcode',
					'city'     => '#billing-city',
				),
			),
			'cf7'         => array(
				'label'   => __( 'Contact Form 7 (adjust field names)', 'lynbro-soge-lookup' ),
				'company' => array( 'name' => 'input[name="company"]', 'cvr' => 'input[name="cvr"]' ),
				'vehicle' => array( 'plate' => 'input[name="plate"]', 'make' => 'input[name="make"]' ),
			),
			'elementor'   => array(
				'label'   => __( 'Elementor Forms (set field IDs)', 'lynbro-soge-lookup' ),
				'company' => array( 'name' => '#form-field-company', 'cvr' => '#form-field-cvr' ),
				'vehicle' => array( 'plate' => '#form-field-plate', 'make' => '#form-field-make' ),
			),
		);
	}

	/**
	 * Register the shortcode.
	 */
	public static function register() {
		add_shortcode( 'soge_prefill', array( __CLASS__, 'render' ) );
	}

	/**
	 * Default shortcode attributes: fields + one CSS-selector slot per role,
	 * prefixed v_ (vehicle) / c_ (company).
	 *
	 * @return array<string,string>
	 */
	private static function default_atts(): array {
		$atts = array(
			'fields'         => 'both', // both | vehicle | company.
			'auto'           => '',     // '', '1' or '0' — auto-target known fields.
			'vehicle_label'  => '',
			'company_label'  => '',
			'vehicle_button' => '',
			'company_button' => '',
		);
		foreach ( array_keys( self::roles()['vehicle'] ) as $role ) {
			$atts[ 'v_' . $role ] = '';
		}
		foreach ( array_keys( self::roles()['company'] ) as $role ) {
			$atts[ 'c_' . $role ] = '';
		}
		return $atts;
	}

	/**
	 * Build the role => selector map for one type from the parsed attributes.
	 *
	 * @param array  $atts   Parsed attributes.
	 * @param string $type   vehicle | company.
	 * @param string $prefix v_ | c_.
	 * @return array<string,string>
	 */
	private static function build_map( array $atts, string $type, string $prefix ): array {
		$map = array();
		foreach ( array_keys( self::roles()[ $type ] ) as $role ) {
			$sel = trim( (string) ( $atts[ $prefix . $role ] ?? '' ) );
			if ( '' !== $sel ) {
				$map[ $role ] = $sel;
			}
		}
		return $map;
	}

	/**
	 * [soge_prefill] renderer.
	 *
	 * @param array|string $atts Attributes.
	 * @return string HTML.
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts( self::default_atts(), $atts, 'soge_prefill' );

		wp_enqueue_style( 'soge-lookup' );
		wp_enqueue_style( 'soge-lookup-integrations' );
		wp_enqueue_script( 'soge-lookup-integrations' );

		$fields    = in_array( $atts['fields'], array( 'both', 'vehicle', 'company' ), true ) ? $atts['fields'] : 'both';
		$do_vehicle = 'company' !== $fields;
		$do_company = 'vehicle' !== $fields;

		$map = array();
		if ( $do_vehicle ) {
			$map['vehicle'] = self::build_map( $atts, 'vehicle', 'v_' );
		}
		if ( $do_company ) {
			$map['company'] = self::build_map( $atts, 'company', 'c_' );
		}

		$map_json = wp_json_encode( $map );

		// Auto-target known form fields unless the shortcode/site opts out.
		if ( '0' === (string) $atts['auto'] ) {
			$auto = '0';
		} elseif ( '1' === (string) $atts['auto'] ) {
			$auto = '1';
		} else {
			$auto = ! empty( self::state()['auto_target'] ) ? '1' : '0';
		}

		$html  = '<div class="soge-prefill soge-lookup-widget" data-soge-auto="' . esc_attr( $auto ) . '" data-soge-map="' . esc_attr( $map_json ) . '">';

		if ( $do_vehicle ) {
			$label  = '' !== $atts['vehicle_label'] ? $atts['vehicle_label'] : __( 'Registration number or VIN', 'lynbro-soge-lookup' );
			$button = '' !== $atts['vehicle_button'] ? $atts['vehicle_button'] : __( 'Look up vehicle', 'lynbro-soge-lookup' );
			$html  .= self::row( 'vehicle', $label, $button );
		}
		if ( $do_company ) {
			$label  = '' !== $atts['company_label'] ? $atts['company_label'] : __( 'CVR number or company name', 'lynbro-soge-lookup' );
			$button = '' !== $atts['company_button'] ? $atts['company_button'] : __( 'Look up company', 'lynbro-soge-lookup' );
			$html  .= self::row( 'company', $label, $button );
		}

		$html .= '<div class="soge-prefill-status" aria-live="polite"></div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * One input+button row.
	 *
	 * @param string $type   vehicle | company.
	 * @param string $label  Placeholder/label.
	 * @param string $button Button text.
	 * @return string HTML.
	 */
	private static function row( string $type, string $label, string $button ): string {
		static $instance = 0;
		++$instance;
		$id = 'soge-prefill-' . $type . '-' . $instance;

		$html  = '<div class="soge-prefill-row" data-soge-kind="' . esc_attr( $type ) . '">';
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$html .= '<input type="text" id="' . esc_attr( $id ) . '" data-soge-input="' . esc_attr( $type ) . '" maxlength="60" placeholder="' . esc_attr( $label ) . '" autocomplete="off">';
		$html .= '<button type="button" class="soge-lookup-button" data-soge-lookup="' . esc_attr( $type ) . '">' . esc_html( $button ) . '</button>';
		$html .= '</div>';
		return $html;
	}
}
