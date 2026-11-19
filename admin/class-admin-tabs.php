<?php
/**
 * Admin tab renderers that are about the plugin itself rather than its settings:
 * Statistics, Log, Languages, Feedback and About.
 *
 * Kept out of class-admin.php so the settings screen stays readable.
 *
 * @package SogeLookup
 */

defined( 'ABSPATH' ) || exit;

class Soge_Lookup_Admin_Tabs {

	/**
	 * Statistics: how the Soge.dk quota is actually being spent.
	 *
	 * Everything here is counted locally, on this site — no visitor data, no
	 * identifiers, nothing sent anywhere.
	 */
	public static function statistics() {
		$stats = get_option( SOGE_LOOKUP_OPT_STATS, array() );
		$stats = is_array( $stats ) ? $stats : array();

		$api    = (int) ( $stats['api_requests'] ?? 0 );
		$cache  = (int) ( $stats['cache_hits'] ?? 0 );
		$errors = (int) ( $stats['errors'] ?? 0 );
		$total  = $api + $cache;
		$rate   = $total > 0 ? round( $cache / $total * 100 ) : 0;
		$last   = (int) ( $stats['last_request'] ?? 0 );

		$reset_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=soge_lookup_reset_stats' ),
			'soge_lookup_reset_stats'
		);
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Lookups', 'lynbro-soge-lookup' ); ?></h2>
			<div class="soge-stat-grid">
				<?php
				self::stat_card( __( 'Requests to Soge.dk', 'lynbro-soge-lookup' ), number_format_i18n( $api ) );
				self::stat_card( __( 'Served from cache', 'lynbro-soge-lookup' ), number_format_i18n( $cache ) );
				self::stat_card(
					__( 'Saved by caching', 'lynbro-soge-lookup' ),
					/* translators: %s: percentage of lookups answered from cache. */
					sprintf( esc_html__( '%s%%', 'lynbro-soge-lookup' ), number_format_i18n( $rate ) )
				);
				self::stat_card( __( 'Errors', 'lynbro-soge-lookup' ), number_format_i18n( $errors ) );
				?>
			</div>
			<p class="lynbro-muted">
				<?php esc_html_e( 'Answers served from cache never touch your Soge.dk monthly quota. Raising the cache lifetime under Settings raises this share.', 'lynbro-soge-lookup' ); ?>
				<?php if ( $last ) : ?>
					<br />
					<?php
					printf(
						/* translators: %s: human-readable time difference, e.g. "5 minutes". */
						esc_html__( 'Last request: %s ago.', 'lynbro-soge-lookup' ),
						esc_html( human_time_diff( $last, time() ) )
					);
					?>
				<?php endif; ?>
			</p>
		</div>

