<?php
/**
 * Elementor widget: "Soge Lookup Prefill".
 *
 * A thin wrapper over Soge_Lookup_Integrations::render() — the widget controls
 * map one CSS-selector target per role, and render() delegates to the shared
 * shortcode renderer (which escapes + role-allowlists internally).
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Prefill_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'soge-lookup-prefill';
	}

	public function get_title() {
		return esc_html__( 'Soge Lookup Prefill', 'lynbro-soge-lookup' );
	}

	public function get_icon() {
		return 'eicon-search';
	}

	public function get_categories() {
		return array( 'soge-lookup' );
	}

	public function get_keywords() {
		return array( 'cvr', 'dmr', 'nummerplade', 'prefill', 'denmark' );
	}

	/**
	 * Controls: lookup type + one selector target per role.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_main',
			array( 'label' => esc_html__( 'Prefill', 'lynbro-soge-lookup' ) )
		);

		$this->add_control(
			'fields',
			array(
				'label'   => esc_html__( 'Lookups', 'lynbro-soge-lookup' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'both',
				'options' => array(
					'both'    => esc_html__( 'Vehicle + Company', 'lynbro-soge-lookup' ),
					'vehicle' => esc_html__( 'Vehicle only', 'lynbro-soge-lookup' ),
					'company' => esc_html__( 'Company only', 'lynbro-soge-lookup' ),
				),
			)
		);

		$roles = Soge_Lookup_Integrations::roles();
		foreach ( array( 'company' => 'c_', 'vehicle' => 'v_' ) as $type => $prefix ) {
			foreach ( $roles[ $type ] as $role => $label ) {
				if ( 'title' === $role ) {
					continue;
				}
				$this->add_control(
					$prefix . $role,
					array(
						/* translators: %s: the field this selector fills, e.g. "Company name". */
						'label'       => sprintf( esc_html__( '%s → selector', 'lynbro-soge-lookup' ), $label ),
						'type'        => \Elementor\Controls_Manager::TEXT,
						'placeholder' => 'company' === $type ? '#form-field-company' : '#form-field-make',
						'condition'   => 'vehicle' === $type
							? array( 'fields' => array( 'both', 'vehicle' ) )
							: array( 'fields' => array( 'both', 'company' ) ),
					)
				);
			}
		}

		$this->end_controls_section();
	}

	/**
	 * Render via the shared shortcode renderer.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$atts     = array( 'fields' => isset( $settings['fields'] ) ? $settings['fields'] : 'both' );

		$roles = Soge_Lookup_Integrations::roles();
		foreach ( array( 'company' => 'c_', 'vehicle' => 'v_' ) as $type => $prefix ) {
			foreach ( array_keys( $roles[ $type ] ) as $role ) {
				$key = $prefix . $role;
				if ( ! empty( $settings[ $key ] ) ) {
					$atts[ $key ] = $settings[ $key ];
				}
			}
		}

		echo Soge_Lookup_Integrations::render( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer escapes internally.
	}
}
