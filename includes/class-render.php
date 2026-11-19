<?php
/**
 * HTML renderers for vehicle / company cards and lookup forms.
 *
 * Every value that reaches the page goes through esc_html/esc_attr/esc_url.
 * Renderers are defensive about payload shape: known fields get proper labels,
 * and lookups tolerate both Danish (DMR/CVR) and English key names.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Render {

	/**
	 * First non-empty scalar among several candidate keys (case-insensitive).
	 *
	 * @param array         $data Payload.
	 * @param array<string> $keys Candidate key names.
	 * @return string '' when absent.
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
	 * Deep link to a page on soge.dk in the configured locale.
	 *
	 * @param string $path Path with a leading slash, already localized below.
	 * @return string Absolute URL.
	 */
	public static function soge_url( string $path ): string {
		$lang = soge_lookup_settings()['link_lang'];
		return 'https://soge.dk/' . $lang . $path;
	}

	/**
	 * Attribution + optional deep link footer under a card.
	 *
	 * @param string $link_url Deep-link URL ('' = no link).
	 * @return string HTML.
	 */
	private static function footer( string $link_url ): string {
		$settings = soge_lookup_settings();
		$html     = '<div class="soge-lookup-footer">';
		if ( $settings['show_link'] && '' !== $link_url ) {
			$html .= '<a href="' . esc_url( $link_url ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'View the full report on Soge.dk', 'lynbro-soge-lookup' ) . '</a> · ';
		}
		$html .= '<span class="soge-lookup-attribution">'
			. esc_html__( 'Data: Soge.dk — official Danish registries (DMR/CVR)', 'lynbro-soge-lookup' )
			. '</span></div>';
		return $html;
	}

	/**
	 * Human message for an API error code.
	 *
	 * @param string $code Error code from the client envelope.
	 * @return string Plain text (unescaped).
	 */
	public static function error_message( string $code ): string {
		switch ( $code ) {
			case 'no_key':
				return __( 'Soge.dk Lookup is not configured yet. Add your API key in the plugin settings.', 'lynbro-soge-lookup' );
			case 'bad_key':
				return __( 'The Soge.dk API key was rejected. Please check it in the plugin settings.', 'lynbro-soge-lookup' );
			case 'plan':
				return __( 'This data is not included in your Soge.dk plan.', 'lynbro-soge-lookup' );
			case 'keyguard':
				// A key works on several devices at once (how many depends on the
				// plan); a 403 here only means every slot is currently busy.
				return __( 'This Soge.dk API key is already in use on other servers, and all device slots for your plan are busy. Use a separate key for this site, or rotate the key in your Soge.dk account to free the slots.', 'lynbro-soge-lookup' );
			case 'not_found':
				return __( 'Nothing found for that query. Please check the value and try again.', 'lynbro-soge-lookup' );
			case 'rate_limited':
				return __( 'The lookup limit has been reached for now. Please try again later.', 'lynbro-soge-lookup' );
			case 'network':
				return __( 'Could not reach Soge.dk. Please try again later.', 'lynbro-soge-lookup' );
			default:
				return __( 'Lookup failed. Please try again later.', 'lynbro-soge-lookup' );
		}
	}

	/**
	 * Inline notice box.
	 *
	 * @param string $message Plain-text message.
	 * @param string $type    info | error.
	 * @return string HTML.
	 */
	public static function notice( string $message, string $type = 'info' ): string {
		$class = 'error' === $type ? ' soge-lookup-notice-error' : '';
		return '<div class="soge-lookup-notice' . esc_attr( $class ) . '">' . esc_html( $message ) . '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Vehicle
	 * ------------------------------------------------------------------ */

	/**
	 * Labeled rows for a vehicle payload.
	 *
	 * @param array $data Vehicle payload.
	 * @return array<string,string> label => value.
	 */
	private static function vehicle_rows( array $data ): array {
		// Key candidates verified against the live DMR payload (2026-08).
		$map = array(
			__( 'Make', 'lynbro-soge-lookup' )              => array( 'maerke_navn', 'maerke', 'make' ),
			__( 'Model', 'lynbro-soge-lookup' )             => array( 'model_navn', 'model' ),
			__( 'Variant', 'lynbro-soge-lookup' )           => array( 'variant_navn', 'variant' ),
			__( 'Registration', 'lynbro-soge-lookup' )      => array( 'registrering_nummer', 'registreringsnummer', 'plate' ),
			__( 'VIN', 'lynbro-soge-lookup' )               => array( 'stel_nummer', 'stelnummer', 'vin' ),
			__( 'First registered', 'lynbro-soge-lookup' )  => array( 'foerste_registrering', 'first_registration' ),
			__( 'Status', 'lynbro-soge-lookup' )            => array( 'status', 'registreringsstatus' ),
			__( 'Kind', 'lynbro-soge-lookup' )              => array( 'art_navn', 'art', 'kind' ),
			__( 'Usage', 'lynbro-soge-lookup' )             => array( 'anvendelse_navn', 'anvendelse' ),
			__( 'Body', 'lynbro-soge-lookup' )              => array( 'karrosseri', 'body' ),
			__( 'Fuel', 'lynbro-soge-lookup' )              => array( 'drivkraft_navn', 'drivkraft', 'fuel' ),
			__( 'Colour', 'lynbro-soge-lookup' )            => array( 'farve', 'colour', 'color' ),
			// model_aar is empty for most records; the service derives it from
			// the first registration date in model_aar_derived.
			__( 'Model year', 'lynbro-soge-lookup' )        => array( 'model_aar', 'model_aar_derived', 'modelaar', 'model_year' ),
			__( 'Fuel economy (km/l)', 'lynbro-soge-lookup' ) => array( 'km_per_liter' ),
			__( 'CO₂ (g/km)', 'lynbro-soge-lookup' )        => array( 'co2_udslip' ),
			__( 'Euro norm', 'lynbro-soge-lookup' )         => array( 'norm' ),
			__( 'Engine size (ccm)', 'lynbro-soge-lookup' ) => array( 'slag_volumen', 'engine_ccm' ),
			__( 'Power (kW)', 'lynbro-soge-lookup' )        => array( 'effekt' ),
			// Real kilometres since the 2026-08-13 API fix (the dump stores
			// thousands; the service now normalises on read). Values sourced
			// from the dump are accurate to ±999 km — the inspection history
			// below carries the exact reading.
			__( 'Odometer (km)', 'lynbro-soge-lookup' )     => array( 'kmstand' ),
			__( 'Total weight (kg)', 'lynbro-soge-lookup' ) => array( 'total_vaegt', 'teknisk_total_vaegt', 'total_weight' ),
		);
		$rows = array();
		foreach ( $map as $label => $keys ) {
			$value = self::pick( $data, $keys );
			if ( '' !== $value ) {
				$rows[ $label ] = $value;
			}
		}

		// Readings that come from the registry dump are rounded down to whole
		// thousands (±999 km), so mark those as approximate. The exact figure
		// per inspection appears in the mileage history further down the card.
		$odo_label = __( 'Odometer (km)', 'lynbro-soge-lookup' );
		if ( isset( $rows[ $odo_label ] ) ) {
			$km = (int) $rows[ $odo_label ];
			if ( $km > 0 ) {
				$rows[ $odo_label ] = ( 0 === $km % 1000 ? '≈ ' : '' ) . number_format_i18n( $km );
			}
		}

		/** Filter the label => value rows shown in the vehicle card. */
		return (array) apply_filters( 'soge_lookup_vehicle_sections', $rows, $data );
	}

	/**
	 * Complete vehicle lookup → HTML: main card plus, when enabled, the
	 * plan-dependent sections (inspections / insurance / recalls). Sections
	 * the Soge.dk plan does not include are skipped silently.
	 *
	 * @param string $identifier Plate or VIN.
	 * @return array{ok:bool,html:string}
	 */
	public static function vehicle_result( string $identifier ): array {
		// One fast registry call. /full (paid plans) carries tax, power in hp,
		// environmental zone and mileage in the same 0.2s response; on a free
		// key the service declines it and we fall back to the basic record.
		$result = Soge_Lookup_API_Client::vehicle_full( $identifier );
		if ( ! $result['ok'] ) {
			$result = Soge_Lookup_API_Client::vehicle( $identifier );
		}
		if ( ! $result['ok'] || ! is_array( $result['data'] ) ) {
			return array(
				'ok'   => false,
				'html' => self::notice( self::error_message( $result['error'] ), 'error' ),
			);
		}

		$extended = self::tax_section( $identifier, $result['data'] );

		// Sections backed by live external sources (inspections, insurance,
		// recalls…) take seconds — never fetch them while rendering the page.
		// The placeholder is filled from the REST /details route once the card
		// is on screen.
		if ( soge_lookup_settings()['extended_sections'] ) {
			$extended .= '<div class="soge-lookup-live" data-soge-live="' . esc_attr( $identifier ) . '"></div>';
		}

		return array(
			'ok'   => true,
			'html' => self::vehicle_card( $result['data'], $extended ),
		);
	}

	/**
	 * Danish green owner tax block. Uses the tax already present in a /full
	 * payload, otherwise asks the (free-tier) /tax endpoint.
	 *
	 * @param string $identifier Plate or VIN.
	 * @param array  $data       Vehicle payload (may embed 'tax').
	 * @return string HTML ('' when the vehicle has no owner tax).
	 */
	private static function tax_section( string $identifier, array $data ): string {
		$tax = null;
		if ( isset( $data['tax']['tax'] ) && is_array( $data['tax']['tax'] ) ) {
			$tax = $data['tax']['tax'];
		} elseif ( isset( $data['tax'] ) && is_array( $data['tax'] ) && isset( $data['tax']['applicable'] ) ) {
			$tax = $data['tax'];
		} else {
			$res = Soge_Lookup_API_Client::vehicle_tax( $identifier );
			if ( $res['ok'] && is_array( $res['data'] ) ) {
				$tax = isset( $res['data']['tax'] ) && is_array( $res['data']['tax'] ) ? $res['data']['tax'] : $res['data'];
			}
		}
		if ( ! is_array( $tax ) || empty( $tax['applicable'] ) ) {
			return '';
		}

		$rows = array();
		if ( ! empty( $tax['per_year'] ) ) {
			$rows[ __( 'Per year', 'lynbro-soge-lookup' ) ] = self::dkk( $tax['per_year'] );
		}
		if ( ! empty( $tax['half_year'] ) ) {
			$rows[ __( 'Per half year', 'lynbro-soge-lookup' ) ] = self::dkk( $tax['half_year'] );
		}
		if ( ! empty( $tax['efficiency_class'] ) ) {
			$rows[ __( 'Efficiency class', 'lynbro-soge-lookup' ) ] = (string) $tax['efficiency_class'];
		}
		if ( ! $rows ) {
			return '';
		}

		$label = 'groen' === ( $tax['regime'] ?? '' )
			? __( 'Green owner tax (grøn ejerafgift)', 'lynbro-soge-lookup' )
			: __( 'Owner tax', 'lynbro-soge-lookup' );

		$html = '<div class="soge-lookup-section"><h4>' . esc_html( $label ) . '</h4><dl class="soge-lookup-rows">';
		foreach ( $rows as $k => $v ) {
			$html .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>';
		}
		$html .= '</dl>';
		if ( ! empty( $tax['notes'][0] ) ) {
			$html .= '<p class="soge-lookup-footer">' . esc_html( (string) $tax['notes'][0] ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Format an amount as Danish kroner.
	 *
	 * @param mixed $amount Numeric amount.
	 * @return string
	 */
	private static function dkk( $amount ): string {
		return number_format_i18n( (float) $amount ) . ' kr.';
	}

	/**
	 * Render the live (external-source) sections for a vehicle. Called from the
	 * REST /details route only — never during page render.
	 *
	 * @param string $identifier Plate or VIN.
	 * @return string HTML ('' when nothing is available on this plan).
	 */
	public static function vehicle_live_sections( string $identifier ): string {
		$sections = array_intersect_key( self::live_section_labels(), array_flip( self::enabled_live_sections() ) );
		$html = '';
		foreach ( $sections as $section => $label ) {
			$sub = Soge_Lookup_API_Client::vehicle_section( $identifier, $section );

			// "No debt registered" is the answer a buyer is looking for, and the
			// registry expresses it by simply having nothing — so an empty or
			// not-found result still renders, unlike every other section. A plan
			// refusal or a transport error stays silent.
			if ( 'liens' === $section
				&& ( ! $sub['ok'] || empty( $sub['data'] ) )
				&& in_array( $sub['error'], array( '', 'not_found' ), true ) ) {
				$html .= self::liens_section( $label, array() );
				continue;
			}

			if ( ! $sub['ok'] || empty( $sub['data'] ) ) {
				continue;
			}
			$payload = (array) $sub['data'];
			if ( 'inspections' === $section ) {
				$html .= self::inspections_section( $label, $payload );
			} elseif ( 'odometer' === $section ) {
				$html .= self::odometer_section( $label, $payload );
			} elseif ( 'recalls' === $section ) {
				$html .= self::recalls_section( $payload );
			} elseif ( 'liens' === $section ) {
				$html .= self::liens_section( $label, $payload );
			} else {
				$html .= self::generic_section( $label, $payload );
			}
		}
		return $html;
	}

	/**
	 * Every live section we can render, in display order.
	 *
	 * @return array<string,string> section => label.
	 */
	public static function live_section_labels(): array {
		return array(
			'inspections'   => __( 'Inspection history (syn)', 'lynbro-soge-lookup' ),
			'odometer'      => __( 'Mileage history', 'lynbro-soge-lookup' ),
			'insurance'     => __( 'Insurance', 'lynbro-soge-lookup' ),
			'liens'         => __( 'Debt registered on the car', 'lynbro-soge-lookup' ),
			'valuations'    => __( 'Official valuations', 'lynbro-soge-lookup' ),
			'recalls'       => __( 'Safety recalls', 'lynbro-soge-lookup' ),
			'ev-specs'      => __( 'Battery & range', 'lynbro-soge-lookup' ),
			'safety-alerts' => __( 'EU safety alerts', 'lynbro-soge-lookup' ),
		);
	}

	/**
	 * Which live sections the site wants. Each one is a separate live call to
	 * an external registry, so the default set is the useful minimum.
	 *
	 * @return array<int,string>
	 */
	public static function enabled_live_sections(): array {
		$saved = soge_lookup_settings()['live_sections'];
		$valid = array_keys( self::live_section_labels() );
		$list  = array_values( array_intersect( $valid, (array) $saved ) );
		return $list ? $list : array( 'inspections', 'odometer', 'insurance' );
	}

	/**
	 * Debt registered against the car (Bilbogen / Tinglysning).
	 *
	 * The verdict matters more than the rows: a buyer wants to know whether the
	 * car carries debt at all, so say that plainly before listing anything.
	 *
	 * @param string $label Section heading.
	 * @param array  $d     Payload from /liens.
	 * @return string HTML.
	 */
	private static function liens_section( string $label, array $d ): string {
		$items = array();
		foreach ( array( 'liens', 'items', 'results', 'rows' ) as $key ) {
			if ( isset( $d[ $key ] ) && is_array( $d[ $key ] ) ) {
				$items = $d[ $key ];
				break;
			}
		}
		if ( ! $items && isset( $d[0] ) && is_array( $d[0] ) ) {
			$items = $d;
		}

		$html = '<div class="soge-lookup-section"><h4>' . esc_html( $label ) . '</h4>';

		if ( ! $items ) {
			// A clean car is the common case and is itself the answer.
			$html .= '<p><span class="soge-verdict soge-verdict--ok">'
				. esc_html__( 'None registered', 'lynbro-soge-lookup' ) . '</span></p>';
			return $html . '</div>';
		}

		$rows = '';
		foreach ( array_slice( $items, 0, 5 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$bits = array();
			foreach ( $item as $k => $v ) {
				$text = self::scalar_text( $v );
				if ( '' !== $text && count( $bits ) < 4 ) {
					$bits[] = self::pretty_key( (string) $k ) . ': ' . $text;
				}
			}
			if ( $bits ) {
				$rows .= '<li>' . esc_html( implode( ' · ', $bits ) ) . '</li>';
			}
		}
		$html .= '<p><span class="soge-verdict soge-verdict--bad">'
			. esc_html__( 'Debt registered', 'lynbro-soge-lookup' ) . '</span></p>';
		if ( '' !== $rows ) {
			$html .= '<ul class="soge-lookup-list">' . $rows . '</ul>';
		}
		return $html . '</div>';
	}

	/**
	 * Official inspection (syn) history — the exact odometer reading recorded at
	 * each inspection is what makes rollback visible, so it leads each row.
	 *
	 * @param string $label Section heading.
	 * @param array  $data  Payload from /inspections.
	 * @return string HTML.
	 */
	private static function inspections_section( string $label, array $data ): string {
		$items = isset( $data['inspections'] ) && is_array( $data['inspections'] ) ? $data['inspections'] : array();
		if ( ! $items ) {
			return '';
		}
		$rows = '';
		foreach ( array_slice( $items, 0, 8 ) as $i ) {
			if ( ! is_array( $i ) ) {
				continue;
			}
			$date = substr( (string) ( $i['date'] ?? '' ), 0, 10 );
			$km   = ! empty( $i['exact_km'] ) ? number_format_i18n( (int) $i['exact_km'] ) . ' km' : '';
			// conclusion_text spells the verdict out ("Godkendt"); unrecognised
			// codes come through as-is, so it is never empty. Fall back to the
			// raw code for older API builds.
			$verdict = (string) ( $i['conclusion_text'] ?? $i['conclusion'] ?? '' );
			$class   = (string) ( $i['conclusion_class'] ?? '' );
			$badge   = '';
			if ( '' !== $verdict ) {
				$badge = '<span class="soge-verdict soge-verdict--' . esc_attr( sanitize_html_class( $class ) ) . '">' . esc_html( $verdict ) . '</span>';
			}
			$pdf = '';
			if ( ! empty( $i['pdf_url'] ) ) {
				$pdf = ' · <a href="' . esc_url( (string) $i['pdf_url'] ) . '" target="_blank" rel="noopener noreferrer">'
					. esc_html__( 'Report', 'lynbro-soge-lookup' ) . '</a>';
			}
			$rows .= '<li><strong>' . esc_html( $date ) . '</strong> ' . $badge
				. ( '' !== $km ? ' · ' . esc_html( $km ) : '' ) . $pdf . '</li>';
		}
		if ( '' === $rows ) {
			return '';
		}
		return '<div class="soge-lookup-section"><h4>' . esc_html( $label ) . '</h4>'
			. '<ul class="soge-lookup-list">' . $rows . '</ul></div>';
	}

	/**
	 * Manufacturer recalls.
	 *
	 * The registry publishes recalls per MAKE, so the list can include models
	 * other than the looked-up car. We say so plainly instead of implying the
	 * vehicle itself is recalled.
	 *
	 * @param array $payload Payload from /recalls.
	 * @return string HTML ('' when there is nothing to show).
	 */
	private static function recalls_section( array $payload ): string {
		$items = isset( $payload['recalls'] ) && is_array( $payload['recalls'] ) ? $payload['recalls'] : array();
		if ( ! $items ) {
			return '';
		}
		$make = self::pick( $payload, array( 'make', 'maerke_navn' ) );

		$rows = '';
		foreach ( array_slice( $items, 0, 6 ) as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$model = self::pick( $r, array( 'model' ) );
			$code  = self::pick( $r, array( 'recall_code', 'code' ) );
			$case  = self::pick( $r, array( 'case_number', 'case' ) );
			$bits  = array_filter(
				array(
					$model,
					'' !== $code ? __( 'Code', 'lynbro-soge-lookup' ) . ': ' . $code : '',
					'' !== $case ? __( 'Case', 'lynbro-soge-lookup' ) . ': ' . $case : '',
				)
			);
			if ( $bits ) {
				$rows .= '<li>' . esc_html( implode( ' · ', $bits ) ) . '</li>';
			}
		}
		if ( '' === $rows ) {
			return '';
		}

		// The service reports how precisely the recalls were matched, so the
		// heading can be exact instead of always hedging.
		$level = self::pick( $payload, array( 'match_level' ) );
		if ( 'model' === $level ) {
			$heading = __( 'Safety recalls for this model', 'lynbro-soge-lookup' );
			$note    = __( 'Matched to this model — check the production period on the official notice.', 'lynbro-soge-lookup' );
		} else {
			$heading = '' !== $make
				/* translators: %s: vehicle make, e.g. BMW. */
				? sprintf( __( 'Manufacturer recalls for %s', 'lynbro-soge-lookup' ), $make )
				: __( 'Manufacturer recalls', 'lynbro-soge-lookup' );
			$note = __( 'Published for this make — check whether your exact model and production period are affected.', 'lynbro-soge-lookup' );
		}

		return '<div class="soge-lookup-section"><h4>' . esc_html( $heading ) . '</h4>'
			. '<ul class="soge-lookup-list">' . $rows . '</ul>'
			. '<p class="soge-lookup-footer">' . esc_html( $note ) . '</p></div>';
	}

	/**
	 * Mileage history with rollback detection.
	 *
	 * @param string $label Section heading.
	 * @param array  $d     Payload from /odometer.
	 * @return string HTML.
	 */
	private static function odometer_section( string $label, array $d ): string {
		$rows = array();
		if ( ! empty( $d['latest_km'] ) ) {
			$rows[ __( 'Latest reading', 'lynbro-soge-lookup' ) ] = number_format_i18n( (int) $d['latest_km'] ) . ' km';
		}
		if ( ! empty( $d['estimated_current_km'] ) ) {
			$rows[ __( 'Estimated today', 'lynbro-soge-lookup' ) ] = number_format_i18n( (int) $d['estimated_current_km'] ) . ' km';
		}
		if ( ! empty( $d['avg_per_year'] ) ) {
			$rows[ __( 'Average per year', 'lynbro-soge-lookup' ) ] = number_format_i18n( (int) $d['avg_per_year'] ) . ' km';
		}
		if ( array_key_exists( 'rollback', $d ) ) {
			$rows[ __( 'Odometer rollback', 'lynbro-soge-lookup' ) ] = ! empty( $d['rollback'] )
				? __( 'Warning — a lower reading was recorded later', 'lynbro-soge-lookup' )
				: __( 'No sign of rollback', 'lynbro-soge-lookup' );
		}
		if ( ! $rows ) {
			return '';
		}
		$html = '<div class="soge-lookup-section"><h4>' . esc_html( $label ) . '</h4><dl class="soge-lookup-rows">';
		foreach ( $rows as $k => $v ) {
			$html .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd>';
		}
		return $html . '</dl></div>';
	}

	/**
	 * Convenience wrapper: HTML only.
	 *
	 * @param string $identifier Plate or VIN.
	 * @return string HTML (card or error notice).
	 */
	public static function vehicle_result_html( string $identifier ): string {
		return self::vehicle_result( $identifier )['html'];
	}

	/**
	 * Defensive renderer for a payload of unknown shape: a list of records
	 * becomes a small table, a single record becomes label/value rows.
	 *
	 * @param string $label Section heading.
	 * @param mixed  $data  Section payload.
	 * @return string HTML ('' when nothing displayable).
	 */
	private static function generic_section( string $label, $data ): string {
		if ( ! is_array( $data ) ) {
			return '';
		}
		// Unwrap single-key envelopes like {inspections: [...]}.
		if ( 1 === count( $data ) && is_array( reset( $data ) ) ) {
			$data = reset( $data );
		}

		$html = '';
		if ( isset( $data[0] ) && is_array( $data[0] ) ) {
			// List of records → one compact row set per record (max 5).
			foreach ( array_slice( $data, 0, 5 ) as $record ) {
				$row = array();
				foreach ( $record as $key => $value ) {
					$text = self::scalar_text( $value );
					if ( '' !== $text && count( $row ) < 4 ) {
						$row[] = self::pretty_key( (string) $key ) . ': ' . $text;
					}
				}
				if ( $row ) {
					$html .= '<li>' . esc_html( implode( ' · ', $row ) ) . '</li>';
				}
			}
			$html = '' !== $html ? '<ul class="soge-lookup-list">' . $html . '</ul>' : '';
		} else {
			$rows = '';
			foreach ( $data as $key => $value ) {
				$text = self::scalar_text( $value );
				if ( '' !== $text ) {
					$rows .= '<dt>' . esc_html( self::pretty_key( (string) $key ) ) . '</dt><dd>' . esc_html( $text ) . '</dd>';
				}
			}
			$html = '' !== $rows ? '<dl class="soge-lookup-rows">' . $rows . '</dl>' : '';
		}
		if ( '' === $html ) {
			return '';
		}
		return '<div class="soge-lookup-section"><h4>' . esc_html( $label ) . '</h4>' . $html . '</div>';
	}

	/**
	 * Render a scalar payload value as display text.
	 *
	 * Booleans need explicit handling: PHP casts true to "1", which is how an
	 * honest `"active": true` ends up on screen as "Active: 1".
	 *
	 * @param mixed $value Raw value.
	 * @return string '' when there is nothing to show.
	 */
	private static function scalar_text( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? __( 'Yes', 'lynbro-soge-lookup' ) : __( 'No', 'lynbro-soge-lookup' );
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return trim( (string) $value );
	}

	/**
	 * Humanize a payload key: snake/camelCase → spaced words.
	 *
	 * @param string $key Raw key.
	 * @return string
	 */
	private static function pretty_key( string $key ): string {
		$key = preg_replace( '/([a-z])([A-Z])/', '$1 $2', $key );
		$key = str_replace( array( '_', '-' ), ' ', (string) $key );
		return ucfirst( strtolower( trim( $key ) ) );
	}

	/**
	 * Render a full vehicle card.
	 *
	 * @param array  $data          Vehicle payload.
	 * @param string $extended_html Pre-rendered extra sections (already escaped).
	 * @return string HTML.
	 */
	public static function vehicle_card( array $data, string $extended_html = '' ): string {
		// Some payloads nest the record one level down. The richer /full
		// envelope also carries computed blocks we surface in the card.
		$powertrain = isset( $data['powertrain'] ) && is_array( $data['powertrain'] ) ? $data['powertrain'] : array();
		$derived    = isset( $data['derived'] ) && is_array( $data['derived'] ) ? $data['derived'] : array();
		if ( isset( $data['vehicle'] ) && is_array( $data['vehicle'] ) ) {
			$data = $data['vehicle'];
		}
		$rows = self::vehicle_rows( $data );

		// DMR only stores kW; Danes talk in hestekræfter, so show both.
		if ( ! empty( $powertrain['hk'] ) ) {
			$rows[ __( 'Power (hp)', 'lynbro-soge-lookup' ) ] = (string) (int) $powertrain['hk'];
		}
		$zone = $derived['miljozone'] ?? null;
		$zone_status = is_array( $zone ) ? (string) ( $zone['status'] ?? '' ) : (string) $zone;
		if ( '' !== $zone_status ) {
			$rows[ __( 'Environmental zone', 'lynbro-soge-lookup' ) ] = 'allowed' === $zone_status
				? __( 'Allowed', 'lynbro-soge-lookup' )
				: ucfirst( str_replace( '_', ' ', $zone_status ) );
		}
		if ( ! empty( $derived['imported'] ) ) {
			$rows[ __( 'Imported', 'lynbro-soge-lookup' ) ] = __( 'Yes', 'lynbro-soge-lookup' );
		}
		$title = trim(
			self::pick( $data, array( 'maerke_navn', 'maerke', 'make' ) )
			. ' ' . self::pick( $data, array( 'model_navn', 'model' ) )
			. ' ' . self::pick( $data, array( 'variant_navn' ) )
		);
		if ( '' === $title ) {
			$title = __( 'Vehicle', 'lynbro-soge-lookup' );
		}

		$html = '<div class="soge-lookup-card soge-lookup-vehicle">';
		$html .= '<h3 class="soge-lookup-title">' . esc_html( $title ) . '</h3>';
		if ( $rows ) {
			$html .= '<dl class="soge-lookup-rows">';
			foreach ( $rows as $label => $value ) {
				$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
			}
			$html .= '</dl>';
		} else {
			$html .= self::notice( __( 'The record was found but contains no displayable fields.', 'lynbro-soge-lookup' ) );
		}
		$html .= $extended_html;
		$plate = self::pick( $data, array( 'registrering_nummer', 'registreringsnummer', 'plate' ) );
		$html .= self::footer( '' !== $plate ? self::soge_url( '/?q=' . rawurlencode( $plate ) . '&scope=vehicles' ) : '' );
		$html .= '</div>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Company
	 * ------------------------------------------------------------------ */

	/**
	 * Normalize a company record to a flat shape. Accepts either the raw
	 * CVR/Virk Elasticsearch record (Vrvirksomhed with virksomhedMetadata)
	 * or an already-flat record (e.g. from /companies-at-address).
	 *
	 * @param array $c Raw record.
	 * @return array{name:string,cvr:string,status:string,form:string,branch:string,address:string,protected:bool}
	 */
	private static function normalize_company( array $c ): array {
		// Unwrap ES hit → _source → Vrvirksomhed.
		if ( isset( $c['_source'] ) && is_array( $c['_source'] ) ) {
			$c = $c['_source'];
		}
		if ( isset( $c['Vrvirksomhed'] ) && is_array( $c['Vrvirksomhed'] ) ) {
			$c = $c['Vrvirksomhed'];
		}

		$meta = isset( $c['virksomhedMetadata'] ) && is_array( $c['virksomhedMetadata'] ) ? $c['virksomhedMetadata'] : array();

		$name = '';
		if ( isset( $meta['nyesteNavn']['navn'] ) ) {
			$name = (string) $meta['nyesteNavn']['navn'];
		}
		if ( '' === $name ) {
			$name = self::pick( $c, array( 'navn', 'name', 'virksomhedsnavn' ) );
		}

		$form = '';
		if ( isset( $meta['nyesteVirksomhedsform']['langBeskrivelse'] ) ) {
			$form = (string) $meta['nyesteVirksomhedsform']['langBeskrivelse'];
		}
		if ( '' === $form ) {
			$form = self::pick( $c, array( 'virksomhedsform', 'legal_form', 'form' ) );
		}

		$branch = '';
		if ( isset( $meta['nyesteHovedbranche']['branchetekst'] ) ) {
			$branch = (string) $meta['nyesteHovedbranche']['branchetekst'];
		}
		if ( '' === $branch ) {
			$branch = self::pick( $c, array( 'branche', 'branchetekst', 'industry', 'hovedbranche' ) );
		}

		$address = '';
		$a       = isset( $meta['nyesteBeliggenhedsadresse'] ) && is_array( $meta['nyesteBeliggenhedsadresse'] ) ? $meta['nyesteBeliggenhedsadresse'] : null;
		if ( $a ) {
			$street = trim(
				(string) ( $a['vejnavn'] ?? '' ) . ' '
				. (string) ( $a['husnummerFra'] ?? '' ) . (string) ( $a['bogstavFra'] ?? '' )
			);
			$town   = trim( (string) ( $a['postnummer'] ?? '' ) . ' ' . (string) ( $a['postdistrikt'] ?? '' ) );
			$address = trim( $street . ( '' !== $street && '' !== $town ? ', ' : '' ) . $town );
		}
		if ( '' === $address ) {
			$address = self::pick( $c, array( 'adresse', 'address', 'fuldAdresse' ) );
		}

		$status = self::pick( $meta, array( 'sammensatStatus' ) );
		if ( '' === $status ) {
			$status = self::pick( $c, array( 'virksomhedsstatus', 'status' ) );
		}
		$status = self::company_status_label( $status );

		return array(
			'name'      => $name,
			'cvr'       => self::pick( $c, array( 'cvrNummer', 'cvr', 'cvrnummer', 'cvr_number' ) ),
			'status'    => $status,
			'form'      => $form,
			'branch'    => $branch,
			'address'   => $address,
			'protected' => ! empty( $c['reklamebeskyttet'] ),
		);
	}

	/**
	 * Translate CVR composite status tokens (sammensatStatus) into readable,
	 * localizable labels. Unknown tokens fall back to a tidied version.
	 *
	 * @param string $status Raw status token.
	 * @return string
	 */
	private static function company_status_label( string $status ): string {
		if ( '' === $status ) {
			return '';
		}
		$map = array(
			'NORMAL'                          => __( 'Active', 'lynbro-soge-lookup' ),
			'AKTIV'                           => __( 'Active', 'lynbro-soge-lookup' ),
			'OPHØRT'                          => __( 'Ceased', 'lynbro-soge-lookup' ),
			'UNDERKONKURS'                    => __( 'In bankruptcy', 'lynbro-soge-lookup' ),
			'OPLØSTEFTERKONKURS'              => __( 'Dissolved after bankruptcy', 'lynbro-soge-lookup' ),
			'TVANGSOPLØST'                    => __( 'Compulsorily dissolved', 'lynbro-soge-lookup' ),
			'UNDERTVANGSOPLØSNING'            => __( 'Under compulsory dissolution', 'lynbro-soge-lookup' ),
			'OPLØSTEFTERERKLÆRING'            => __( 'Dissolved (by declaration)', 'lynbro-soge-lookup' ),
			'UNDERFRIVILLIGLIKVIDATION'       => __( 'In voluntary liquidation', 'lynbro-soge-lookup' ),
			'OPLØSTEFTERFRIVILLIGLIKVIDATION' => __( 'Dissolved after voluntary liquidation', 'lynbro-soge-lookup' ),
			'OPLØSTEFTERFUSION'               => __( 'Dissolved after merger', 'lynbro-soge-lookup' ),
			'OPLØSTEFTERSPALTNING'            => __( 'Dissolved after demerger', 'lynbro-soge-lookup' ),
			'SLETTET'                         => __( 'Deleted', 'lynbro-soge-lookup' ),
		);
		$token = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $status, 'UTF-8' ) : strtoupper( $status );
		if ( isset( $map[ $token ] ) ) {
			return $map[ $token ];
		}
		if ( $token === $status && function_exists( 'mb_strtolower' ) ) {
			// Unknown all-caps token — tidy the casing at least.
			$lower = mb_strtolower( $status, 'UTF-8' );
			return mb_strtoupper( mb_substr( $lower, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $lower, 1, null, 'UTF-8' );
		}
		return $status;
	}

	/**
	 * Render one company row/card.
	 *
	 * @param array $c        Company payload (raw or flat).
	 * @param bool  $headline Render name as a heading (single-card mode).
	 * @return string HTML.
	 */
	public static function company_card( array $c, bool $headline = false ): string {
		$n      = self::normalize_company( $c );
		$name   = $n['name'];
		$cvr    = $n['cvr'];
		$status = $n['status'];
		$branch = $n['branch'];
		$form   = $n['form'];
		$addr   = $n['address'];

		$lang     = soge_lookup_settings()['link_lang'];
		$seg      = 'da' === $lang ? 'virksomhed' : 'company';
		$link_url = '' !== $cvr ? 'https://soge.dk/' . $lang . '/' . $seg . '/' . rawurlencode( $cvr ) : '';

		$tag  = $headline ? 'h3' : 'h4';
		$html = '<div class="soge-lookup-card soge-lookup-company">';
		$html .= '<' . $tag . ' class="soge-lookup-title">' . esc_html( '' !== $name ? $name : __( 'Company', 'lynbro-soge-lookup' ) ) . '</' . $tag . '>';

		$rows = array();
		if ( '' !== $cvr ) {
			$rows[ __( 'CVR', 'lynbro-soge-lookup' ) ] = $cvr;
		}
		if ( '' !== $status ) {
			$rows[ __( 'Status', 'lynbro-soge-lookup' ) ] = $status;
		}
		if ( '' !== $form ) {
			$rows[ __( 'Legal form', 'lynbro-soge-lookup' ) ] = $form;
		}
		if ( '' !== $branch ) {
			$rows[ __( 'Industry', 'lynbro-soge-lookup' ) ] = $branch;
		}
		if ( '' !== $addr ) {
			$rows[ __( 'Address', 'lynbro-soge-lookup' ) ] = $addr;
		}
		if ( $n['protected'] ) {
			// CVR "reklamebeskyttelse" must be passed through to viewers.
			$rows[ __( 'Advertising protection', 'lynbro-soge-lookup' ) ] = __( 'Yes — this company has opted out of marketing contact', 'lynbro-soge-lookup' );
		}

		/** Filter the label => value rows shown in the company card. */
		$rows = (array) apply_filters( 'soge_lookup_company_sections', $rows, $c );

		if ( $rows ) {
			$html .= '<dl class="soge-lookup-rows">';
			foreach ( $rows as $label => $value ) {
				$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
			}
			$html .= '</dl>';
		}
		if ( $headline ) {
			$html .= self::footer( $link_url );
		} elseif ( '' !== $link_url && soge_lookup_settings()['show_link'] ) {
			$html .= '<a class="soge-lookup-more" href="' . esc_url( $link_url ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'Details on Soge.dk', 'lynbro-soge-lookup' ) . '</a>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Render a company search result set.
	 *
	 * @param mixed  $data  Payload from /companies/{q}.
	 * @param string $query What the visitor asked for (a CVR number narrows to an exact match).
	 * @return string HTML.
	 */
	public static function company_results( $data, string $query = '' ): string {
		// A CVR query shows that company or "not found" — never the service's
		// nearest hits for a number that does not exist.
		$cvr = Soge_Lookup_Data::cvr_from_query( $query );
		if ( '' !== $cvr ) {
			$match = is_array( $data ) ? Soge_Lookup_Data::match_cvr_record( $data, $cvr ) : null;
			return null === $match
				? self::notice( self::error_message( 'not_found' ) )
				: self::company_card( $match, true );
		}
		$items = array();
		if ( is_array( $data ) ) {
			// CVR/Virk Elasticsearch envelope: data.hits.hits[].
			if ( isset( $data['hits']['hits'] ) && is_array( $data['hits']['hits'] ) ) {
				$items = $data['hits']['hits'];
			}
			if ( ! $items ) {
				foreach ( array( 'companies', 'items', 'results' ) as $key ) {
					if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
						$items = $data[ $key ];
						break;
					}
				}
			}
			if ( ! $items && isset( $data[0] ) && is_array( $data[0] ) ) {
				$items = $data; // Plain list payload.
			}
			if ( ! $items && self::pick( $data, array( 'cvrNummer', 'cvr', 'cvrnummer', 'navn', 'name' ) ) ) {
				return self::company_card( $data, true ); // Single-record payload.
			}
		}
		if ( ! $items ) {
			return self::notice( self::error_message( 'not_found' ) );
		}
		if ( 1 === count( $items ) && is_array( $items[0] ) ) {
			return self::company_card( $items[0], true );
		}
		$html = '<div class="soge-lookup-results">';
		foreach ( array_slice( $items, 0, 10 ) as $c ) {
			if ( is_array( $c ) ) {
				$html .= self::company_card( $c );
			}
		}
		$html .= self::footer( '' );
		$html .= '</div>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Lookup forms (progressively enhanced by public/soge-lookup.js)
	 * ------------------------------------------------------------------ */

	/**
	 * Render a visitor-facing lookup form.
	 *
	 * @param string $type vehicle | company.
	 * @return string HTML.
	 */
	public static function form( string $type ): string {
		$type        = 'company' === $type ? 'company' : 'vehicle';
		$placeholder = 'vehicle' === $type
			? __( 'Registration number or VIN', 'lynbro-soge-lookup' )
			: __( 'CVR number or company name', 'lynbro-soge-lookup' );
		$button      = 'vehicle' === $type
			? __( 'Look up vehicle', 'lynbro-soge-lookup' )
			: __( 'Search companies', 'lynbro-soge-lookup' );

		static $instance = 0;
		++$instance;
		$field_id = 'soge-q-' . $type . '-' . $instance;

		$html  = '<div class="soge-lookup-widget" data-soge-type="' . esc_attr( $type ) . '">';
		$html .= '<form class="soge-lookup-form" action="" method="get">';
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $field_id ) . '">' . esc_html( $placeholder ) . '</label>';
		$html .= '<input type="text" id="' . esc_attr( $field_id ) . '" name="soge_q" maxlength="60" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" required>';
		$html .= '<button type="submit" class="soge-lookup-button">' . esc_html( $button ) . '</button>';
		$html .= '</form>';
		$html .= '<div class="soge-lookup-result" aria-live="polite"></div>';
		$html .= '</div>';
		return $html;
	}
}
