<?php
/**
 * Classic widget wrapper (legacy/non-block themes): a lookup form.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Widget extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'soge_lookup_widget',
			__( 'Lynbro Soge Lookup', 'lynbro-soge-lookup' ),
			array( 'description' => __( 'Danish vehicle or company lookup form (Soge.dk).', 'lynbro-soge-lookup' ) )
		);
	}

	/**
	 * Frontend output.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Saved instance.
	 */
	public function widget( $args, $instance ) {
		$title = apply_filters( 'widget_title', $instance['title'] ?? '', $instance, $this->id_base );
		$type  = ( $instance['type'] ?? 'vehicle' ) === 'company' ? 'company' : 'vehicle';

		echo wp_kses_post( $args['before_widget'] ?? '' );
		if ( '' !== $title ) {
			echo wp_kses_post( ( $args['before_title'] ?? '' ) . esc_html( $title ) . ( $args['after_title'] ?? '' ) );
		}
		wp_enqueue_style( 'soge-lookup' );
		wp_enqueue_script( 'soge-lookup' );
		// Render::form output is built from static, escaped markup.
		echo Soge_Lookup_Render::form( $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo wp_kses_post( $args['after_widget'] ?? '' );
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Saved instance.
	 * @return void
	 */
	public function form( $instance ) {
		$title = (string) ( $instance['title'] ?? '' );
		$type  = ( $instance['type'] ?? 'vehicle' ) === 'company' ? 'company' : 'vehicle';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'lynbro-soge-lookup' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>"><?php esc_html_e( 'Lookup type:', 'lynbro-soge-lookup' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'type' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'type' ) ); ?>">
				<option value="vehicle" <?php selected( $type, 'vehicle' ); ?>><?php esc_html_e( 'Vehicle (plate / VIN)', 'lynbro-soge-lookup' ); ?></option>
				<option value="company" <?php selected( $type, 'company' ); ?>><?php esc_html_e( 'Company (CVR / name)', 'lynbro-soge-lookup' ); ?></option>
			</select>
		</p>
		<?php
	}

	/**
	 * Sanitize saved instance.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title' => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
			'type'  => ( $new_instance['type'] ?? 'vehicle' ) === 'company' ? 'company' : 'vehicle',
		);
	}
}