		<?php
		$by_kind = isset( $stats['by_kind'] ) && is_array( $stats['by_kind'] ) ? $stats['by_kind'] : array();
		if ( $by_kind ) :
			$labels = array(
				'vehicle'  => __( 'Vehicle cards (DMR)', 'lynbro-soge-lookup' ),
				'company'  => __( 'Company lookups (CVR)', 'lynbro-soge-lookup' ),
				'extended' => __( 'Extended vehicle sections', 'lynbro-soge-lookup' ),
			);
			$max = max( array_map( 'intval', $by_kind ) );
			?>
			<div class="lynbro-section">
				<h2><?php esc_html_e( 'What is being looked up', 'lynbro-soge-lookup' ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<?php foreach ( $labels as $key => $label ) : ?>
							<?php
							$value = (int) ( $by_kind[ $key ] ?? 0 );
							$width = $max > 0 ? max( 1, (int) round( $value / $max * 100 ) ) : 0;
							?>
							<tr>
								<td style="width:16em"><?php echo esc_html( $label ); ?></td>
								<td>
									<span class="soge-bar" style="width:<?php echo esc_attr( (string) $width ); ?>%"></span>
								</td>
								<td style="width:6em;text-align:right"><?php echo esc_html( number_format_i18n( $value ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="lynbro-muted"><?php esc_html_e( 'Each extended section is a separate live call to an external registry — that is why only three are enabled by default under Integrations.', 'lynbro-soge-lookup' ); ?></p>
			</div>
		<?php endif; ?>

		<?php
		$daily = isset( $stats['daily'] ) && is_array( $stats['daily'] ) ? $stats['daily'] : array();
		if ( $daily ) :
			ksort( $daily );
			$daily = array_slice( $daily, -14, null, true );
			$peak  = 1;
			foreach ( $daily as $row ) {
				$peak = max( $peak, (int) ( $row['api'] ?? 0 ) + (int) ( $row['cache'] ?? 0 ) );
			}
			?>
			<div class="lynbro-section">
				<h2><?php esc_html_e( 'Last 14 days', 'lynbro-soge-lookup' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Day', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'Activity', 'lynbro-soge-lookup' ); ?></th>
							<th style="text-align:right"><?php esc_html_e( 'To Soge.dk', 'lynbro-soge-lookup' ); ?></th>
							<th style="text-align:right"><?php esc_html_e( 'From cache', 'lynbro-soge-lookup' ); ?></th>
							<th style="text-align:right"><?php esc_html_e( 'Errors', 'lynbro-soge-lookup' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_reverse( $daily, true ) as $day => $row ) : ?>
							<?php
							$d_api   = (int) ( $row['api'] ?? 0 );
							$d_cache = (int) ( $row['cache'] ?? 0 );
							$d_err   = (int) ( $row['err'] ?? 0 );
							$w_api   = (int) round( $d_api / $peak * 100 );
							$w_cache = (int) round( $d_cache / $peak * 100 );
							?>
							<tr>
								<td><?php echo esc_html( $day ); ?></td>
								<td>
									<span class="soge-bar" style="width:<?php echo esc_attr( (string) $w_api ); ?>%"></span><span
										class="soge-bar soge-bar--cache" style="width:<?php echo esc_attr( (string) $w_cache ); ?>%"></span>
								</td>
								<td style="text-align:right"><?php echo esc_html( number_format_i18n( $d_api ) ); ?></td>
								<td style="text-align:right"><?php echo esc_html( number_format_i18n( $d_cache ) ); ?></td>
								<td style="text-align:right"><?php echo esc_html( number_format_i18n( $d_err ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Privacy', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc"><?php esc_html_e( 'These counters live in your own database and are never sent anywhere. No visitor IP, no searched plate or CVR and no personal data is stored in them.', 'lynbro-soge-lookup' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $reset_url ); ?>"><?php esc_html_e( 'Reset statistics', 'lynbro-soge-lookup' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * One big-number card.
	 *
	 * @param string $label Card label.
	 * @param string $value Already formatted value.
	 */
	private static function stat_card( string $label, string $value ) {
		?>
		<div class="soge-stat">
			<span class="soge-stat__value"><?php echo esc_html( $value ); ?></span>
			<span class="soge-stat__label"><?php echo esc_html( $label ); ?></span>
		</div>
		<?php
	}

	/**
	 * Log: every failed call to Soge.dk, newest first.
	 */
	public static function log() {
		$log = get_option( SOGE_LOOKUP_OPT_LOG, array() );
		$log = is_array( $log ) ? array_reverse( $log ) : array();

		$clear_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=soge_lookup_clear_log' ),
			'soge_lookup_clear_log'
		);
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Request log', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc">
				<?php esc_html_e( 'Failed calls to Soge.dk, so you can tell a wrong key from an expired plan from a network problem. Successful lookups are not logged, and neither is anything a visitor typed.', 'lynbro-soge-lookup' ); ?>
			</p>
			<?php if ( ! $log ) : ?>
				<p><?php esc_html_e( 'Nothing logged — every call so far has succeeded.', 'lynbro-soge-lookup' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'Endpoint', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'Status', 'lynbro-soge-lookup' ); ?></th>
							<th><?php esc_html_e( 'What it means', 'lynbro-soge-lookup' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) ( $entry['time'] ?? 0 ) ) ); ?></td>
								<td><code><?php echo esc_html( (string) ( $entry['path'] ?? '' ) ); ?></code></td>
								<td><?php echo esc_html( (string) ( $entry['status'] ?? '' ) ); ?></td>
								<td>
									<?php echo esc_html( (string) ( $entry['message'] ?? '' ) ); ?>
									<?php $hint = self::status_hint( (int) ( $entry['status'] ?? 0 ) ); ?>
									<?php if ( '' !== $hint ) : ?>
										<br /><span class="lynbro-muted"><?php echo esc_html( $hint ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><a class="button" href="<?php echo esc_url( $clear_url ); ?>"><?php esc_html_e( 'Clear log', 'lynbro-soge-lookup' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Plain-language explanation for the statuses that actually need one.
	 *
	 * @param int $status HTTP status.
	 * @return string
	 */
	private static function status_hint( int $status ): string {
		$hints = array(
			0   => __( 'Your server could not reach soge.dk at all — usually a firewall or DNS problem.', 'lynbro-soge-lookup' ),
			401 => __( 'The API key was rejected. Check it under Settings.', 'lynbro-soge-lookup' ),
			402 => __( 'This data is not included in your Soge.dk plan.', 'lynbro-soge-lookup' ),
			403 => __( 'Either your plan does not cover this, or the key is in use from another device — rotate it on Soge.dk.', 'lynbro-soge-lookup' ),
			429 => __( 'Too many requests. A longer cache lifetime under Settings will help.', 'lynbro-soge-lookup' ),
			500 => __( 'Soge.dk had a server-side problem. Nothing to fix on your side.', 'lynbro-soge-lookup' ),
		);
		return isset( $hints[ $status ] ) ? $hints[ $status ] : '';
	}

	/**
	 * Languages: which translation this site is actually running, and the
	 * language of the links that open on Soge.dk.
	 */
	public static function languages() {
		$settings = soge_lookup_settings();
		$site     = get_locale();
		// Admins can pick their own language in their profile, so the screen you
		// are reading may not be in the site's language at all.
		$mine      = get_user_locale();
		$installed = self::installed_translations();
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'This site', 'lynbro-soge-lookup' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Site language', 'lynbro-soge-lookup' ); ?></th>
					<td>
						<code><?php echo esc_html( $site ); ?></code>
						<?php if ( in_array( $site, $installed, true ) ) : ?>
							<span class="lynbro-badge"><?php esc_html_e( 'Translation installed', 'lynbro-soge-lookup' ); ?></span>
						<?php else : ?>
							<span class="lynbro-badge"><?php esc_html_e( 'English', 'lynbro-soge-lookup' ); ?></span>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( 'Result cards and forms follow the site language. Change it under Settings → General.', 'lynbro-soge-lookup' ); ?>
						</p>
					</td>
				</tr>
				<?php if ( $mine !== $site ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Your admin language', 'lynbro-soge-lookup' ); ?></th>
						<td>
							<code><?php echo esc_html( $mine ); ?></code>
							<?php if ( in_array( $mine, $installed, true ) ) : ?>
								<span class="lynbro-badge"><?php esc_html_e( 'Translation installed', 'lynbro-soge-lookup' ); ?></span>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'Set in your user profile — that is why this screen may not match the site language.', 'lynbro-soge-lookup' ); ?>
							</p>
						</td>
					</tr>
				<?php endif; ?>
			</table>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'soge_lookup' ); ?>
			<input type="hidden" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[_tab]" value="languages" />
			<div class="lynbro-section">
				<h2><?php esc_html_e( 'Links to Soge.dk', 'lynbro-soge-lookup' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="soge-link-lang"><?php esc_html_e( 'Report link language', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<select id="soge-link-lang" name="<?php echo esc_attr( SOGE_LOOKUP_OPT_SETTINGS ); ?>[link_lang]">
								<option value="da" <?php selected( $settings['link_lang'], 'da' ); ?>><?php esc_html_e( 'Danish', 'lynbro-soge-lookup' ); ?></option>
								<option value="en" <?php selected( $settings['link_lang'], 'en' ); ?>><?php esc_html_e( 'English', 'lynbro-soge-lookup' ); ?></option>
								<option value="uk" <?php selected( $settings['link_lang'], 'uk' ); ?>><?php esc_html_e( 'Ukrainian', 'lynbro-soge-lookup' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Language of the "full report" links that open on Soge.dk. This is a property of the link, not a translation of the plugin — the plugin itself follows the WordPress language above.', 'lynbro-soge-lookup' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
			<?php submit_button(); ?>
		</form>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Translations', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc">
				<?php esc_html_e( 'Translations are delivered by WordPress itself, from translate.wordpress.org — the same place any WordPress speaker can contribute them. WordPress downloads and updates them for you; nothing to install by hand.', 'lynbro-soge-lookup' ); ?>
			</p>
			<?php if ( $installed ) : ?>
				<?php $names = self::locale_names(); ?>
				<p class="desc"><?php esc_html_e( 'Installed on this site:', 'lynbro-soge-lookup' ); ?></p>
				<ul class="soge-locales">
					<?php foreach ( $installed as $locale ) : ?>
						<li class="soge-locale<?php echo ( $locale === $mine || $locale === $site ) ? ' soge-locale--current' : ''; ?>">
							<span class="soge-locale__name"><?php echo esc_html( $names[ $locale ] ?? $locale ); ?></span>
							<code><?php echo esc_html( $locale ); ?></code>
							<?php if ( $locale === $mine || $locale === $site ) : ?>
								<span class="lynbro-badge"><?php esc_html_e( 'In use', 'lynbro-soge-lookup' ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p>
					<?php esc_html_e( 'No translation is installed for this site yet. WordPress fetches one automatically once it exists for your language.', 'lynbro-soge-lookup' ); ?>
				</p>
			<?php endif; ?>
			<p class="lynbro-muted">
				<?php esc_html_e( 'Danish, Ukrainian and Russian are checked by a speaker. The rest started as drafts, so if a phrase reads awkwardly in your language, you are almost certainly right — and a correction reaches every site running this plugin.', 'lynbro-soge-lookup' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="https://translate.wordpress.org/projects/wp-plugins/lynbro-soge-lookup/" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Translate on WordPress.org', 'lynbro-soge-lookup' ); ?>
				</a>
				<a class="button" href="<?php echo esc_url( SOGE_LOOKUP_TRANSLATIONS_URL ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Read the drafts on GitHub', 'lynbro-soge-lookup' ); ?>
				</a>
			</p>
			<p class="description">
				<?php esc_html_e( 'Both routes end in the same place. WordPress.org is where a translation becomes the one users receive; GitHub is where you can read and correct the drafts without an account, in a plain text file.', 'lynbro-soge-lookup' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Locales that actually have a catalogue on this site.
	 *
	 * WordPress stores plugin language packs in wp-content/languages/plugins as
	 * "<text domain>-<locale>.mo"; a site may also carry a hand-placed catalogue
	 * inside the plugin. Read both rather than claiming what we shipped.
	 *
	 * @return array<int,string> Sorted locale codes.
	 */
	private static function installed_translations(): array {
		$found = array();
		$dirs  = array( WP_LANG_DIR . '/plugins/', SOGE_LOOKUP_DIR . 'languages/' );

		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$files = glob( $dir . SOGE_LOOKUP_SLUG . '-*.mo' );
			if ( ! $files ) {
				continue;
			}
			foreach ( $files as $file ) {
				$found[] = substr( basename( $file, '.mo' ), strlen( SOGE_LOOKUP_SLUG . '-' ) );
			}
		}

		$found = array_values( array_unique( $found ) );
		sort( $found );
		return $found;
	}

	/**
	 * Native names for the locales we ship, so the list reads as languages
	 * rather than as codes. Native names are deliberately not translated.
	 *
	 * @return array<string,string>
	 */
	private static function locale_names(): array {
		return array(
			'ar'    => 'العربية',
			'bg_BG' => 'Български',
			'cs_CZ' => 'Čeština',
			'da_DK' => 'Dansk',
			'de_DE' => 'Deutsch',
			'el'    => 'Ελληνικά',
			'en_US' => 'English',
			'es_ES' => 'Español',
			'et'    => 'Eesti',
			'fi'    => 'Suomi',
			'fr_FR' => 'Français',
			'ga'    => 'Gaeilge',
			'he_IL' => 'עברית',
			'hr'    => 'Hrvatski',
			'hu_HU' => 'Magyar',
			'id_ID' => 'Bahasa Indonesia',
			'it_IT' => 'Italiano',
			'ja'    => '日本語',
			'ko_KR' => '한국어',
			'lt_LT' => 'Lietuvių',
			'lv'    => 'Latviešu',
			'mt_MT' => 'Malti',
			'nb_NO' => 'Norsk bokmål',
			'nl_NL' => 'Nederlands',
			'pl_PL' => 'Polski',
			'pt_BR' => 'Português (Brasil)',
			'pt_PT' => 'Português',
			'ro_RO' => 'Română',
			'ru_RU' => 'Русский',
			'sk_SK' => 'Slovenčina',
			'sl_SI' => 'Slovenščina',
			'sv_SE' => 'Svenska',
			'tr_TR' => 'Türkçe',
			'uk'    => 'Українська',
			'zh_CN' => '简体中文',
		);
	}

	/**
	 * Feedback: a message goes to us only when the site owner clicks Send.
	 */
	public static function feedback() {
		if ( function_exists( 'soge_lookup_feedback_result' ) ) {
			soge_lookup_feedback_result();
		}
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Send feedback', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc">
				<?php esc_html_e( 'Missing a field, a form plugin or a piece of registry data? Found something that behaves oddly? Tell us directly — this is read by the people who write the plugin. Nothing is sent until you click Send.', 'lynbro-soge-lookup' ); ?>
			</p>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="soge_lookup_feedback" />
				<?php wp_nonce_field( 'soge_lookup_feedback' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="soge-feedback-category"><?php esc_html_e( 'Category', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<select id="soge-feedback-category" name="soge_feedback_category">
								<?php foreach ( soge_lookup_feedback_categories() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soge-feedback-message"><?php esc_html_e( 'Message', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<textarea id="soge-feedback-message" name="soge_feedback_message" class="large-text" rows="6" required
								placeholder="<?php echo esc_attr__( 'What is missing, what went wrong, or what would make this plugin better for you…', 'lynbro-soge-lookup' ); ?>"></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soge-feedback-email"><?php esc_html_e( 'Your email (optional)', 'lynbro-soge-lookup' ); ?></label></th>
						<td>
							<input type="email" id="soge-feedback-email" name="soge_feedback_email" class="regular-text" value="" placeholder="you@example.com" />
							<p class="description"><?php esc_html_e( 'Only if you would like a reply. Leave it empty to write anonymously.', 'lynbro-soge-lookup' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the Lynbro portal. */
						esc_html__( 'Your message, the plugin version and your site domain are sent to the Lynbro portal at %s. No visitor data and nothing from your lookups is included.', 'lynbro-soge-lookup' ),
						'<a href="' . esc_url( 'https://plugins.lynbro.dk' ) . '" target="_blank" rel="noopener noreferrer">plugins.lynbro.dk</a>'
					);
					?>
				</p>
				<?php submit_button( __( 'Send feedback', 'lynbro-soge-lookup' ) ); ?>
			</form>
		</div>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Public support', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc"><?php esc_html_e( 'Prefer a public thread, so other site owners can find the answer too?', 'lynbro-soge-lookup' ); ?></p>
			<p>
				<a class="button" href="https://wordpress.org/support/plugin/lynbro-soge-lookup/" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Support forum', 'lynbro-soge-lookup' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * About: what this is, who makes it, where the data comes from, and an
	 * invitation to review — asked once, politely, never nagged.
	 */
	public static function about() {
		?>
		<div class="lynbro-section">
			<h2><?php esc_html_e( 'About Lynbro Soge Lookup', 'lynbro-soge-lookup' ); ?></h2>
			<p>
				<?php esc_html_e( 'Lynbro Soge Lookup is the official WordPress client for Soge.dk: Danish vehicle records from the Motor Register (DMR) and company records from the Central Business Register (CVR), on your own site. The plugin itself is free and complete — nothing in it is switched off to sell you something later. What you pay for, if you ever do, is the data plan on Soge.dk.', 'lynbro-soge-lookup' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="https://soge.dk?utm_source=wp-plugin&utm_medium=about" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Visit Soge.dk', 'lynbro-soge-lookup' ); ?>
				</a>
				<a class="button" href="https://wordpress.org/support/plugin/lynbro-soge-lookup/" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get support', 'lynbro-soge-lookup' ); ?>
				</a>
				<a class="button" href="https://wordpress.org/support/plugin/lynbro-soge-lookup/reviews/#new-post" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( '★ Leave a review', 'lynbro-soge-lookup' ); ?>
				</a>
				<a class="button" href="https://lynbro.dk" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Lynbro', 'lynbro-soge-lookup' ); ?>
				</a>
			</p>
		</div>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Version & updates', 'lynbro-soge-lookup' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Installed version', 'lynbro-soge-lookup' ); ?></th>
					<td><code><?php echo esc_html( SOGE_LOOKUP_VERSION ); ?></code></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Updates', 'lynbro-soge-lookup' ); ?></th>
					<td>
						<p class="description" style="margin-top:0">
							<?php esc_html_e( 'Updates arrive through WordPress.org like any other plugin. There is no custom updater, no licence check and no call home.', 'lynbro-soge-lookup' ); ?>
							<a href="https://wordpress.org/plugins/lynbro-soge-lookup/#developers" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View changelog', 'lynbro-soge-lookup' ); ?></a>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Where the data comes from', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc">
				<?php esc_html_e( 'Vehicle data originates in the Danish Motor Register (Motorregisteret / DMR) and company data in the Central Business Register (CVR), both public Danish registries, delivered to your site through the Soge.dk API. Registry records change; always check the official source before acting on anything that matters.', 'lynbro-soge-lookup' ); ?>
			</p>
			<p class="lynbro-muted">
				<?php esc_html_e( 'This plugin is published by Lynbro and is not affiliated with, or endorsed by, the Danish Motor Register, the Central Business Register or any public authority.', 'lynbro-soge-lookup' ); ?>
			</p>
		</div>

		<div class="lynbro-section">
			<h2><?php esc_html_e( 'Privacy', 'lynbro-soge-lookup' ); ?></h2>
			<p class="desc">
				<?php esc_html_e( 'Lookups are proxied through your own site, so your API key never reaches a visitor\'s browser. The plugin stores counters, a log of failed calls and the cached answers — no visitor IP addresses in readable form, and no personal data of your visitors. The only thing ever sent to Lynbro is a feedback message you write and submit yourself.', 'lynbro-soge-lookup' ); ?>
			</p>
		</div>
		<?php
	}
}
