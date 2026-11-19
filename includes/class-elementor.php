<?php
/**
 * Elementor integration: a native "Soge Lookup Prefill" widget that wraps the
 * audited [soge_prefill] renderer, so Elementor users get a drag-and-drop
 * version with a field-mapping panel.
 *
 * Loaded only on `elementor/loaded`, so the free plugin never hard-depends on
 * Elementor.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Elementor {

	/**
	 * Hook widget + category registration (current Elementor API).
	 */
	public static function init() {
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widget' ) );
	}

	/**
	 * Register the "Soge Lookup" widget category.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Manager.
	 */
	public static function category( $elements_manager ) {
		$elements_manager->add_category(
			'soge-lookup',
			array(
				'title' => esc_html__( 'Soge Lookup', 'lynbro-soge-lookup' ),
				'icon'  => 'eicon-search',
			)
		);
	}

	/**
	 * Register the widget.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Manager.
	 */
	public static function widget( $widgets_manager ) {
		require_once __DIR__ . '/class-elementor-prefill-widget.php';
		$widgets_manager->register( new Soge_Lookup_Prefill_Widget() );
	}
}
