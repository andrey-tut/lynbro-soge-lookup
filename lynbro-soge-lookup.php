<?php
/**
 * Plugin Name:       Lynbro Soge Lookup
 * Plugin URI:        https://soge.dk
 * Description:       Put Danish vehicle (nummerplade/VIN, DMR) and company (CVR) data on your site via the official Soge.dk API — and prefill any form, booking or checkout from a plate or CVR. Shortcodes, blocks, a widget and form-prefill integrations.
 * Version:           0.5.10
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Lynbro
 * Author URI:        https://lynbro.dk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lynbro-soge-lookup
 * Domain Path:       /languages
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

define( 'SOGE_LOOKUP_VERSION', '0.5.10' );
define( 'SOGE_LOOKUP_FILE', __FILE__ );
define( 'SOGE_LOOKUP_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOGE_LOOKUP_URL', plugin_dir_url( __FILE__ ) );
define( 'SOGE_LOOKUP_SLUG', 'lynbro-soge-lookup' );
// Where the translation drafts are readable without a WordPress.org account.
// The catalogues that actually reach users come from translate.wordpress.org;
// this is the workbench in front of it.
define( 'SOGE_LOOKUP_TRANSLATIONS_URL', 'https://github.com/andrey-tut/lynbro-soge-lookup-translations' );

// wp_options keys. The lynbro_ prefix keeps them eligible for the shared
// lynbro-core Tools export/reset helper (it only touches lynbro* options).
define( 'SOGE_LOOKUP_OPT_SETTINGS', 'lynbro_soge_settings' );
define( 'SOGE_LOOKUP_OPT_STATS', 'lynbro_soge_stats' );
define( 'SOGE_LOOKUP_OPT_LOG', 'lynbro_soge_log' );

require_once SOGE_LOOKUP_DIR . 'includes/lynbro-core/lynbro-shell.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-api-client.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-render.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-rest.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-data.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-integrations.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-meta.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-search.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-woocommerce.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-suite.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-shortcode.php';
require_once SOGE_LOOKUP_DIR . 'includes/class-widget.php';

if ( is_admin() ) {
	require_once SOGE_LOOKUP_DIR . 'includes/class-onboarding.php';
	require_once SOGE_LOOKUP_DIR . 'admin/class-admin.php';
	require_once SOGE_LOOKUP_DIR . 'admin/class-admin-tabs.php';
}

/**
 * Plugin settings merged over defaults. Single source of truth for shape.
 *
 * @return array{api_key:string,cache_ttl:int,rate_limit:int,link_lang:string,show_link:bool,extended_sections:bool}
 */
