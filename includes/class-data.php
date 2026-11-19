<?php
/**
 * Structured data layer: machine-readable vehicle/company records + a JSON REST
 * route that the integrations engine (form autofill) consumes.
 *
 * The original /lookup route returns rendered HTML for display cards. Autofill
 * needs DATA, so this adds a sibling route /soge-lookup/v1/data that returns a
 * normalized, flat, machine-keyed object. Same server-side API client, same
 * per-IP rate limit and wp_rest nonce as the HTML route.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Data {

	const NS = 'soge-lookup/v1';

	/**
	 * Hook REST registration.
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the structured-data route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/data',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_data' ),
				// Reuse the exact per-IP rate limiter used by the HTML route.
				'permission_callback' => array( 'Soge_Lookup_REST', 'check_rate_limit' ),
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
						'validate_callback' => array( 'Soge_Lookup_REST', 'validate_query' ),
					),
				),
			)
		);
	}

	/**
	 * REST callback: normalized JSON for a vehicle or company lookup.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_data( WP_REST_Request $request ): WP_REST_Response {
		$type = (string) $request['type'];
		$q    = trim( (string) $request['q'] );

		if ( 'vehicle' === $type ) {
			$res = Soge_Lookup_API_Client::vehicle( $q );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
				return self::error_response( $res['error'] );
			}
			return new WP_REST_Response(
				array(
					'ok'     => true,
					'type'   => 'vehicle',
					'cached' => ! empty( $res['cached'] ),
					'data'   => self::vehicle_fields( $res['data'] ),
				),
				200
			);
		}

		// Fast path: the autocomplete endpoint returns exactly the fields a form
		// needs (~5 KB) instead of a full Virk document (~750 KB).
		$cvr  = self::cvr_from_query( $q );
		$pick = static function ( array $data ) use ( $cvr ) {
			return '' !== $cvr ? self::match_cvr_record( $data, $cvr ) : self::first_company_record( $data );
		};

		$res    = Soge_Lookup_API_Client::company_autocomplete( '' !== $cvr ? $cvr : $q, 1 );
		$record = null;
		if ( $res['ok'] && is_array( $res['data'] ) ) {
			$record = $pick( $res['data'] );
		}
		if ( null === $record ) {
			// Fall back to the full search (older API builds, or no autocomplete hit).
			$res = Soge_Lookup_API_Client::companies( '' !== $cvr ? $cvr : $q );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
				return self::error_response( $res['error'] );
			}
			$record = $pick( $res['data'] );
		}
		if ( null === $record ) {
			return self::error_response( 'not_found' );
		}
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'type'   => 'company',
				'cached' => ! empty( $res['cached'] ),
				'data'   => self::company_fields( $record ),
			),
			200
		);
	}

	/**
	 * Uniform error response (200 body with ok:false, matching the HTML route).
	 *
	 * @param string $code Error code from the API envelope.
	 * @return WP_REST_Response
	 */
	private static function error_response( string $code ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'ok'      => false,
				'error'   => $code,
				'message' => Soge_Lookup_Render::error_message( $code ),
			),
			200
		);
	}

	/* ---------------------------------------------------------------------
	 * Normalizers
	 * ------------------------------------------------------------------ */

	/**
	 * First non-empty scalar among candidate keys (case-insensitive).
	 *
	 * @param array         $data Payload.
	 * @param array<string> $keys Candidate keys.
	 * @return string
	 */
	private static function pick( array $data, array $keys ): string {
		$lower = array();
		foreach ( $data as $k => $v ) {
			$lower[ strtolower( (string) $k ) ] = $v;
		}
		foreach ( $keys as $key ) {
			$v = $lower[ strtolower( $key ) ] ?? null;
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				return trim( (string) $v );
			}
		}
		return '';
	}

	/**
	 * Flatten a DMR vehicle payload to stable machine keys used by autofill.
	 *
	 * Field-key candidates mirror Soge_Lookup_Render::vehicle_rows() (verified
	 * against the live DMR payload, 2026-08) so display and data stay in sync.
	 *
	 * @param array $data Raw vehicle payload.
	 * @return array<string,string>
	 */
	public static function vehicle_fields( array $data ): array {
		if ( isset( $data['vehicle'] ) && is_array( $data['vehicle'] ) ) {
			$data = $data['vehicle'];
		}

		$map = array(
			'make'               => array( 'maerke_navn', 'maerke', 'make' ),
			'model'              => array( 'model_navn', 'model' ),
			'variant'            => array( 'variant_navn', 'variant' ),
			'plate'              => array( 'registrering_nummer', 'registreringsnummer', 'plate' ),
			'vin'                => array( 'stel_nummer', 'stelnummer', 'vin' ),
			'first_registration' => array( 'foerste_registrering', 'first_registration' ),
			'status'             => array( 'status', 'registreringsstatus' ),
			'kind'               => array( 'art_navn', 'art', 'kind' ),
			'usage'              => array( 'anvendelse_navn', 'anvendelse' ),
			'body'               => array( 'karrosseri', 'body' ),
			'fuel'               => array( 'drivkraft_navn', 'drivkraft', 'fuel' ),
			'colour'             => array( 'farve', 'colour', 'color' ),
			'model_year'         => array( 'model_aar', 'modelaar', 'model_year' ),
			'km_per_liter'       => array( 'km_per_liter' ),
			'co2'                => array( 'co2_udslip' ),
			'euro_norm'          => array( 'norm' ),
			'engine_ccm'         => array( 'slag_volumen', 'engine_ccm' ),
			'power_kw'           => array( 'effekt' ),
			'odometer'           => array( 'kmstand' ),
			'total_weight'       => array( 'total_vaegt', 'teknisk_total_vaegt', 'total_weight' ),
		);

		$out = array();
		foreach ( $map as $key => $candidates ) {
			$value = self::pick( $data, $candidates );
			if ( '' !== $value ) {
				$out[ $key ] = $value;
			}
		}

		$out['title'] = trim(
			( $out['make'] ?? '' ) . ' ' . ( $out['model'] ?? '' ) . ' ' . ( $out['variant'] ?? '' )
		);

		/**
		 * Filter the normalized machine-keyed vehicle record.
		 *
		 * @param array $out  Normalized record.
		 * @param array $data Raw payload.
		 */
		return (array) apply_filters( 'soge_lookup_vehicle_data', $out, $data );
	}

	/**
	 * The CVR number a query asks for, or '' when it is a name search.
	 *
	 * Accepts "10403782", "DK10403782", "DK-10 40 37 82" and similar.
	 *
	 * @param string $q Visitor input.
	 * @return string 8 digits or ''.
	 */
	public static function cvr_from_query( string $q ): string {
		$q = preg_replace( '/^\s*DK\s*-?/i', '', $q );
		$q = preg_replace( '/[\s.\-]+/', '', (string) $q );
		return (bool) preg_match( '/^\d{8}$/', (string) $q ) ? (string) $q : '';
	}

	/**
	 * Every company record in a /companies or /cvr/autocomplete envelope.
	 *
	 * @param array $data Payload.
	 * @return array<int,array>
	 */
	public static function company_records( array $data ): array {
		if ( isset( $data['hits']['hits'] ) && is_array( $data['hits']['hits'] ) ) {
			return array_values( array_filter( $data['hits']['hits'], 'is_array' ) );
		}
		foreach ( array( 'results', 'companies', 'items' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				return array_values( array_filter( $data[ $key ], 'is_array' ) );
			}
		}
		if ( isset( $data[0] ) && is_array( $data[0] ) ) {
			return array_values( array_filter( $data, 'is_array' ) );
		}
		if ( '' !== self::pick( $data, array( 'cvrNummer', 'cvr', 'cvrnummer', 'navn', 'name' ) ) ) {
			return array( $data );
		}
		return array();
	}

	/**
	 * The record whose CVR is exactly $cvr, or null.
	 *
	 * The service answers an unknown CVR with its nearest search hits — a
	 * different company. A form prefilled from that would put another firm's
	 * name and address on a B2B invoice, so a CVR query only ever accepts an
	 * exact match.
	 *
	 * @param array  $data Payload.
	 * @param string $cvr  8-digit CVR.
	 * @return array|null
	 */
	public static function match_cvr_record( array $data, string $cvr ) {
		foreach ( self::company_records( $data ) as $record ) {
			$fields = self::company_fields( $record );
			if ( preg_replace( '/\D+/', '', (string) ( $fields['cvr'] ?? '' ) ) === $cvr ) {
				return $record;
			}
		}
		return null;
	}

	/**
	 * Extract the first usable company record from a /companies envelope.
	 *
	 * @param array $data Payload from companies().
	 * @return array|null
	 */
	private static function first_company_record( array $data ) {
		// /cvr/autocomplete → { results: [ … ], antal: n }
		if ( isset( $data['results'][0] ) && is_array( $data['results'][0] ) ) {
			return $data['results'][0];
		}
		if ( isset( $data['hits']['hits'][0] ) && is_array( $data['hits']['hits'][0] ) ) {
			return $data['hits']['hits'][0];
		}
		foreach ( array( 'companies', 'items', 'results' ) as $key ) {
			if ( isset( $data[ $key ][0] ) && is_array( $data[ $key ][0] ) ) {
				return $data[ $key ][0];
			}
		}
		if ( isset( $data[0] ) && is_array( $data[0] ) ) {
			return $data[0];
		}
		if ( '' !== self::pick( $data, array( 'cvrNummer', 'cvr', 'cvrnummer', 'navn', 'name' ) ) ) {
			return $data;
		}
		return null;
	}

	/**
	 * Flatten a CVR/Virk company record to stable machine keys.
	 *
	 * Mirrors Soge_Lookup_Render::normalize_company() but returns a richer,
	 * split address (street/postcode/city) suited to form autofill.
	 *
	 * @param array $c Raw company record.
	 * @return array<string,string|bool>
	 */
	public static function company_fields( array $c ): array {
		// Shape A: the lightweight /cvr/autocomplete record — already flat and
		// pre-split into exactly the fields a form needs.
		if ( isset( $c['adresse_tekst'] ) || ( isset( $c['navn'], $c['adresse']['vejnavn'] ) ) ) {
			$a      = isset( $c['adresse'] ) && is_array( $c['adresse'] ) ? $c['adresse'] : array();
			$street = trim(
				(string) ( $a['vejnavn'] ?? '' ) . ' '
				. (string) ( $a['husnr'] ?? '' ) . (string) ( $a['bogstav'] ?? '' )
			);
			$cvr = self::pick( $c, array( 'cvr' ) );
			$out = array(
				'name'      => self::pick( $c, array( 'navn' ) ),
				'cvr'       => $cvr,
				'vat'       => self::pick( $c, array( 'vat' ) ) ?: ( '' !== $cvr ? 'DK' . $cvr : '' ),
				'form'      => self::pick( $c, array( 'form_navn', 'form' ) ),
				'branch'    => isset( $c['branche']['tekst'] ) ? (string) $c['branche']['tekst'] : '',
				'street'    => $street,
				'postcode'  => trim( (string) ( $a['postnr'] ?? '' ) ),
				'city'      => trim( (string) ( $a['by'] ?? '' ) ),
				'address'   => self::pick( $c, array( 'adresse_tekst' ) ),
				'protected' => false,
			);
			/** This filter documented on the full-record branch below. */
			return (array) apply_filters( 'soge_lookup_company_data', $out, $c );
		}

		if ( isset( $c['_source'] ) && is_array( $c['_source'] ) ) {
			$c = $c['_source'];
		}
		if ( isset( $c['Vrvirksomhed'] ) && is_array( $c['Vrvirksomhed'] ) ) {
			$c = $c['Vrvirksomhed'];
		}

		$meta = isset( $c['virksomhedMetadata'] ) && is_array( $c['virksomhedMetadata'] ) ? $c['virksomhedMetadata'] : array();

		$name = isset( $meta['nyesteNavn']['navn'] ) ? (string) $meta['nyesteNavn']['navn'] : '';
		if ( '' === $name ) {
			$name = self::pick( $c, array( 'navn', 'name', 'virksomhedsnavn' ) );
		}

		$form = isset( $meta['nyesteVirksomhedsform']['langBeskrivelse'] ) ? (string) $meta['nyesteVirksomhedsform']['langBeskrivelse'] : '';
		if ( '' === $form ) {
			$form = self::pick( $c, array( 'virksomhedsform', 'legal_form', 'form' ) );
		}

		$branch = isset( $meta['nyesteHovedbranche']['branchetekst'] ) ? (string) $meta['nyesteHovedbranche']['branchetekst'] : '';
		if ( '' === $branch ) {
			$branch = self::pick( $c, array( 'branche', 'branchetekst', 'industry', 'hovedbranche' ) );
		}

		$street   = '';
		$postcode = '';
		$city     = '';
		$a        = isset( $meta['nyesteBeliggenhedsadresse'] ) && is_array( $meta['nyesteBeliggenhedsadresse'] ) ? $meta['nyesteBeliggenhedsadresse'] : null;
		if ( $a ) {
			$street   = trim( (string) ( $a['vejnavn'] ?? '' ) . ' ' . (string) ( $a['husnummerFra'] ?? '' ) . (string) ( $a['bogstavFra'] ?? '' ) );
			$postcode = trim( (string) ( $a['postnummer'] ?? '' ) );
			$city     = trim( (string) ( $a['postdistrikt'] ?? '' ) );
		}
		if ( '' === $street ) {
			$street = self::pick( $c, array( 'adresse', 'address', 'fuldAdresse' ) );
		}

		$address = trim( $street . ( '' !== $street && ( '' !== $postcode || '' !== $city ) ? ', ' : '' ) . trim( $postcode . ' ' . $city ) );

		$cvr = self::pick( $c, array( 'cvrNummer', 'cvr', 'cvrnummer', 'cvr_number' ) );

		$out = array(
			'name'      => $name,
			'cvr'       => $cvr,
			'vat'       => '' !== $cvr ? 'DK' . $cvr : '',
			'form'      => $form,
			'branch'    => $branch,
			'street'    => $street,
			'postcode'  => $postcode,
			'city'      => $city,
			'address'   => $address,
			'protected' => ! empty( $c['reklamebeskyttet'] ),
		);

		/**
		 * Filter the normalized machine-keyed company record.
		 *
		 * @param array $out Normalized record.
		 * @param array $c   Raw record.
		 */
		return (array) apply_filters( 'soge_lookup_company_data', $out, $c );
	}
}
