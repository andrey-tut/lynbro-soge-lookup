<?php
/**
 * Admin UI: submenu under the shared "Lynbro" menu with Dashboard / Settings /
 * Usage / Tools tabs. Settings are saved through the Settings API with a
 * sanitize callback; the API key is encrypted at rest and never re-echoed.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Admin {

	const PAGE = 'soge-lookup';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SOGE_LOOKUP_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Submenu under the shared Lynbro parent (registered by lynbro-core).
	 */
	public function register_menu() {
		Lynbro_Admin_Menu::add(
			array(
				'slug'       => self::PAGE,
				'page_title' => __( 'Soge Lookup — CVR & DMR', 'lynbro-soge-lookup' ),
				'menu_title' => __( 'Soge Lookup', 'lynbro-soge-lookup' ),
				'capability' => 'manage_options',
				'callback'   => array( $this, 'render_page' ),
			)
		);
	}

	/**
	 * Settings API registration.
	 */
	public function register_settings() {
		register_setting(
			'soge_lookup',
			SOGE_LOOKUP_OPT_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitize + normalize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array Clean settings.
	 */
	public function sanitize_settings( $input ): array {
		$existing = get_option( SOGE_LOOKUP_OPT_SETTINGS, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}
		$input = is_array( $input ) ? $input : array();

		// Start from the current stored settings so a tab-scoped form only
		// updates its own fields and never wipes the others.
		$out = $existing;

		// The API key is always preserved unless the Settings form changed it.
		$tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : 'settings';

		if ( 'integrations' === $tab ) {
			$out['auto_target'] = ! empty( $input['auto_target'] );
			$out['woo_fitment'] = ! empty( $input['woo_fitment'] );
			$out['fitment_attribute'] = isset( $input['fitment_attribute'] )
				? sanitize_key( $input['fitment_attribute'] )
				: 'pa_maerke';

			$state = array();
			$posted = isset( $input['integrations'] ) && is_array( $input['integrations'] ) ? $input['integrations'] : array();
			foreach ( Soge_Lookup_Integrations::registry() as $it ) {
				$state[ $it['id'] ] = ! empty( $posted[ $it['id'] ] );
			}
			$out['integrations'] = $state;

			$valid                = array_keys( Soge_Lookup_Render::live_section_labels() );
			$posted_live          = isset( $input['live_sections'] ) && is_array( $input['live_sections'] ) ? $input['live_sections'] : array();
			$out['live_sections'] = array_values( array_intersect( $valid, array_map( 'sanitize_key', $posted_live ) ) );

			return $out;
		}

		if ( 'languages' === $tab ) {
			$out['link_lang'] = in_array( $input['link_lang'] ?? 'da', array( 'da', 'en', 'uk' ), true ) ? $input['link_lang'] : 'da';
			return $out;
		}

		// Settings tab.
		$typed = isset( $input['api_key'] ) ? trim( (string) wp_unslash( $input['api_key'] ) ) : '';
		if ( '-' === $typed ) {
			$out['api_key'] = '';
		} elseif ( '' !== $typed ) {
			$out['api_key'] = soge_lookup_encrypt( sanitize_text_field( $typed ) );
		} else {
			$out['api_key'] = (string) ( $existing['api_key'] ?? '' );
		}

		$out['cache_ttl']         = max( 1, min( 48, absint( $input['cache_ttl'] ?? 24 ) ) );
		$out['rate_limit']        = max( 1, min( 120, absint( $input['rate_limit'] ?? 10 ) ) );
		$out['link_lang']         = in_array( $input['link_lang'] ?? 'da', array( 'da', 'en', 'uk' ), true ) ? $input['link_lang'] : 'da';
		$out['show_link']         = ! empty( $input['show_link'] );
		$out['extended_sections'] = ! empty( $input['extended_sections'] );

		return $out;
	}

	/**
	 * Admin assets for our page only.
	 *
	 * @param string $hook Current page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style(
			'soge-lookup-admin',
			SOGE_LOOKUP_URL . 'admin/admin.css',
			array( 'lynbro-admin' ),
			SOGE_LOOKUP_VERSION
		);
		wp_enqueue_script(
			'soge-lookup-admin',
			SOGE_LOOKUP_URL . 'admin/admin.js',
			array(),
			SOGE_LOOKUP_VERSION,
			true
		);
		wp_localize_script(
			'soge-lookup-admin',
			'sogeLookupAdmin',
			array(
				'restUrl' => esc_url_raw( rest_url( 'soge-lookup/v1' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'lynbro-soge-lookup' ),
					'failed'  => __( 'Test failed — could not reach this site\'s REST API.', 'lynbro-soge-lookup' ),
				),
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'lynbro-soge-lookup' ) . '</a>' );
		return $links;
	}

	/**
	 * The admin tabs, in reading order: set it up, see how it is doing, then
	 * everything about the plugin itself.
	 *
	 * @return array<string,string> slug => label.
	 */
	public static function tabs(): array {
		return array(
			'dashboard'    => __( 'Dashboard', 'lynbro-soge-lookup' ),
			'integrations' => __( 'Integrations', 'lynbro-soge-lookup' ),
			'settings'     => __( 'Settings', 'lynbro-soge-lookup' ),
			'languages'    => __( 'Languages', 'lynbro-soge-lookup' ),
			'statistics'   => __( 'Statistics', 'lynbro-soge-lookup' ),
			'log'          => __( 'Log', 'lynbro-soge-lookup' ),
			'usage'        => __( 'Usage', 'lynbro-soge-lookup' ),
			'tools'        => __( 'Tools', 'lynbro-soge-lookup' ),
			'feedback'     => __( 'Feedback', 'lynbro-soge-lookup' ),
			'about'        => __( 'About', 'lynbro-soge-lookup' ),
		);
	}

	/**
	 * Current tab (sanitized, defaulted).
	 *
	 * @return string
	 */
	private function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'dashboard';
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'lynbro-soge-lookup' ) );
		}
		$tab      = $this->current_tab();
		$base_url = admin_url( 'admin.php?page=' . self::PAGE );
		$tabs     = self::tabs();
		?>
		<div class="wrap lynbro-wrap">
			<h1><?php esc_html_e( 'Lynbro Soge Lookup — CVR & DMR', 'lynbro-soge-lookup' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Danish vehicle (DMR) and company (CVR) lookups on your site, powered by the official Soge.dk API.', 'lynbro-soge-lookup' ); ?>
			</p>
			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a class="nav-tab <?php echo esc_attr( $tab === $slug ? 'nav-tab-active' : '' ); ?>"
						href="<?php echo esc_url( add_query_arg( 'tab', $slug, $base_url ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</h2>
			<?php
			switch ( $tab ) {
				case 'integrations':
					$this->render_integrations_tab();
					break;
				case 'settings':
					$this->render_settings_tab();
					break;
				case 'languages':
					Soge_Lookup_Admin_Tabs::languages();
					break;
				case 'statistics':
					Soge_Lookup_Admin_Tabs::statistics();
					break;
				case 'log':
					Soge_Lookup_Admin_Tabs::log();
					break;
				case 'usage':
					$this->render_usage_tab();
					break;
				case 'tools':
					$this->render_tools_tab();
					break;
				case 'feedback':
					Soge_Lookup_Admin_Tabs::feedback();
					break;
				case 'about':
					Soge_Lookup_Admin_Tabs::about();
					break;
				default:
					$this->render_dashboard_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Integrations: enable/disable per plugin, auto-target + fitment toggles,
	 * the [soge_prefill] recipe and field-role reference. Registry-driven, with
	 * "active on this site" detection — mirrors the Lynbro suite style.
	 */
	private function render_integrations_tab() {
		$roles    = Soge_Lookup_Integrations::roles();
		$settings = soge_lookup_settings();
		$state    = Soge_Lookup_Integrations::state();
		$has_key  = '' !== $settings['api_key'];
		$opt      = SOGE_LOOKUP_OPT_SETTINGS;
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Form prefill — vehicle × company', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc">
				<?php esc_html_e( 'Add the “Soge.dk Form Prefill” block (or the [soge_prefill] shortcode) to any page with a form. The visitor types a Danish plate/VIN and/or a CVR, and your fields fill automatically — vehicle details from DMR, company & billing details from CVR. Works with WooCommerce, Contact Form 7, WPForms, Gravity, Fluent, Elementor, booking forms and plain HTML.', 'lynbro-soge-lookup' ); ?>
			</p>
			<?php if ( ! $has_key ) : ?>
				<p>
					<span class="lynbro-badge soon"><?php esc_html_e( 'Action needed', 'lynbro-soge-lookup' ); ?></span>
					<?php
					printf(
						/* translators: %s: link to the Dashboard tab. */
						esc_html__( 'Add and test your Soge.dk API key on the %s first — prefill uses the same key.', 'lynbro-soge-lookup' ),
						'<a href="' . esc_url( add_query_arg( 'tab', 'dashboard', admin_url( 'admin.php?page=' . self::PAGE ) ) ) . '">' . esc_html__( 'Dashboard', 'lynbro-soge-lookup' ) . '</a>'
					);
					?>
				</p>
			<?php else : ?>
				<p><span class="lynbro-badge installed"><?php esc_html_e( 'Ready', 'lynbro-soge-lookup' ); ?></span> <?php esc_html_e( 'Your API key is saved — prefill is ready to use.', 'lynbro-soge-lookup' ); ?></p>
			<?php endif; ?>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'soge_lookup' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[_tab]" value="integrations" />

			<div class="lynbro-section">
				<h2><?php esc_html_e( 'Where prefill runs', 'lynbro-soge-lookup' ); ?></h2>
				<p class="desc"><?php esc_html_e( 'Turn autofill on for the plugins you use. Plugins detected on this site are marked. With auto-fill on, the widget finds common fields (WooCommerce billing, address fields) for you — no selectors needed.', 'lynbro-soge-lookup' ); ?></p>
				<div class="lynbro-grid">
					<?php foreach ( Soge_Lookup_Integrations::registry() as $it ) : ?>
						<?php
						$id       = $it['id'];
						$detected = Soge_Lookup_Integrations::detected( $it );
						$on       = ! empty( $state[ $id ] );
						?>
						<div class="lynbro-card">
							<div class="head">
								<div>
									<h3><?php echo esc_html( $it['label'] ); ?></h3>
									<?php if ( $detected ) : ?>
										<span class="lynbro-badge installed"><?php esc_html_e( 'Active on this site', 'lynbro-soge-lookup' ); ?></span>
									<?php else : ?>
										<span class="lynbro-badge soon"><?php esc_html_e( 'Not detected', 'lynbro-soge-lookup' ); ?></span>
									<?php endif; ?>
								</div>
							</div>
							<p><?php echo esc_html( $it['note'] ); ?></p>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[integrations][<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( $on ); ?> />
								<?php esc_html_e( 'Enabled', 'lynbro-soge-lookup' ); ?>
							</label>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="lynbro-section">
				<h2><?php esc_html_e( 'Options', 'lynbro-soge-lookup' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto-fill matching fields', 'lynbro-soge-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[auto_target]" value="1" <?php checked( ! empty( $state['auto_target'] ) ); ?> />
								<?php esc_html_e( 'Detect and fill common form fields automatically (recommended)', 'lynbro-soge-lookup' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Matches company/address fields by known plugin markup and by field label/name. Turn off to fill only the selectors you map explicitly.', 'lynbro-soge-lookup' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Extended vehicle data', 'lynbro-soge-lookup' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Extended vehicle data', 'lynbro-soge-lookup' ); ?></legend>
								<?php
								$enabled_live = Soge_Lookup_Render::enabled_live_sections();
								foreach ( Soge_Lookup_Render::live_section_labels() as $section => $label ) :
									?>
									<label style="display:block;margin-bottom:4px">
										<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[live_sections][]"
											value="<?php echo esc_attr( $section ); ?>"
											<?php checked( in_array( $section, $enabled_live, true ) ); ?> />
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description">
								<?php esc_html_e( 'Shown under a vehicle card, loaded after the page appears so they never slow it down. Each one is a separate live query to an external registry, so switching on everything makes the extra data take longer to arrive. Sections your Soge.dk plan does not include are skipped.', 'lynbro-soge-lookup' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'WooCommerce “fits your car?”', 'lynbro-soge-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[woo_fitment]" value="1" <?php checked( ! empty( $state['woo_fitment'] ) ); ?> <?php disabled( ! class_exists( 'WooCommerce' ) ); ?> />
								<?php esc_html_e( 'Show a plate-lookup box on product pages that checks if the part fits the customer’s car', 'lynbro-soge-lookup' ); ?>
							</label>
							<?php if ( ! class_exists( 'WooCommerce' ) ) : ?>
								<p class="description"><?php esc_html_e( 'WooCommerce is not active on this site.', 'lynbro-soge-lookup' ); ?></p>
							<?php else : ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: product attribute slug, e.g. pa_maerke. */
										esc_html__( 'Match against the product attribute %s (the make). Tag products with this attribute; the filter soge_lookup_fitment_attribute can change it.', 'lynbro-soge-lookup' ),
										'<code>' . esc_html( $settings['fitment_attribute'] ) . '</code>'
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>

			<?php submit_button(); ?>
		</form>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Field reference', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc"><?php esc_html_e( 'For custom fields (or to be precise), map each role to a CSS selector — in the block sidebar, the Elementor widget, or the shortcode below. A “preset” fills WooCommerce/Contact Form 7/Elementor selectors for you.', 'lynbro-soge-lookup' ); ?></p>
			<div class="lynbro-grid">
				<div class="lynbro-card">
					<div class="head"><span class="ic">🚗</span><h3><?php esc_html_e( 'Vehicle (plate/VIN)', 'lynbro-soge-lookup' ); ?></h3></div>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Attribute', 'lynbro-soge-lookup' ); ?></th><th><?php esc_html_e( 'Fills', 'lynbro-soge-lookup' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $roles['vehicle'] as $role => $label ) : ?>
							<?php if ( 'title' === $role ) { continue; } ?>
							<tr><td><code>v_<?php echo esc_html( $role ); ?></code></td><td><?php echo esc_html( $label ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="lynbro-card">
					<div class="head"><span class="ic">🏢</span><h3><?php esc_html_e( 'Company (CVR)', 'lynbro-soge-lookup' ); ?></h3></div>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Attribute', 'lynbro-soge-lookup' ); ?></th><th><?php esc_html_e( 'Fills', 'lynbro-soge-lookup' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $roles['company'] as $role => $label ) : ?>
							<tr><td><code>c_<?php echo esc_html( $role ); ?></code></td><td><?php echo esc_html( $label ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
			<p class="lynbro-muted">
				<?php esc_html_e( 'Shortcode example:', 'lynbro-soge-lookup' ); ?>
				<code>[soge_prefill c_name="#billing_company" c_cvr="#dk_cvr" v_make="#car_make" v_vin="#car_vin"]</code>
			</p>
		</div>
		<?php
	}

	/**
	 * Dashboard: an overview — is the key working, what has it been doing,
	 * anything broken — with the detail one click away in its own tab.
	 */
	private function render_dashboard_tab() {
		if ( function_exists( 'soge_lookup_review_panel' ) ) {
			soge_lookup_review_panel();
		}
		$settings = soge_lookup_settings();
		$has_key  = '' !== $settings['api_key'];
		$stats    = get_option( SOGE_LOOKUP_OPT_STATS, array() );
		$stats    = is_array( $stats ) ? $stats : array();
		$log      = get_option( SOGE_LOOKUP_OPT_LOG, array() );
		$log      = is_array( $log ) ? array_slice( array_reverse( $log ), 0, 3 ) : array();
		$base     = admin_url( 'admin.php?page=' . self::PAGE );

		$api   = (int) ( $stats['api_requests'] ?? 0 );
		$cache = (int) ( $stats['cache_hits'] ?? 0 );
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Connection', 'lynbro-soge-lookup' ); ?></h2>
			<?php if ( $has_key ) : ?>
				<p><?php esc_html_e( 'An API key is saved (stored encrypted).', 'lynbro-soge-lookup' ); ?></p>
				<p>
					<button type="button" class="button button-primary" id="soge-lookup-test"><?php esc_html_e( 'Test connection', 'lynbro-soge-lookup' ); ?></button>
					<span id="soge-lookup-test-result" role="status"></span>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'No API key yet. Get a free key on Soge.dk (no card required), then paste it under Settings.', 'lynbro-soge-lookup' ); ?></p>
				<p>
					<a class="button button-primary" href="https://soge.dk/auth/register?utm_source=wp-plugin&utm_medium=admin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a free API key', 'lynbro-soge-lookup' ); ?></a>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base ) ); ?>"><?php esc_html_e( 'Open Settings', 'lynbro-soge-lookup' ); ?></a>
				</p>
			<?php endif; ?>
		</div>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'At a glance', 'lynbro-soge-lookup' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: number of API requests, 2: number of cache hits. */
					esc_html__( 'API requests made: %1$s · served from cache: %2$s', 'lynbro-soge-lookup' ),
					esc_html( number_format_i18n( $api ) ),
					esc_html( number_format_i18n( $cache ) )
				);
				?>
			</p>
			<p class="lynbro-muted"><?php esc_html_e( 'Cached answers do not count against your Soge.dk monthly quota.', 'lynbro-soge-lookup' ); ?></p>
			<p>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'tab', 'statistics', $base ) ); ?>"><?php esc_html_e( 'See statistics', 'lynbro-soge-lookup' ); ?></a>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'tab', 'usage', $base ) ); ?>"><?php esc_html_e( 'Shortcodes & blocks', 'lynbro-soge-lookup' ); ?></a>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'tab', 'integrations', $base ) ); ?>"><?php esc_html_e( 'Form prefill', 'lynbro-soge-lookup' ); ?></a>
			</p>
		</div>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Recent errors', 'lynbro-soge-lookup' ); ?></h2>
			<?php if ( ! $log ) : ?>
				<p><?php esc_html_e( 'No errors logged. 🎉', 'lynbro-soge-lookup' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'Endpoint', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'Status', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'Message', 'lynbro-soge-lookup' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) ( $entry['time'] ?? 0 ) ) ); ?></td>
								<td><code><?php echo esc_html( (string) ( $entry['path'] ?? '' ) ); ?></code></td>
								<td><?php echo esc_html( (string) ( $entry['status'] ?? '' ) ); ?></td>
								<td><?php echo esc_html( (string) ( $entry['message'] ?? '' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><a class="button" href="<?php echo esc_url( add_query_arg( 'tab', 'log', $base ) ); ?>"><?php esc_html_e( 'Open the full log', 'lynbro-soge-lookup' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Settings tab (Settings API form).
	 */
	private function render_settings_tab() {
		$settings = soge_lookup_settings();
		$has_key  = '' !== $settings['api_key'];
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'soge_lookup' ); ?>
			<input type="hidden" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[_tab]" value="settings" />
			<div class="lynbro-section">
				<h2><?php esc_html_e( 'Soge.dk API', 'lynbro-soge-lookup' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="soge-api-key"><?php esc_html_e( 'API key', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<input type="password" id="soge-api-key" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[api_key]"
								value="" autocomplete="new-password" class="regular-text"
								placeholder="<?php echo $has_key ? esc_attr__( '•••••••• (saved)', 'lynbro-soge-lookup' ) : esc_attr__( 'Paste your key', 'lynbro-soge-lookup' ); ?>">
							<p class="description">
								<?php esc_html_e( 'Stored encrypted, used only server-side. Leave empty to keep the saved key; enter "-" to remove it.', 'lynbro-soge-lookup' ); ?>
								<a href="https://soge.dk/auth/register?utm_source=wp-plugin&utm_medium=admin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a free key', 'lynbro-soge-lookup' ); ?></a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soge-cache-ttl"><?php esc_html_e( 'Cache lifetime (hours)', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<input type="number" id="soge-cache-ttl" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[cache_ttl]"
								value="<?php echo esc_attr( (string) $settings['cache_ttl'] ); ?>" min="1" max="48" class="small-text">
							<span class="lynbro-badge"><?php esc_html_e( 'Default: 24', 'lynbro-soge-lookup' ); ?></span>
							<p class="description"><?php esc_html_e( '1–48. Soge.dk terms allow caching for up to 48 hours; registry data updates weekly. A longer cache saves your monthly quota.', 'lynbro-soge-lookup' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soge-rate-limit"><?php esc_html_e( 'Visitor rate limit (per minute)', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<input type="number" id="soge-rate-limit" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[rate_limit]"
								value="<?php echo esc_attr( (string) $settings['rate_limit'] ); ?>" min="1" max="120" class="small-text">
							<span class="lynbro-badge"><?php esc_html_e( 'Default: 10', 'lynbro-soge-lookup' ); ?></span>
							<p class="description"><?php esc_html_e( 'Maximum lookups per visitor IP per minute on the public search forms. Protects your Soge.dk quota. Only a salted hash of the IP is stored.', 'lynbro-soge-lookup' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="lynbro-section">
				<h2><?php esc_html_e( 'Display', 'lynbro-soge-lookup' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Report links', 'lynbro-soge-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[show_link]" value="1" <?php checked( $settings['show_link'] ); ?>>
								<?php esc_html_e( 'Show a "View the full report on Soge.dk" link under result cards', 'lynbro-soge-lookup' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Plan-dependent data', 'lynbro-soge-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[extended_sections]" value="1" <?php checked( $settings['extended_sections'] ); ?>>
								<?php esc_html_e( 'Request extended data (inspection history, insurance, recalls) when your Soge.dk plan includes it', 'lynbro-soge-lookup' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'If your plan does not include an endpoint, the section is simply skipped.', 'lynbro-soge-lookup' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Usage tab: shortcode / block / widget reference.
	 */
	private function render_usage_tab() {
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Shortcodes', 'lynbro-soge-lookup' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<tr>
						<td><code>[soge_vehicle]</code></td>
						<td><?php esc_html_e( 'Vehicle search form (visitors enter a plate or VIN).', 'lynbro-soge-lookup' ); ?></td>
					</tr>
					<tr>
						<td><code>[soge_vehicle identifier="AB12345"]</code></td>
						<td><?php esc_html_e( 'Fixed vehicle card rendered into the page (SEO-indexable).', 'lynbro-soge-lookup' ); ?></td>
					</tr>
					<tr>
						<td><code>[soge_company]</code></td>
						<td><?php esc_html_e( 'Company search form (CVR number or name).', 'lynbro-soge-lookup' ); ?></td>
					</tr>
					<tr>
						<td><code>[soge_company cvr="25052943"]</code></td>
						<td><?php esc_html_e( 'Fixed company card — e.g. your own company details.', 'lynbro-soge-lookup' ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Blocks & widget', 'lynbro-soge-lookup' ); ?></h2>
			<p><?php esc_html_e( 'In the block editor, add "Soge.dk Vehicle Lookup" or "Soge.dk Company Lookup". Classic themes can use the "Lynbro Soge Lookup" widget under Appearance → Widgets.', 'lynbro-soge-lookup' ); ?></p>
			<p class="lynbro-muted"><?php esc_html_e( 'All lookups run through your own site (REST proxy) — the API key never reaches visitors\' browsers. Results are cached to spare your monthly quota.', 'lynbro-soge-lookup' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Tools tab: shared export/reset + cache flush.
	 */
	private function render_tools_tab() {
		if ( function_exists( 'lynbro_render_tools_section' ) ) {
			lynbro_render_tools_section(
				array( SOGE_LOOKUP_OPT_SETTINGS, SOGE_LOOKUP_OPT_STATS, SOGE_LOOKUP_OPT_LOG ),
				self::PAGE
			);
		}
		$flush_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=soge_lookup_flush_cache' ),
			'soge_lookup_flush_cache'
		);
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Cache', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc"><?php esc_html_e( 'Cached Soge.dk answers are stored as transients and expire on their own. Flush them to force fresh data on the next lookup.', 'lynbro-soge-lookup' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $flush_url ); ?>"><?php esc_html_e( 'Flush lookup cache', 'lynbro-soge-lookup' ); ?></a></p>
		</div>
		<?php
	}
}

new Soge_Lookup_Admin();

/**
 * admin-post: flush the lookup cache (manage_options + nonce).
 */
function soge_lookup_flush_cache_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'lynbro-soge-lookup' ) );
	}
	check_admin_referer( 'soge_lookup_flush_cache' );
	Soge_Lookup_API_Client::flush_cache();
	wp_safe_redirect( admin_url( 'admin.php?page=' . Soge_Lookup_Admin::PAGE . '&tab=tools&flushed=1' ) );
	exit;
}
add_action( 'admin_post_soge_lookup_flush_cache', 'soge_lookup_flush_cache_handler' );

/**
 * admin-post: reset the local statistics counters (manage_options + nonce).
 */
function soge_lookup_reset_stats_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'lynbro-soge-lookup' ) );
	}
	check_admin_referer( 'soge_lookup_reset_stats' );
	delete_option( SOGE_LOOKUP_OPT_STATS );
	wp_safe_redirect( admin_url( 'admin.php?page=' . Soge_Lookup_Admin::PAGE . '&tab=statistics' ) );
	exit;
}
add_action( 'admin_post_soge_lookup_reset_stats', 'soge_lookup_reset_stats_handler' );

/**
 * admin-post: clear the error log (manage_options + nonce).
 */
function soge_lookup_clear_log_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'lynbro-soge-lookup' ) );
	}
	check_admin_referer( 'soge_lookup_clear_log' );
	delete_option( SOGE_LOOKUP_OPT_LOG );
	wp_safe_redirect( admin_url( 'admin.php?page=' . Soge_Lookup_Admin::PAGE . '&tab=log' ) );
	exit;
}
add_action( 'admin_post_soge_lookup_clear_log', 'soge_lookup_clear_log_handler' );

/**
 * Declare which options this screen owns, at load time.
 *
 * The Tools export/reset handlers run on admin-post.php, where this settings
 * page never renders — so the declaration cannot wait for render. It also must
 * not travel in the request: every Lynbro plugin shares the option prefix, so a
 * request-supplied list would let one plugin's Tools form read or delete
 * another's settings.
 *
 * @param array<int,string> $keys Already-declared option names.
 * @param string            $page Page slug being acted on.
 * @return array<int,string>
 */
function lynbro_soge_lookup_tools_option_keys( $keys, $page ) {
	if ( 'soge-lookup' !== $page ) {
		return $keys;
	}
	return array_merge( (array) $keys, array( SOGE_LOOKUP_OPT_SETTINGS, SOGE_LOOKUP_OPT_STATS, SOGE_LOOKUP_OPT_LOG ) );
}
add_filter( 'lynbro_tools_option_keys', 'lynbro_soge_lookup_tools_option_keys', 10, 2 );