function soge_lookup_settings(): array {
	$defaults = array(
		'api_key'            => '',
		'cache_ttl'          => 24,   // Hours. Soge.dk terms allow caching up to 48h.
		'rate_limit'         => 10,   // Visitor lookups per IP per minute.
		'link_lang'          => 'da', // Deep-link locale on soge.dk: da | en | uk.
		'show_link'          => true, // "View full report on Soge.dk" link under cards.
		'extended_sections'  => true, // Request plan-dependent sections (inspections…).
		'auto_target'        => true, // Autofill known form fields without manual selectors.
		'woo_fitment'        => false,// "Fits your car?" box on WooCommerce product pages.
		'fitment_attribute'  => 'pa_maerke', // Product attribute holding the vehicle make.
		'integrations'       => array(), // id => bool overrides (default on when detected).
		// Each live section is a separate call to an external registry, so the
		// default is the useful minimum; the rest are opt-in.
		'live_sections'      => array( 'inspections', 'odometer', 'insurance' ),
	);
	$saved = get_option( SOGE_LOOKUP_OPT_SETTINGS, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$s               = array_merge( $defaults, $saved );
	$s['cache_ttl']  = max( 1, min( 48, (int) $s['cache_ttl'] ) );
	$s['rate_limit'] = max( 1, min( 120, (int) $s['rate_limit'] ) );
	if ( ! in_array( $s['link_lang'], array( 'da', 'en', 'uk' ), true ) ) {
		$s['link_lang'] = 'da';
	}
	$s['integrations']  = is_array( $s['integrations'] ) ? $s['integrations'] : array();
	$s['live_sections'] = is_array( $s['live_sections'] ) ? $s['live_sections'] : array();
	return $s;
}

/**
 * Encrypt a secret for storage using libsodium keyed off AUTH_KEY.
 * Falls back to base64 obfuscation on hosts without sodium. Never log raw values.
 *
 * @param string $plain Plain-text secret.
 * @return string Storable ciphertext with scheme prefix.
 */
function soge_lookup_encrypt( string $plain ): string {
	if ( function_exists( 'sodium_crypto_secretbox' ) && defined( 'AUTH_KEY' ) ) {
		$key   = substr( hash( 'sha256', AUTH_KEY, true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'enc:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, $key ) );
	}
	return 'b64:' . base64_encode( $plain );
}

/**
 * Decrypt a secret stored by soge_lookup_encrypt().
 *
 * @param string $stored Stored ciphertext.
 * @return string Plain text ('' on failure).
 */
function soge_lookup_decrypt( string $stored ): string {
	if ( 0 === strpos( $stored, 'enc:' ) && function_exists( 'sodium_crypto_secretbox_open' ) && defined( 'AUTH_KEY' ) ) {
		$raw = base64_decode( substr( $stored, 4 ), true );
		if ( false === $raw ) {
			return '';
		}
		$key    = substr( hash( 'sha256', AUTH_KEY, true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
		return false === $plain ? '' : $plain;
	}
	if ( 0 === strpos( $stored, 'b64:' ) ) {
		return (string) base64_decode( substr( $stored, 4 ), true );
	}
	return $stored;
}

/**
 * Register frontend assets (enqueued on demand by shortcode/block renderers).
 */
function soge_lookup_register_assets() {
	wp_register_style(
		'soge-lookup',
		SOGE_LOOKUP_URL . 'public/soge-lookup.css',
		array(),
		SOGE_LOOKUP_VERSION
	);
	wp_register_script(
		'soge-lookup',
		SOGE_LOOKUP_URL . 'public/soge-lookup.js',
		array(),
		SOGE_LOOKUP_VERSION,
		true
	);
	wp_localize_script(
		'soge-lookup',
		'sogeLookup',
		array(
			'restUrl' => esc_url_raw( rest_url( 'soge-lookup/v1' ) ),
			// Plain-permalink route form — used as a fallback when /wp-json is
			// swallowed by an aggressive page cache for anonymous visitors.
			'restFallback' => esc_url_raw( add_query_arg( 'rest_route', '/soge-lookup/v1/lookup', home_url( '/' ) ) ),
			// No nonce for anonymous visitors: theirs is public and identical for
			// everyone, and a cached page would send it after it expired (403).
			'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'i18n'    => array(
				'searching' => __( 'Searching…', 'lynbro-soge-lookup' ),
				'error'     => __( 'Lookup failed. Please try again.', 'lynbro-soge-lookup' ),
				'empty'     => __( 'Please enter a value first.', 'lynbro-soge-lookup' ),
			),
		)
	);

	// Integrations (form prefill) — its own handle, JSON /data route.
	wp_register_style(
		'soge-lookup-integrations',
		SOGE_LOOKUP_URL . 'public/integrations.css',
		array(),
		SOGE_LOOKUP_VERSION
	);
	wp_register_script(
		'soge-lookup-integrations',
		SOGE_LOOKUP_URL . 'public/integrations.js',
		array(),
		SOGE_LOOKUP_VERSION,
		true
	);
	wp_localize_script(
		'soge-lookup-integrations',
		'sogeLookupData',
		array(
			'dataUrl'      => esc_url_raw( rest_url( 'soge-lookup/v1/data' ) ),
			'dataFallback' => esc_url_raw( add_query_arg( 'rest_route', '/soge-lookup/v1/data', home_url( '/' ) ) ),
			'nonce'        => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'woo'          => class_exists( 'WooCommerce' ),
			'i18n'         => array(
				'searching'    => __( 'Searching…', 'lynbro-soge-lookup' ),
				'error'        => __( 'Lookup failed. Please try again.', 'lynbro-soge-lookup' ),
				'empty'        => __( 'Please enter a value first.', 'lynbro-soge-lookup' ),
				'vehicleFound' => __( 'Vehicle found.', 'lynbro-soge-lookup' ),
				'companyFound' => __( 'Company found.', 'lynbro-soge-lookup' ),
				/* translators: %s: vehicle description, e.g. "RENAULT Captur". */
				'yourCar'      => __( 'Your car: %s', 'lynbro-soge-lookup' ),
				/* translators: %s: vehicle description. */
				'fits'         => __( '%s — looks like a match', 'lynbro-soge-lookup' ),
				/* translators: %s: vehicle description. */
				'mayNotFit'    => __( '%s — this part may not fit your car', 'lynbro-soge-lookup' ),
			),
		)
	);
}
// Registered on init so the 'soge-lookup' style handle also resolves inside
// the block editor (block.json "style" references it by handle).
add_action( 'init', 'soge_lookup_register_assets', 20 );

/**
 * Register the dynamic Gutenberg blocks (server-rendered, no build step).
 */
function soge_lookup_register_blocks() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}
	register_block_type( SOGE_LOOKUP_DIR . 'blocks/vehicle' );
	register_block_type( SOGE_LOOKUP_DIR . 'blocks/company' );
	register_block_type( SOGE_LOOKUP_DIR . 'blocks/prefill' );
}
add_action( 'init', 'soge_lookup_register_blocks' );

/**
 * Expose role labels + field-mapping presets to the prefill block editor.
 */
function soge_lookup_block_editor_data() {
	if ( ! function_exists( 'wp_add_inline_script' ) ) {
		return;
	}
	$data = array(
		'roles'   => Soge_Lookup_Integrations::roles(),
		'presets' => Soge_Lookup_Integrations::presets(),
	);
	wp_add_inline_script( 'wp-blocks', 'window.sogePrefillEditor = ' . wp_json_encode( $data ) . ';', 'before' );

	// Editor sidebar panel: look a vehicle/company up once, store it as this
	// entry's custom fields, then show any field with core blocks.
	wp_enqueue_script(
		'soge-lookup-editor-panel',
		SOGE_LOOKUP_URL . 'admin/editor-panel.js',
		array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-api-fetch', 'wp-editor' ),
		SOGE_LOOKUP_VERSION,
		true
	);
	// Makes the panel's own strings translatable (WordPress serves the JSON
	// translation files generated for the plugin).
	if ( function_exists( 'wp_set_script_translations' ) ) {
		wp_set_script_translations( 'soge-lookup-editor-panel', 'lynbro-soge-lookup', SOGE_LOOKUP_DIR . 'languages' );
	}
	wp_localize_script(
		'soge-lookup-editor-panel',
		'sogeLookupEditor',
		array(
			'prefix' => Soge_Lookup_Meta::PREFIX,
			'fields' => Soge_Lookup_Meta::fields(),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'soge_lookup_block_editor_data' );

/**
 * Bootstrap runtime pieces.
 */
function soge_lookup_init() {
	Soge_Lookup_Shortcode::register();
	Soge_Lookup_Integrations::register();
	Soge_Lookup_WooCommerce::register();
	Soge_Lookup_Suite::register();
	Soge_Lookup_Meta::register();
	Soge_Lookup_Search::register();
	new Soge_Lookup_REST();
	Soge_Lookup_Data::register();
}
add_action( 'plugins_loaded', 'soge_lookup_init' );

/**
 * Register the Elementor "Soge Lookup Prefill" widget when Elementor is active.
 */
function soge_lookup_elementor_init() {
	static $done = false;
	// Elementor fires `elementor/loaded` while its own main file loads, which is
	// before this plugin is even read (plugins load alphabetically), so hooking
	// that action alone would silently never run. Catch up on plugins_loaded and
	// keep the action for the load orders where Elementor does come later.
	if ( $done || ! did_action( 'elementor/loaded' ) ) {
		return;
	}
	$done = true;
	require_once SOGE_LOOKUP_DIR . 'includes/class-elementor.php';
	Soge_Lookup_Elementor::init();
}
add_action( 'elementor/loaded', 'soge_lookup_elementor_init' );
add_action( 'plugins_loaded', 'soge_lookup_elementor_init', 20 );

/**
 * Register the classic widget for non-block themes.
 */
function soge_lookup_register_widget() {
	register_widget( 'Soge_Lookup_Widget' );
}
add_action( 'widgets_init', 'soge_lookup_register_widget' );

/**
 * Activation: seed version option.
 */
function soge_lookup_activate() {
	add_option( 'lynbro_soge_version', SOGE_LOOKUP_VERSION );
	if ( function_exists( 'soge_lookup_onboarding_activate' ) ) {
		soge_lookup_onboarding_activate();
	}
}
register_activation_hook( __FILE__, 'soge_lookup_activate' );

/**
 * Deactivation: drop cached API responses (settings are kept).
 */
function soge_lookup_deactivate() {
	Soge_Lookup_API_Client::flush_cache();
}
register_deactivation_hook( __FILE__, 'soge_lookup_deactivate' );

/**
 * Let anonymous requests to this plugin's public routes through when they
 * carry an expired REST nonce.
 *
 * Pages cached before this version still embed the nonce and send it, and
 * WordPress rejects an invalid nonce with rest_cookie_invalid_nonce before
 * the route's own checks run. Only for /soge-lookup/v1/ and only when nobody is
 * logged in: the request then runs as user 0 either way.
 *
 * @param WP_Error|null|true $result Authentication result so far.
 * @return WP_Error|null|true
 */
function soge_lookup_rest_stale_nonce( $result ) {
	if ( ! is_wp_error( $result ) || 'rest_cookie_invalid_nonce' !== $result->get_error_code() || is_user_logged_in() ) {
		return $result;
	}
	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
	return 0 === strpos( $route, '/soge-lookup/v1/' ) ? null : $result;
}
add_filter( 'rest_authentication_errors', 'soge_lookup_rest_stale_nonce', 110 );
