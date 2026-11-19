<?php
/**
 * Server-side client for the Soge.dk public API (https://soge.dk/api/v1).
 *
 * All requests run from PHP — the API key never reaches the browser and the
 * API itself does not allow cross-origin browser calls. Responses are cached
 * in transients; Soge.dk terms of service cap caching at 48 hours, which the
 * settings layer enforces.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_API_Client {

	const BASE_URL = 'https://soge.dk/api/v1';

	/**
	 * The API key is bound server-side to one device fingerprint (a hash of
	 * the User-Agent), so this UA must stay identical across plugin updates.
	 * Version metering goes through X-Soge-Client instead.
	 */
	const USER_AGENT = 'Soge-Lookup-WordPress';

	const CACHE_PREFIX = 'lynbro_soge_';

	/**
	 * Perform a GET request against the API, with transient caching.
	 *
	 * @param string               $path  Path relative to /api/v1, e.g. "/vehicles/AB12345".
	 * @param array<string,string> $query Optional query args.
	 * @param bool                 $skip_cache Force a live request.
	 * @return array{ok:bool,status:int,data:mixed,error:string,cached:bool,retry_after:int}
	 */
	public static function get( string $path, array $query = array(), bool $skip_cache = false ): array {
		$settings = soge_lookup_settings();
		$api_key  = soge_lookup_decrypt( (string) $settings['api_key'] );

		if ( '' === $api_key ) {
			return self::result( false, 0, null, 'no_key' );
		}

		// The key hash is part of the cache key so switching Soge.dk accounts
		// (e.g. after a plan upgrade) never serves answers cached for the old key.
		$cache_key = self::CACHE_PREFIX . sha1( $path . '?' . wp_json_encode( $query ) . '|' . substr( sha1( $api_key ), 0, 12 ) );
		if ( ! $skip_cache ) {
			$hit = get_transient( $cache_key );
			if ( is_array( $hit ) ) {
				self::bump_stat( 'cache_hits', $path );
				$hit['cached'] = true;
				return $hit;
			}
		}

		$url = self::BASE_URL . $path;
		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 12,
				'user-agent' => self::USER_AGENT,
				'headers'    => array(
					'X-API-KEY'     => $api_key,
					'X-Soge-Client' => 'soge-wp/' . SOGE_LOOKUP_VERSION,
					'Accept'        => 'application/json',
				),
			)
		);

		self::bump_stat( 'api_requests', $path );

		if ( is_wp_error( $response ) ) {
			self::log_error( $path, 0, $response->get_error_message() );
			return self::result( false, 0, null, 'network' );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 === $status ) {
			$data = is_array( $body ) && array_key_exists( 'data', $body ) ? $body['data'] : $body;

			/** Filter the raw API payload before it is cached and rendered. */
			$data = apply_filters( 'soge_lookup_api_response', $data, $path, $query );

			$out = self::result( true, 200, $data, '' );

			/** Filter the cache lifetime (seconds). Hard-capped at 48h by settings. */
			$ttl = (int) apply_filters( 'soge_lookup_cache_ttl', $settings['cache_ttl'] * HOUR_IN_SECONDS, $path );
			set_transient( $cache_key, $out, max( MINUTE_IN_SECONDS, min( 48 * HOUR_IN_SECONDS, $ttl ) ) );
			return $out;
		}

		$message = is_array( $body ) && isset( $body['error'] )
			? ( is_array( $body['error'] ) ? (string) ( $body['error']['message'] ?? '' ) : (string) $body['error'] )
			: '';

		$error = self::error_code_for_status( $status, $message );
		if ( 'keyguard' === $error ) {
			// Key locked to another device/IP — never cache (clears server-side
			// once the user re-issues the key), always log.
			self::log_error( $path, $status, $message );
			return self::result( false, $status, null, 'keyguard' );
		}
		if ( 'plan' === $error ) {
			// Plan gates rarely change — cache the refusal so a free-tier key
			// doesn't re-burn quota on every render of the same card.
			$out = self::result( false, $status, null, 'plan' );
			set_transient( $cache_key, $out, (int) $settings['cache_ttl'] * HOUR_IN_SECONDS );
			return $out;
		}
		if ( 'rate_limited' === $error ) {
			// Quota/rate exceeded — fall back to any stale cache we still have.
			$retry = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			self::log_error( $path, $status, 'rate limited' );
			$out                = self::result( false, $status, null, $error );
			$out['retry_after'] = $retry;
			return $out;
		}

		if ( 'not_found' !== $error ) {
			self::log_error( $path, $status, $message );
		}
		return self::result( false, $status, null, $error );
	}

	/**
	 * Map an HTTP status (+ service message) to a stable internal error code.
	 *
	 * 403 is ambiguous on this API: it is either a plan gate ("requires a paid
	 * plan") or the keyguard rejecting a foreign device/IP — the message text
	 * tells them apart, and the two need very different user guidance.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Service error message (may be '').
	 * @return string
	 */
	private static function error_code_for_status( int $status, string $message = '' ): string {
		switch ( $status ) {
			case 401:
				return 'bad_key';
			case 402:
			case 403:
				if ( preg_match( '/device|bound|blocked|IP/i', $message ) && false === stripos( $message, 'paid plan' ) ) {
					return 'keyguard';
				}
				return 'plan';
			case 404:
				return 'not_found';
			case 429:
				return 'rate_limited';
			default:
				return 'api_error';
		}
	}

	/**
	 * Uniform result envelope.
	 *
	 * @param bool   $ok     Success flag.
	 * @param int    $status HTTP status (0 = transport failure).
	 * @param mixed  $data   Payload.
	 * @param string $error  Stable error code ('' when ok).
	 * @return array{ok:bool,status:int,data:mixed,error:string,cached:bool,retry_after:int}
	 */
	private static function result( bool $ok, int $status, $data, string $error ): array {
		return array(
			'ok'          => $ok,
			'status'      => $status,
			'data'        => $data,
			'error'       => $error,
			'cached'      => false,
			'retry_after' => 0,
		);
	}

	/* ---------------------------------------------------------------------
	 * Typed lookups used by renderers and REST.
	 * ------------------------------------------------------------------ */

	/**
	 * Vehicle by registration number or VIN.
	 *
	 * @param string $identifier Plate or VIN.
	 * @return array Result envelope.
	 */
	public static function vehicle( string $identifier ): array {
		return self::get( '/vehicles/' . rawurlencode( $identifier ) );
	}

	/**
	 * Company search by CVR, name or free text.
	 *
	 * @param string $query Search query.
	 * @param int    $page       Page number.
	 * @param bool   $skip_cache Force a live request (connection test).
	 * @return array Result envelope.
	 */
	public static function companies( string $query, int $page = 1, bool $skip_cache = false ): array {
		$args = $page > 1 ? array( 'page' => (string) $page ) : array();
		return self::get( '/companies/' . rawurlencode( $query ), $args, $skip_cache );
	}

	/**
	 * The whole vehicle record in one call (registry data only — no external
	 * live sources, so it stays ~0.2s and is safe during page render).
	 *
	 * Included on paid Soge.dk plans; on a free key the service answers 402/403
	 * and callers fall back to vehicle().
	 *
	 * @param string $identifier Plate or VIN.
	 * @return array Result envelope.
	 */
	public static function vehicle_full( string $identifier ): array {
		return self::get(
			'/koretoj/' . rawurlencode( $identifier ) . '/full',
			array( 'include_live' => 'false' )
		);
	}

	/**
	 * Danish green owner tax (grøn ejerafgift / CO2-afgift) + inspection
	 * schedule. Available on every plan, including free keys.
	 *
	 * @param string $identifier Plate or VIN.
	 * @return array Result envelope.
	 */
	public static function vehicle_tax( string $identifier ): array {
		return self::get( '/koretoj/' . rawurlencode( $identifier ) . '/tax' );
	}

	/**
	 * Lightweight company lookup for form autofill.
	 *
	 * Returns exactly the fields a form needs (name, split address, VAT, status)
	 * in ~5 KB, against ~750 KB for a full Virk document search — so this is the
	 * path the prefill engine uses. Available on every plan.
	 *
	 * @param string $query CVR number, name or free text.
	 * @param int    $limit Max results.
	 * @return array Result envelope.
	 */
	public static function company_autocomplete( string $query, int $limit = 5 ): array {
		return self::get(
			'/cvr/autocomplete',
			array(
				'q'     => $query,
				'limit' => (string) max( 1, min( 25, $limit ) ),
			)
		);
	}

	/**
	 * Plan-dependent vehicle sections backed by LIVE external sources.
	 *
	 * These take 0.3–3s each, so they must never run during page render — the
	 * renderers fetch them through the REST /details route after the card is
	 * already on screen. The service answers 402/403 on plans that do not
	 * include them; callers render that as a neutral notice.
	 *
	 * @param string $identifier Plate or VIN.
	 * @param string $section    inspections | insurance | recalls | odometer | liens | valuations.
	 * @return array Result envelope.
	 */
	public static function vehicle_section( string $identifier, string $section ): array {
		$allowed = array( 'inspections', 'insurance', 'recalls', 'odometer', 'liens', 'valuations', 'ev-specs', 'safety-alerts' );
		if ( ! in_array( $section, $allowed, true ) ) {
			return self::result( false, 0, null, 'api_error' );
		}
		return self::get( '/koretoj/' . rawurlencode( $identifier ) . '/' . $section );
	}

	/**
	 * Health probe. No API key required (or sent); key validity is checked
	 * separately by the connection test via a real keyed request.
	 *
	 * @return array Result envelope.
	 */
	public static function health(): array {
		$response = wp_remote_get(
			self::BASE_URL . '/health',
			array(
				'timeout'    => 8,
				'user-agent' => self::USER_AGENT,
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::result( false, 0, null, 'network' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return self::result( 200 === $status, $status, $body, 200 === $status ? '' : 'api_error' );
	}

	/* ---------------------------------------------------------------------
	 * Stats, log, cache maintenance.
	 * ------------------------------------------------------------------ */

	/**
	 * Increment a counter in the stats option, and keep a 30-day daily history
	 * plus a per-kind breakdown so the Statistics tab can show how the quota is
	 * actually being spent — which requests, on which days, and how much of that
	 * the cache absorbed.
	 *
	 * @param string $key  Counter name: api_requests, cache_hits or errors.
	 * @param string $path API path the counter belongs to, for the breakdown.
	 */
	private static function bump_stat( string $key, string $path = '' ) {
		$stats = get_option( SOGE_LOOKUP_OPT_STATS, array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}
		$stats[ $key ] = (int) ( $stats[ $key ] ?? 0 ) + 1;

		if ( 'cache_hits' !== $key ) {
			$stats['last_request'] = time();
		}

		$kind = self::path_kind( $path );
		if ( '' !== $kind ) {
			$by_kind          = isset( $stats['by_kind'] ) && is_array( $stats['by_kind'] ) ? $stats['by_kind'] : array();
			$by_kind[ $kind ] = (int) ( $by_kind[ $kind ] ?? 0 ) + 1;
			$stats['by_kind'] = $by_kind;
		}

		$daily = isset( $stats['daily'] ) && is_array( $stats['daily'] ) ? $stats['daily'] : array();
		$today = wp_date( 'Y-m-d' );
		$short = array(
			'api_requests' => 'api',
			'cache_hits'   => 'cache',
			'errors'       => 'err',
		);
		if ( isset( $short[ $key ] ) ) {
			$slot                     = isset( $daily[ $today ] ) && is_array( $daily[ $today ] ) ? $daily[ $today ] : array();
			$slot[ $short[ $key ] ]   = (int) ( $slot[ $short[ $key ] ] ?? 0 ) + 1;
			$daily[ $today ]          = $slot;
		}
		// Keep the option small: a month of history is plenty to spot a trend.
		if ( count( $daily ) > 30 ) {
			ksort( $daily );
			$daily = array_slice( $daily, -30, null, true );
		}
		$stats['daily'] = $daily;

		update_option( SOGE_LOOKUP_OPT_STATS, $stats, false );
	}

	/**
	 * Which kind of lookup a path belongs to, for the statistics breakdown.
	 *
	 * @param string $path API path.
	 * @return string vehicle|company|extended|'' when unknown.
	 */
	private static function path_kind( string $path ): string {
		if ( '' === $path ) {
			return '';
		}
		if ( 0 === strpos( $path, '/companies' ) ) {
			return 'company';
		}
		if ( 0 === strpos( $path, '/vehicles' ) ) {
			return 'vehicle';
		}
		if ( 0 === strpos( $path, '/koretoj' ) ) {
			// /koretoj/{id}/full and /tax are part of the main card; the rest are
			// the opt-in extended sections, each its own live registry call.
			return ( false !== strpos( $path, '/full' ) || false !== strpos( $path, '/tax' ) ) ? 'vehicle' : 'extended';
		}
		return '';
	}

	/**
	 * Append to the rolling error log (last 200 entries, no user input stored).
	 *
	 * @param string $path    API path.
	 * @param int    $status  HTTP status.
	 * @param string $message Short message.
	 */
	private static function log_error( string $path, int $status, string $message ) {
		$log = get_option( SOGE_LOOKUP_OPT_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$log[] = array(
			'time'    => time(),
			'path'    => substr( $path, 0, 100 ),
			'status'  => $status,
			'message' => substr( sanitize_text_field( $message ), 0, 200 ),
		);
		update_option( SOGE_LOOKUP_OPT_LOG, array_slice( $log, -200 ), false );
		self::bump_stat( 'errors', $path );
	}

	/**
	 * Delete all cached API responses (used on deactivation and from Tools).
	 */
	public static function flush_cache() {
		global $wpdb;
		// Transients live in wp_options; delete both value and timeout rows.
		$like = $wpdb->esc_like( '_transient_' . self::CACHE_PREFIX ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$like = $wpdb->esc_like( '_transient_timeout_' . self::CACHE_PREFIX ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
