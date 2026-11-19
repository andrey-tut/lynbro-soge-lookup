<?php
/**
 * Post meta + Block Bindings — the data layer.
 *
 * A dealer types a plate (or CVR) once in the editor; the looked-up fields are
 * stored as ordinary post meta on that entry. From there the site can output
 * any field with core blocks through the Block Bindings API, in its own design,
 * with no shortcode and no markup from us.
 *
 * Meta keys deliberately have no leading underscore: protected meta cannot be
 * used by Block Bindings, and these values are public registry data anyway.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Meta {

	const PREFIX  = 'lynbro_';
	const SOURCE  = 'lynbro/soge';

	/**
	 * Hook registration.
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'init', array( __CLASS__, 'register_binding_source' ) );
	}

	/**
	 * Meta keys we manage, grouped by record type.
	 *
	 * Mirrors the machine keys of Soge_Lookup_Data so the editor panel, REST
	 * and the bindings all speak the same names.
	 *
	 * @return array<string,array<string,string>> type => [ field => label ].
	 */
	public static function fields(): array {
		$roles = Soge_Lookup_Integrations::roles();

		// The card shows a few more fields than the prefill roles do.
		$roles['vehicle'] += array(
			'status'       => __( 'Status', 'lynbro-soge-lookup' ),
			'kind'         => __( 'Kind', 'lynbro-soge-lookup' ),
			'body'         => __( 'Body', 'lynbro-soge-lookup' ),
			'colour'       => __( 'Colour', 'lynbro-soge-lookup' ),
			'engine_ccm'   => __( 'Engine size (ccm)', 'lynbro-soge-lookup' ),
			'power_kw'     => __( 'Power (kW)', 'lynbro-soge-lookup' ),
			'odometer'     => __( 'Odometer (km)', 'lynbro-soge-lookup' ),
			'co2'          => __( 'CO₂ (g/km)', 'lynbro-soge-lookup' ),
			'km_per_liter' => __( 'Fuel economy (km/l)', 'lynbro-soge-lookup' ),
			'total_weight' => __( 'Total weight (kg)', 'lynbro-soge-lookup' ),
		);

		/**
		 * Filter the meta fields the plugin registers and fills.
		 *
		 * @param array $fields type => [ field => label ].
		 */
		return (array) apply_filters( 'soge_lookup_meta_fields', $roles );
	}

	/**
	 * Full meta key for a field, e.g. lynbro_vehicle_make.
	 *
	 * @param string $type  vehicle | company.
	 * @param string $field Field name.
	 * @return string
	 */
	public static function key( string $type, string $field ): string {
		return self::PREFIX . $type . '_' . $field;
	}

	/**
	 * Post types that get the meta. Any public type that supports custom
	 * fields, so posts, pages and most listing/product types qualify.
	 *
	 * @return array<int,string>
	 */
	public static function post_types(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( post_type_supports( $type, 'custom-fields' ) ) {
				$types[] = $type;
			}
		}
		if ( ! $types ) {
			$types = array( 'post', 'page' );
		}

		/**
		 * Filter the post types that receive Soge.dk meta.
		 *
		 * @param array<int,string> $types Post type names.
		 */
		return (array) apply_filters( 'soge_lookup_meta_post_types', $types );
	}

	/**
	 * Register every field as REST-exposed post meta.
	 */
	public static function register_meta() {
		$types = self::post_types();
		foreach ( self::fields() as $type => $fields ) {
			foreach ( $fields as $field => $label ) {
				$key = self::key( $type, $field );
				foreach ( $types as $post_type ) {
					register_post_meta(
						$post_type,
						$key,
						array(
							'type'              => 'string',
							'single'            => true,
							'default'           => '',
							'description'       => $label,
							// Required for the editor and Block Bindings.
							'show_in_rest'      => true,
							'sanitize_callback' => 'sanitize_text_field',
							'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
								return current_user_can( 'edit_post', $post_id );
							},
						)
					);
				}
			}
		}
	}

	/**
	 * Register our Block Bindings source.
	 *
	 * Core's own `core/post-meta` source already works with these keys; ours
	 * adds friendly short names ("vehicle_make" instead of the full key) and
	 * formats numbers the way the cards do.
	 */
	public static function register_binding_source() {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return; // WordPress < 6.5.
		}
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'Soge.dk vehicle & company', 'lynbro-soge-lookup' ),
				'get_value_callback' => array( __CLASS__, 'binding_value' ),
				'uses_context'       => array( 'postId' ),
			)
		);
	}

	/**
	 * Resolve a bound value.
	 *
	 * @param array     $source_args Block attribute args, expects 'key'.
	 * @param WP_Block  $block       Block instance.
	 * @return string|null
	 */
	public static function binding_value( array $source_args, $block ) {
		$field = isset( $source_args['key'] ) ? (string) $source_args['key'] : '';
		if ( '' === $field ) {
			return null;
		}
		$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : get_the_ID();
		if ( ! $post_id ) {
			return null;
		}

		// Accept both "vehicle_make" and the full "lynbro_vehicle_make".
		$key   = 0 === strpos( $field, self::PREFIX ) ? $field : self::PREFIX . $field;
		$value = get_post_meta( $post_id, $key, true );
		if ( '' === $value || null === $value ) {
			return null;
		}

		// Match the card's formatting for the numeric fields.
		if ( self::key( 'vehicle', 'odometer' ) === $key ) {
			$km = (int) $value;
			if ( $km > 0 ) {
				return ( 0 === $km % 1000 ? '≈ ' : '' ) . number_format_i18n( $km );
			}
		}

		return (string) $value;
	}

	/**
	 * Store a normalized record on a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    vehicle | company.
	 * @param array  $data    Normalized record from Soge_Lookup_Data.
	 * @return int Number of fields written.
	 */
	public static function save_record( int $post_id, string $type, array $data ): int {
		$fields = self::fields();
		if ( ! isset( $fields[ $type ] ) ) {
			return 0;
		}
		$written = 0;
		foreach ( array_keys( $fields[ $type ] ) as $field ) {
			if ( ! isset( $data[ $field ] ) || is_array( $data[ $field ] ) ) {
				continue;
			}
			$value = is_bool( $data[ $field ] ) ? ( $data[ $field ] ? '1' : '' ) : (string) $data[ $field ];
			if ( '' === $value ) {
				continue;
			}
			update_post_meta( $post_id, self::key( $type, $field ), sanitize_text_field( $value ) );
			++$written;
		}

		/**
		 * A Soge.dk record was stored on a post.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $type    vehicle | company.
		 * @param array  $data    Normalized record.
		 */
		do_action( 'soge_lookup_record_saved', $post_id, $type, $data );

		return $written;
	}
}
