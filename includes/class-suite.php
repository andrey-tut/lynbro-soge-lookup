<?php
/**
 * Suite bridges — opt-in interoperability with our own dk-accounting plugin and
 * with WooCommerce B2B/wholesale plugins, via neutral hooks. No checkout field
 * is registered here (that stays in dk-accounting's lane).
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Suite {

	/**
	 * Wire the bridges.
	 */
	public static function register() {
		// Power dk-accounting's CVR field from soge.dk when both are installed
		// and the shop opts in with the filter below (default: off).
		add_filter( 'dk_accounting_pre_cvr_lookup', array( __CLASS__, 'dk_accounting_cvr' ), 10, 2 );
	}

	/**
	 * Whether the dk-accounting bridge is enabled.
	 *
	 * @return bool
	 */
	private static function bridge_enabled(): bool {
		/**
		 * Enable the dk-accounting → soge.dk CVR bridge.
		 *
		 * Off by default so dk-accounting keeps its own data source unless the
		 * shop explicitly routes CVR lookups through soge.dk.
		 *
		 * @param bool $enabled Default false.
		 */
		return (bool) apply_filters( 'soge_lookup_enable_dk_accounting_bridge', false );
	}

	/**
	 * dk-accounting CVR pre-lookup filter: return a normalized company record
	 * from soge.dk so dk-accounting can fill its checkout CVR field.
	 *
	 * @param mixed  $result Existing result (null when unresolved).
	 * @param string $cvr    8-digit CVR number.
	 * @return mixed Normalized company array, or the original $result.
	 */
	public static function dk_accounting_cvr( $result, $cvr ) {
		if ( null !== $result || ! self::bridge_enabled() ) {
			return $result;
		}
		$cvr = preg_replace( '/\D+/', '', (string) $cvr );
		if ( 8 !== strlen( (string) $cvr ) ) {
			return $result;
		}
		$res = Soge_Lookup_API_Client::companies( $cvr );
		if ( empty( $res['ok'] ) || ! is_array( $res['data'] ) ) {
			return $result;
		}
		$match = Soge_Lookup_Data::match_cvr_record( $res['data'], $cvr );
		if ( null === $match ) {
			return $result; // Unknown CVR: no company, not the nearest search hit.
		}
		$record = Soge_Lookup_Data::company_fields( $match );

		// Fire the neutral B2B action so wholesale plugins/stores can react.
		self::maybe_b2b( $record );

		return $record;
	}


	/**
	 * Broadcast a validated company to B2B/wholesale integrations.
	 *
	 * @param array $company Normalized company record.
	 */
	private static function maybe_b2b( array $company ) {
		$user_id = get_current_user_id();
		/**
		 * A Danish company was validated via CVR (VAT = DK + cvr). B2B/wholesale
		 * plugins can use this to prefill billing_company or tag the account.
		 *
		 * @param array    $company Normalized company (name, cvr, vat, address…).
		 * @param int|null $user_id Current user id, or 0 when logged out.
		 */
		do_action( 'soge_lookup_b2b_company', $company, $user_id ? $user_id : null );
	}
}
