<?php
/**
 * Onboarding, feedback and the one review request.
 *
 * Deliberately quiet: a Settings link on the plugin row, one redirect to the
 * settings screen the first time the plugin is activated on its own, and a
 * single dismissible review notice after two weeks of actual use — shown on our
 * own screen only, never following the site owner around the admin.
 *
 * The feedback form is the only thing here that talks to us, and only when the
 * owner writes a message and clicks Send.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Categories offered in the feedback form.
 *
 * @return array<string,string> key => translatable label.
 */
function soge_lookup_feedback_categories(): array {
	return array(
		'this-plugin'    => __( 'Feedback on this plugin', 'lynbro-soge-lookup' ),
		'missing-data'   => __( 'Missing registry data or field', 'lynbro-soge-lookup' ),
		'integration'    => __( 'Support for another plugin or form', 'lynbro-soge-lookup' ),
		'translation'    => __( 'Translation correction', 'lynbro-soge-lookup' ),
		'bug'            => __( 'Report a bug', 'lynbro-soge-lookup' ),
	);
}

/**
 * Record the first activation time (used to delay the review notice).
 */
function soge_lookup_onboarding_activate() {
	if ( ! get_option( 'lynbro_soge_activated_at' ) ) {
		add_option( 'lynbro_soge_activated_at', time(), '', false );
	}

}

/**
 * The single review request. It is drawn inside our own settings page rather
 * than hooked to admin_notices: the dashboard belongs to the site owner, not to
 * us, and a plugin asking for a rating has no business appearing anywhere else.
 * Shown once after 14 days of use, and never again once declined.
 */
function soge_lookup_review_panel() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'lynbro_soge_review_dismissed', true ) ) {
		return;
	}

	$activated = (int) get_option( 'lynbro_soge_activated_at', 0 );
	if ( ! $activated || ( time() - $activated ) < 14 * DAY_IN_SECONDS ) {
		return;
	}

	$dismiss_url = wp_nonce_url( add_query_arg( 'soge_dismiss_review', '1' ), 'soge_lookup_dismiss_review' );
	?>
	<div class="lynbro-section soge-review-ask">
		<p>
			<?php esc_html_e( 'Has Lynbro Soge Lookup been useful on your site? A short, honest review helps other Danish site owners find it — and tells us what to build next. Only if you have a minute.', 'lynbro-soge-lookup' ); ?>
		</p>
		<p>
			<a class="button button-primary" href="https://wordpress.org/support/plugin/lynbro-soge-lookup/reviews/#new-post" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( '★ Write a review', 'lynbro-soge-lookup' ); ?>
			</a>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'tab', 'feedback', admin_url( 'admin.php?page=soge-lookup' ) ) ); ?>">
				<?php esc_html_e( 'Tell us privately instead', 'lynbro-soge-lookup' ); ?>
			</a>
			<a class="button-link" href="<?php echo esc_url( $dismiss_url ); ?>">
				<?php esc_html_e( 'No thanks, don’t ask again', 'lynbro-soge-lookup' ); ?>
			</a>
		</p>
	</div>
	<?php
}

/**
 * Remember "don't ask again", per user.
 */
function soge_lookup_dismiss_review() {
	if ( empty( $_GET['soge_dismiss_review'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below.
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'soge_lookup_dismiss_review' );

	update_user_meta( get_current_user_id(), 'lynbro_soge_review_dismissed', 1 );

	wp_safe_redirect( remove_query_arg( array( 'soge_dismiss_review', '_wpnonce' ) ) );
	exit;
}
add_action( 'admin_init', 'soge_lookup_dismiss_review' );

/**
 * A quiet rating line in the admin footer — on our screen only.
 *
 * @param string $text Existing footer text.
 * @return string
 */
function soge_lookup_footer_text( $text ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || false === strpos( (string) $screen->id, 'soge-lookup' ) ) {
		return $text;
	}
	return sprintf(
		/* translators: %s: five-star link to the plugin's review form. */
		esc_html__( 'Enjoying Lynbro Soge Lookup? Rate it %s on WordPress.org — it genuinely helps.', 'lynbro-soge-lookup' ),
		'<a href="' . esc_url( 'https://wordpress.org/support/plugin/lynbro-soge-lookup/reviews/#new-post' ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Rate this plugin five stars on WordPress.org', 'lynbro-soge-lookup' ) . '">★★★★★</a>'
	);
}
add_filter( 'admin_footer_text', 'soge_lookup_footer_text' );

/**
 * Handle the feedback submission.
 */
function soge_lookup_feedback_submit() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'lynbro-soge-lookup' ) );
	}
	check_admin_referer( 'soge_lookup_feedback' );

	$redirect = add_query_arg(
		array(
			'page' => 'soge-lookup',
			'tab'  => 'feedback',
		),
		admin_url( 'admin.php' )
	);

	$categories = soge_lookup_feedback_categories();
	$category   = isset( $_POST['soge_feedback_category'] ) ? sanitize_key( wp_unslash( $_POST['soge_feedback_category'] ) ) : '';
	if ( ! isset( $categories[ $category ] ) ) {
		$category = 'this-plugin';
	}

	$message = isset( $_POST['soge_feedback_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['soge_feedback_message'] ) ) : '';
	$message = trim( $message );
	if ( '' === $message ) {
		wp_safe_redirect( add_query_arg( 'soge_feedback', 'empty', $redirect ) );
		exit;
	}

	$email = isset( $_POST['soge_feedback_email'] ) ? sanitize_email( wp_unslash( $_POST['soge_feedback_email'] ) ) : '';

	$payload = array(
		'plugin'   => 'soge-lookup',
		'version'  => SOGE_LOOKUP_VERSION,
		'site'     => home_url( '/' ),
		'locale'   => get_locale(),
		'category' => $category,
		'message'  => $message,
	);
	if ( '' !== $email && is_email( $email ) ) {
		$payload['email'] = $email;
	}

	$response = wp_remote_post(
		'https://plugins.lynbro.dk/v1/feedback',
		array(
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'        => wp_json_encode( $payload ),
			'user-agent'  => 'SogeLookup/' . SOGE_LOOKUP_VERSION . '; ' . home_url( '/' ),
		)
	);

	$status = 'fail';
	if ( ! is_wp_error( $response ) ) {
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			$status = 'ok';
		}
	}

	wp_safe_redirect( add_query_arg( 'soge_feedback', $status, $redirect ) );
	exit;
}
add_action( 'admin_post_soge_lookup_feedback', 'soge_lookup_feedback_submit' );

/**
 * Tell the owner what happened to their message — on the Feedback tab itself,
 * where they just pressed the button.
 */
function soge_lookup_feedback_result() {
	if ( empty( $_GET['soge_feedback'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag.
		return;
	}
	$status   = sanitize_key( wp_unslash( $_GET['soge_feedback'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag.
	$messages = array(
		'ok'    => array( 'success', __( 'Thank you — your message reached us.', 'lynbro-soge-lookup' ) ),
		'empty' => array( 'error', __( 'Please write a message before sending.', 'lynbro-soge-lookup' ) ),
		'fail'  => array( 'error', __( 'The message could not be sent. Please try again later, or use the support forum.', 'lynbro-soge-lookup' ) ),
	);
	if ( ! isset( $messages[ $status ] ) ) {
		return;
	}
	printf(
		'<div class="notice notice-%1$s inline"><p>%2$s</p></div>',
		esc_attr( $messages[ $status ][0] ),
		esc_html( $messages[ $status ][1] )
	);
}
