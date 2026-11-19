<?php
/**
 * REST proxy: the browser talks to this site, this site talks to Soge.dk.
 *
 * Public lookup routes are read-only, strictly validated and rate-limited per
 * visitor IP (only a salted hash of the IP is ever stored). The connection
 * test route requires manage_options.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_REST {

	const NS = 'soge-lookup/v1';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// WordPress only sends no-cache headers on REST responses for logged-in
		// users, and some cache plugins cache the REST API by default. Our
		// routes answer per-visitor lookups, so mark them explicitly.
		add_filter( 'rest_send_nocache_headers', array( __CLASS__, 'force_nocache' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_store_header' ), 10, 3 );
	}

	/**
	 * Whether the current request targets one of our routes.
	 *
	 * @param string $route Route path.
	 * @return bool
	 */
	private static function is_ours( string $route ): bool {
		return 0 === strpos( ltrim( $route, '/' ), self::NS . '/' );
	}

	/**
	 * Ask core for no-cache headers on our routes, for anonymous visitors too.
	 *
	 * @param bool $send Core's decision (defaults to is_user_logged_in()).
	 * @return bool
	 */
	public static function force_nocache( $send ) {
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] )
			? (string) $GLOBALS['wp']->query_vars['rest_route']
			: '';
		return self::is_ours( $route ) ? true : $send;
	}

	/**
	 * Add an explicit no-store header to our own responses, so page caches and
	 * CDNs never keep a lookup answer.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public static function no_store_header( $response, $server, $request ) {
		if ( $response instanceof WP_REST_Response && $request instanceof WP_REST_Request
			&& self::is_ours( (string) $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		}
		return $response;
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'lookup' ),
				'permission_callback' => array( $this, 'check_rate_limit' ),
				'args'                => array(
					'type' => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'vehicle', 'company' ),
						'sanitize_callback' => 'sanitize_key',
						// A custom sanitize_callback switches off schema validation, so the enum is
						// checked here — on the sanitized value, as "Vehicle" has always worked.
						'validate_callback' => static function ( $value ) {
							return in_array( sanitize_key( (string) $value ), array( 'vehicle', 'company' ), true );
						},
					),
					'q'    => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_query' ),
					),
				),
			)
		);

		// Live external-source sections (inspections, mileage, insurance,
		// recalls). Slow by nature (0.3–3s each), so they are fetched after the
		// card is already rendered — never during page render.
		register_rest_route(
			self::NS,
			'/details',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'details' ),
				'permission_callback' => array( __CLASS__, 'check_rate_limit' ),
				'args'                => array(
					'q' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( __CLASS__, 'validate_query' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_connection' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Validate the visitor-supplied query string.
	 *
	 * @param string $value Raw value.
	 * @return bool
	 */
	public static function validate_query( $value ): bool {
		$value = trim( (string) $value );
		// Plates, VINs, CVR numbers, company names — letters/digits/space and
		// a few name characters. Hard length cap keeps the upstream URL sane.
		return '' !== $value
			&& strlen( $value ) <= 60
			&& (bool) preg_match( '/^[\p{L}\p{N} .,\'&\-]+$/u', $value );
	}

	/**
	 * Per-IP rate limit for public lookups. Acts as the permission callback.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return true|WP_Error
	 */
	public static function check_rate_limit( $request = null ) {
		// WordPress calls the permission callback a second time for the same
		// request, while building the Allow header (rest_send_allow_header), so
		// counting on every call charged each lookup twice: visitors were cut off
		// at half the configured limit. One verdict per request object.
		// The request object is kept with its verdict, so its id cannot be reused
		// by a later request in the same process (tests, batch dispatch).
		static $verdicts = array();
		if ( ! $request instanceof WP_REST_Request ) {
			return self::rate_verdict( $request );
		}
		$id = spl_object_hash( $request );
		if ( isset( $verdicts[ $id ] ) && $verdicts[ $id ][0] === $request ) {
			return $verdicts[ $id ][1];
		}
		if ( count( $verdicts ) > 50 ) {
			$verdicts = array();
		}
		$verdicts[ $id ] = array( $request, self::rate_verdict( $request ) );
		return $verdicts[ $id ][1];
	}

	/**
	 * Count one lookup against the visitor's per-minute allowance.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return true|WP_Error
	 */
	private static function rate_verdict( $request ) {
		$settings = soge_lookup_settings();

		/** Filter the per-IP visitor lookups allowed per minute. */
		$limit = (int) apply_filters( 'soge_lookup_rate_limit', $settings['rate_limit'] );

		// The live sections of a vehicle card the same visitor has just looked up
		// are part of that one lookup, not a second one.
		if ( $request instanceof WP_REST_Request && '/' . self::NS . '/details' === $request->get_route()
			&& get_transient( self::seen_key( (string) $request['q'] ) ) ) {
			return true;
		}

		// Only a salted hash is stored — never the raw IP.
		$key   = 'lynbro_soge_rl_' . hash_hmac( 'sha256', self::client_ip(), wp_salt( 'auth' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error(
				'soge_lookup_rate_limited',
				__( 'Too many lookups. Please wait a minute and try again.', 'lynbro-soge-lookup' ),
				array( 'status' => 429 )
			);
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * The visitor IP the limiter counts.
	 *
	 * @return string
	 */
	private static function client_ip(): string {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Transient key marking "this visitor just looked up this vehicle" (salted hash only).
	 *
	 * @param string $q Plate or VIN as sent.
	 * @return string
	 */
	private static function seen_key( string $q ): string {
		return 'lynbro_soge_seen_' . substr( hash_hmac( 'sha256', self::client_ip() . '|' . strtoupper( trim( sanitize_text_field( $q ) ) ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Public lookup: proxy to Soge.dk and return server-rendered HTML.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function lookup( WP_REST_Request $request ): WP_REST_Response {
		$type = (string) $request['type'];
		$q    = trim( (string) $request['q'] );

		if ( 'vehicle' === $type ) {
			$vehicle = Soge_Lookup_Render::vehicle_result( $q );
			if ( $vehicle['ok'] ) {
				set_transient( self::seen_key( $q ), 1, 2 * MINUTE_IN_SECONDS );
			}
			$result  = array( 'ok' => $vehicle['ok'] );
			$html    = $vehicle['html'];
		} else {
			$result = Soge_Lookup_API_Client::companies( $q );
			$html   = $result['ok']
				? Soge_Lookup_Render::company_results( $result['data'], $q )
				: Soge_Lookup_Render::notice( Soge_Lookup_Render::error_message( $result['error'] ), 'error' );
		}

		return new WP_REST_Response(
			array(
				'ok'   => (bool) $result['ok'],
				'html' => $html,
			),
			200
		);
	}

	/**
	 * Live vehicle sections, loaded after the card is on screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function details( WP_REST_Request $request ): WP_REST_Response {
		$html = Soge_Lookup_Render::vehicle_live_sections( trim( (string) $request['q'] ) );
		return new WP_REST_Response(
			array(
				'ok'   => '' !== $html,
				'html' => $html,
			),
			200
		);
	}

	/**
	 * Admin connection test: service health + one real keyed request.
	 *
	 * @return WP_REST_Response
	 */
	public function test_connection(): WP_REST_Response {
		$health = Soge_Lookup_API_Client::health();
		if ( ! $health['ok'] ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'Soge.dk is not reachable from this server right now.', 'lynbro-soge-lookup' ),
				),
				200
			);
		}

		// One real request proves the key works end-to-end.
		// Live, never from cache: a key revoked since the last test must show up here.
		$probe = Soge_Lookup_API_Client::companies( 'lego', 1, true );
		if ( $probe['ok'] ) {
			$message = __( 'Connected — your Soge.dk API key works.', 'lynbro-soge-lookup' );
		} else {
			$message = Soge_Lookup_Render::error_message( $probe['error'] );
		}
		return new WP_REST_Response(
			array(
				'ok'      => (bool) $probe['ok'],
				'message' => $message,
			),
			200
		);
	}
}
