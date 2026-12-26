<?php
/**
 * Admin UI, CSV Export, Manual Checklist, and Front-End Admin-Bar Quick Audit.
 *
 * @package ClariwayAccessibilityAudit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Clariway_Admin
 */
class Clariway_Admin {

	/**
	 * Option key for manual EAA testing checklist.
	 *
	 * @var string
	 */
	const CHECKLIST_OPTION = 'clariway_manual_checklist';

	/**
	 * Hook admin menus, assets, handlers, and admin-bar quick audit.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_clariway_save_statement', array( __CLASS__, 'handle_save_statement' ) );
		add_action( 'admin_post_clariway_publish_statement', array( __CLASS__, 'handle_publish_statement' ) );
		add_action( 'admin_post_clariway_save_checklist', array( __CLASS__, 'handle_save_checklist' ) );
		add_action( 'admin_post_clariway_export_csv', array( __CLASS__, 'handle_export_csv' ) );
		add_action( 'admin_post_clariway_clear_scans', array( __CLASS__, 'handle_clear_scans' ) );
		add_action( 'admin_post_clariway_save_settings', array( __CLASS__, 'handle_save_settings' ) );

		// Admin-only front-end quick audit button (zero bytes for visitors).
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_button' ), 95 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_admin_assets' ) );
	}

	/**
	 * Return plugin settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'wcag_level'       => 'wcag22aa',
			'default_viewport' => 'desktop',
			'enable_admin_bar' => 1,
		);
		$saved = get_option( 'clariway_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$settings = wp_parse_args( $saved, $defaults );
		if ( ! in_array( $settings['default_viewport'], array( 'desktop', 'mobile' ), true ) ) {
			$settings['default_viewport'] = 'desktop';
		}
		$settings['enable_admin_bar'] = empty( $settings['enable_admin_bar'] ) ? 0 : 1;
		return $settings;
	}

	/**
	 * Register Clariway admin pages.
	 *
	 * @return void
	 */
	public static function register_menus() {
		add_menu_page(
			__( 'Clariway Accessibility Audit', 'clariway-accessibility-audit' ),
			__( 'Clariway Audit', 'clariway-accessibility-audit' ),
			'manage_options',
			'clariway-accessibility-audit',
			array( __CLASS__, 'render_dashboard_page' ),
			'dashicons-universal-access-alt',
			81
		);

		add_submenu_page(
			'clariway-accessibility-audit',
			__( 'Dashboard & Scanner', 'clariway-accessibility-audit' ),
			__( 'Dashboard & Scanner', 'clariway-accessibility-audit' ),
			'manage_options',
			'clariway-accessibility-audit',
			array( __CLASS__, 'render_dashboard_page' )
		);

		add_submenu_page(
			'clariway-accessibility-audit',
			__( 'Findings Explorer', 'clariway-accessibility-audit' ),
			__( 'Findings Explorer', 'clariway-accessibility-audit' ),
			'manage_options',
			'clariway-accessibility-audit-findings',
			array( __CLASS__, 'render_findings_page' )
		);

		add_submenu_page(
			'clariway-accessibility-audit',
			__( 'EAA Accessibility Statement', 'clariway-accessibility-audit' ),
			__( 'EAA Statement', 'clariway-accessibility-audit' ),
			'manage_options',
			'clariway-accessibility-audit-statement',
			array( __CLASS__, 'render_statement_page' )
		);

		add_submenu_page(
			'clariway-accessibility-audit',
			__( 'Manual EAA Checklist', 'clariway-accessibility-audit' ),
			__( 'Manual Checklist', 'clariway-accessibility-audit' ),
			'manage_options',
			'clariway-accessibility-audit-checklist',
			array( __CLASS__, 'render_checklist_page' )
		);
	}

	/**
	 * Enqueue admin CSS & JS only on Clariway screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, 'clariway-accessibility-audit' ) ) {
			return;
		}

		wp_enqueue_style(
			'clariway-admin',
			CLARIWAY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			CLARIWAY_VERSION
		);

		wp_enqueue_script(
			'clariway-admin-scanner',
			CLARIWAY_PLUGIN_URL . 'assets/js/admin-scanner.js',
			array(),
			CLARIWAY_VERSION,
			true
		);

		$parsed_home = wp_parse_url( home_url() );
		$site_origin = '';
		if ( ! empty( $parsed_home['scheme'] ) && ! empty( $parsed_home['host'] ) ) {
			$site_origin = $parsed_home['scheme'] . '://' . $parsed_home['host'];
			if ( ! empty( $parsed_home['port'] ) ) {
				$site_origin .= ':' . (int) $parsed_home['port'];
			}
		}

		wp_localize_script(
			'clariway-admin-scanner',
			'clariwayAdmin',
			array(
				'restUrl'    => esc_url_raw( rest_url( 'clariway/v1' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'axeUrl'     => esc_url_raw( CLARIWAY_PLUGIN_URL . 'assets/vendor/axe-core/axe.min.js' ),
				'siteOrigin' => esc_url_raw( $site_origin ),
				'batchLimit' => max( 1, absint( apply_filters( 'clariway_max_batch_urls', 100 ) ) ),
				'i18n'       => array(
					'loadingTargets'   => __( 'Loading published pages…', 'clariway-accessibility-audit' ),
					'noTargetsFound'   => __( 'No published pages found.', 'clariway-accessibility-audit' ),
					'noTargets'        => __( 'Select at least one page to scan.', 'clariway-accessibility-audit' ),
					'scanning'         => __( 'Scanning', 'clariway-accessibility-audit' ),
					'completed'        => __( 'Scan completed.', 'clariway-accessibility-audit' ),
					'cancelled'        => __( 'Scan cancelled.', 'clariway-accessibility-audit' ),
					'frameError'       => __( 'Could not access page iframe (check X-Frame-Options / security headers).', 'clariway-accessibility-audit' ),
					'saved'            => __( 'Status updated.', 'clariway-accessibility-audit' ),
					'pagesCount'       => __( 'page(s)', 'clariway-accessibility-audit' ),
					'invalidCustomUrl' => __( 'Enter a valid URL on this same site.', 'clariway-accessibility-audit' ),
					'duplicateUrl'     => __( 'This URL is already in the target list.', 'clariway-accessibility-audit' ),
					'limitReached'     => __( 'Maximum batch size reached (100 URLs per browser run for stability).', 'clariway-accessibility-audit' ),
					'copied'           => __( 'Copied!', 'clariway-accessibility-audit' ),
					'copySelector'     => __( 'Copy selector', 'clariway-accessibility-audit' ),
					'skippedNotice'    => __( 'Some pages could not be scanned in the background iframe (often due to X-Frame-Options or CSP headers). Open them directly and click "Audit A11y" in the admin bar:', 'clariway-accessibility-audit' ),
					'reloadResults'    => __( 'Refresh page to view saved results', 'clariway-accessibility-audit' ),
					'savingNote'       => __( 'Saving…', 'clariway-accessibility-audit' ),
					'noteSaved'        => __( 'Note saved.', 'clariway-accessibility-audit' ),
					'noteError'        => __( 'Could not save note:', 'clariway-accessibility-audit' ),
				),
			)
		);
	}

	/**
	 * Add "Audit A11y" button to front-end Admin Bar for admins only.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar object.
	 * @return void
	 */
	public static function add_admin_bar_button( $wp_admin_bar ) {
		if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get_settings();
		if ( empty( $settings['enable_admin_bar'] ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'clariway-quick-audit',
				'title' => '<span class="ab-icon dashicons dashicons-universal-access-alt" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Audit A11y', 'clariway-accessibility-audit' ) . '</span>',
				'href'  => '#clariway-audit',
				'meta'  => array(
					'title' => __( 'Run a local WCAG 2.2 accessibility audit on this page', 'clariway-accessibility-audit' ),
				),
			)
		);
	}

	/**
	 * Load front-end quick audit drawer ONLY for logged-in administrators.
	 * Zero assets are ever loaded for normal visitors.
	 *
	 * @return void
	 */
	public static function enqueue_frontend_admin_assets() {
		if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || ! is_admin_bar_showing() ) {
			return;
		}

		$settings = self::get_settings();
		if ( empty( $settings['enable_admin_bar'] ) ) {
			return;
		}

		wp_enqueue_style(
			'clariway-frontend-audit',
			CLARIWAY_PLUGIN_URL . 'assets/css/frontend-audit.css',
			array(),
			CLARIWAY_VERSION
		);

		wp_enqueue_script(
			'clariway-axe-core',
			CLARIWAY_PLUGIN_URL . 'assets/vendor/axe-core/axe.min.js',
			array(),
			CLARIWAY_AXE_VERSION,
			true
		);

		wp_enqueue_script(
			'clariway-frontend-audit',
			CLARIWAY_PLUGIN_URL . 'assets/js/frontend-audit.js',
			array( 'clariway-axe-core' ),
			CLARIWAY_VERSION,
			true
		);

		wp_localize_script(
			'clariway-frontend-audit',
			'clariwayFront',
			array(
				'restUrl'      => esc_url_raw( rest_url( 'clariway/v1/' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'postId'       => absint( get_queried_object_id() ),
				'dashboardUrl' => esc_url_raw( admin_url( 'admin.php?page=clariway-accessibility-audit' ) ),
				'findingsUrl'  => esc_url_raw( admin_url( 'admin.php?page=clariway-accessibility-audit-findings' ) ),
				'i18n'         => array(
					'title'             => __( 'Clariway — Page Audit (WCAG 2.2 AA)', 'clariway-accessibility-audit' ),
					'running'           => __( 'Running local axe-core audit…', 'clariway-accessibility-audit' ),
					'noIssues'          => __( 'No automated WCAG 2.2 AA violations detected on this page. Remember to also complete manual keyboard and screen-reader checks.', 'clariway-accessibility-audit' ),
					'violations'        => __( 'Violations', 'clariway-accessibility-audit' ),
					'needsReview'       => __( 'Needs Manual Review', 'clariway-accessibility-audit' ),
					'highlight'         => __( 'Highlight element', 'clariway-accessibility-audit' ),
					'close'             => __( 'Close', 'clariway-accessibility-audit' ),
					'rerun'             => __( 'Re-run', 'clariway-accessibility-audit' ),
					'saveReport'        => __( 'Save to report', 'clariway-accessibility-audit' ),
					'saving'            => __( 'Saving…', 'clariway-accessibility-audit' ),
					'saved'             => __( 'Saved to Findings Explorer.', 'clariway-accessibility-audit' ),
					'viewReport'        => __( 'Open report ↗', 'clariway-accessibility-audit' ),
					'saveError'         => __( 'Could not save scan results.', 'clariway-accessibility-audit' ),
					'guideLink'         => __( 'WCAG remediation guide ↗', 'clariway-accessibility-audit' ),
					'manualReviewTitle' => __( 'Items needing manual review', 'clariway-accessibility-audit' ),
					'honestNotice'      => __( 'Automated checks detect ~30–50% of WCAG criteria. Always pair with manual testing.', 'clariway-accessibility-audit' ),
				),
			)
		);
	}

	/**
	 * Render Dashboard & Local Scanner page.
	 *
	 * @return void
	 */
	public static function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$summary     = Clariway_DB::get_summary();
		$latest_scan = $summary['latest_scan'];
		$counts      = $summary['open_counts'];
		$scans       = Clariway_DB::get_scans( 10 );
		$settings    = self::get_settings();
		?>
		<div class="wrap clariway-wrap">
			<h1><?php esc_html_e( 'Clariway — Local WCAG 2.2 & EAA Accessibility Audit', 'clariway-accessibility-audit' ); ?></h1>
			<p class="clariway-subtitle">
				<?php esc_html_e( '100% local browser auditing using bundled axe-core. Zero external SaaS, zero tracking, zero fake accessibility overlays.', 'clariway-accessibility-audit' ); ?>
			</p>

			<div class="clariway-honest-box" role="note">
				<strong><?php esc_html_e( 'Honest compliance note:', 'clariway-accessibility-audit' ); ?></strong>
				<?php esc_html_e( 'No plugin can provide or guarantee 100% legal compliance with WCAG, the European Accessibility Act (EAA), RGAA, or the ADA. Automated checks catch roughly 30–50% of barriers; combine this scanner with the built-in Manual Checklist and fix issues directly in your theme or content.', 'clariway-accessibility-audit' ); ?>
			</div>

			<div class="clariway-kpis">
				<div class="clariway-kpi clariway-kpi--critical">
					<span class="clariway-kpi__value"><?php echo absint( $counts['critical'] ); ?></span>
					<span class="clariway-kpi__label"><?php esc_html_e( 'Critical (Open)', 'clariway-accessibility-audit' ); ?></span>
				</div>
				<div class="clariway-kpi clariway-kpi--serious">
					<span class="clariway-kpi__value"><?php echo absint( $counts['serious'] ); ?></span>
					<span class="clariway-kpi__label"><?php esc_html_e( 'Serious (Open)', 'clariway-accessibility-audit' ); ?></span>
				</div>
				<div class="clariway-kpi clariway-kpi--moderate">
					<span class="clariway-kpi__value"><?php echo absint( $counts['moderate'] ); ?></span>
					<span class="clariway-kpi__label"><?php esc_html_e( 'Moderate (Open)', 'clariway-accessibility-audit' ); ?></span>
				</div>
				<div class="clariway-kpi clariway-kpi--minor">
					<span class="clariway-kpi__value"><?php echo absint( $counts['minor'] ); ?></span>
					<span class="clariway-kpi__label"><?php esc_html_e( 'Minor (Open)', 'clariway-accessibility-audit' ); ?></span>
				</div>
			</div>

			<div class="clariway-card">
				<h2><?php esc_html_e( 'Run a Local Accessibility Audit', 'clariway-accessibility-audit' ); ?></h2>
				<p>
					<?php
					esc_html_e( 'Select published content below. All published URLs are loaded in pages of 100, so sites with more than 100 URLs can be scanned too. Keep this tab open while your browser audits each page locally.', 'clariway-accessibility-audit' );
					?>
				</p>

				<div class="clariway-controls">
					<label>
						<span><?php esc_html_e( 'Standard', 'clariway-accessibility-audit' ); ?></span>
						<select id="clariway-wcag-level">
							<option value="wcag22aa" selected><?php esc_html_e( 'WCAG 2.2 Level AA (EAA Recommended)', 'clariway-accessibility-audit' ); ?></option>
							<option value="wcag21aa"><?php esc_html_e( 'WCAG 2.1 Level AA', 'clariway-accessibility-audit' ); ?></option>
							<option value="wcag2aa"><?php esc_html_e( 'WCAG 2.0 Level AA', 'clariway-accessibility-audit' ); ?></option>
							<option value="wcag2a"><?php esc_html_e( 'WCAG 2.0 Level A', 'clariway-accessibility-audit' ); ?></option>
						</select>
					</label>

					<label>
						<span><?php esc_html_e( 'Viewport', 'clariway-accessibility-audit' ); ?></span>
						<select id="clariway-viewport">
							<option value="desktop" <?php selected( $settings['default_viewport'], 'desktop' ); ?>><?php esc_html_e( 'Desktop (1280px)', 'clariway-accessibility-audit' ); ?></option>
							<option value="mobile" <?php selected( $settings['default_viewport'], 'mobile' ); ?>><?php esc_html_e( 'Mobile (390px)', 'clariway-accessibility-audit' ); ?></option>
						</select>
					</label>

					<div class="clariway-control-buttons">
						<button type="button" id="clariway-start-scan" class="button button-primary">
							<?php esc_html_e( 'Start Local Audit', 'clariway-accessibility-audit' ); ?>
						</button>
						<button type="button" id="clariway-cancel-scan" class="button" disabled>
							<?php esc_html_e( 'Cancel', 'clariway-accessibility-audit' ); ?>
						</button>
					</div>
				</div>

				<div id="clariway-progress-wrap" class="clariway-progress-wrap" hidden aria-live="polite">
					<div class="clariway-progress-bar">
						<div id="clariway-progress-fill" class="clariway-progress-fill" style="width:0%"></div>
					</div>
					<p id="clariway-progress-text"></p>
				</div>

				<div id="clariway-scan-warnings" class="notice notice-warning" hidden aria-live="polite"></div>

				<div class="clariway-custom-url-row">
					<label for="clariway-custom-url"><?php esc_html_e( 'Add a custom URL on this site (e.g., Shop, Checkout, Archive):', 'clariway-accessibility-audit' ); ?></label>
					<div class="clariway-custom-url-inputs">
						<input type="url" id="clariway-custom-url" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/shop/' ) ); ?>">
						<button type="button" id="clariway-add-url" class="button button-secondary"><?php esc_html_e( 'Add URL', 'clariway-accessibility-audit' ); ?></button>
					</div>
				</div>

				<div class="clariway-targets-header">
					<label>
						<input type="checkbox" id="clariway-select-all" checked>
						<strong><?php esc_html_e( 'Select / deselect all targets', 'clariway-accessibility-audit' ); ?></strong>
					</label>
					<span id="clariway-targets-count"></span>
				</div>

				<div id="clariway-targets-list" class="clariway-targets-list">
					<p><?php esc_html_e( 'Loading published pages…', 'clariway-accessibility-audit' ); ?></p>
				</div>
			</div>

			<div class="clariway-card">
				<div class="clariway-card-head">
					<h2><?php esc_html_e( 'Recent Scans', 'clariway-accessibility-audit' ); ?></h2>
					<?php if ( ! empty( $scans ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-clariway-confirm="<?php echo esc_attr__( 'Delete all stored scan history and findings?', 'clariway-accessibility-audit' ); ?>">
							<input type="hidden" name="action" value="clariway_clear_scans">
							<?php wp_nonce_field( 'clariway_clear_scans', 'clariway_nonce' ); ?>
							<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Clear Scan History', 'clariway-accessibility-audit' ); ?></button>
						</form>
					<?php endif; ?>
				</div>

				<?php if ( empty( $scans ) ) : ?>
					<p><?php esc_html_e( 'No scans yet. Click "Start Local Audit" above to run your first WCAG 2.2 audit.', 'clariway-accessibility-audit' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Scan #', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Date (UTC)', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Standard', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Viewport', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Pages', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Violations', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Manual Review', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Status', 'clariway-accessibility-audit' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'clariway-accessibility-audit' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $scans as $scan ) : ?>
								<tr>
									<td>#<?php echo absint( $scan['id'] ); ?></td>
									<td><?php echo esc_html( $scan['created_at'] ); ?></td>
									<td><?php echo esc_html( strtoupper( $scan['wcag_level'] ) ); ?></td>
									<td><?php echo esc_html( ucfirst( $scan['viewport'] ) ); ?></td>
									<td><?php echo absint( $scan['scanned_pages'] ) . ' / ' . absint( $scan['total_pages'] ); ?></td>
									<td><strong><?php echo absint( $scan['violations_count'] ); ?></strong></td>
									<td><?php echo absint( $scan['incomplete_count'] ); ?></td>
									<td><?php echo esc_html( ucfirst( $scan['status'] ) ); ?></td>
									<td>
										<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=clariway-accessibility-audit-findings&scan_id=' . absint( $scan['id'] ) ) ); ?>">
											<?php esc_html_e( 'View Findings', 'clariway-accessibility-audit' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $latest_scan ) ) : ?>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=clariway-accessibility-audit-statement' ) ); ?>">
						<?php esc_html_e( 'Next step: Generate your EAA Accessibility Statement →', 'clariway-accessibility-audit' ); ?>
					</a>
				</p>
			<?php endif; ?>

			<div class="clariway-card clariway-settings-card">
				<h2><?php esc_html_e( 'Audit Settings', 'clariway-accessibility-audit' ); ?></h2>
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['settings-updated'] ) ) :
					?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'clariway-accessibility-audit' ); ?></p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="clariway_save_settings">
					<?php wp_nonce_field( 'clariway_save_settings', 'clariway_nonce' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="clariway-default-viewport"><?php esc_html_e( 'Default scanner viewport', 'clariway-accessibility-audit' ); ?></label></th>
							<td>
								<select id="clariway-default-viewport" name="default_viewport">
									<option value="desktop" <?php selected( $settings['default_viewport'], 'desktop' ); ?>><?php esc_html_e( 'Desktop (1280px)', 'clariway-accessibility-audit' ); ?></option>
									<option value="mobile" <?php selected( $settings['default_viewport'], 'mobile' ); ?>><?php esc_html_e( 'Mobile (390px)', 'clariway-accessibility-audit' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Front-end admin bar audit', 'clariway-accessibility-audit' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="enable_admin_bar" value="1" <?php checked( ! empty( $settings['enable_admin_bar'] ) ); ?>>
									<?php esc_html_e( 'Show the "Audit A11y" quick audit button in the admin bar on the front end (administrators only).', 'clariway-accessibility-audit' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Settings', 'clariway-accessibility-audit' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Findings Explorer page.
	 *
	 * @return void
	 */
	public static function render_findings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter query args.
		$scan_id = isset( $_GET['scan_id'] ) ? absint( $_GET['scan_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$impact = isset( $_GET['impact'] ) ? sanitize_key( wp_unslash( $_GET['impact'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$scans = Clariway_DB::get_scans( 20 );
		if ( 0 === $scan_id && ! empty( $scans[0]['id'] ) ) {
			$scan_id = (int) $scans[0]['id'];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page = 100;

		$filter_args = array(
			'scan_id' => $scan_id,
			'impact'  => $impact,
			'status'  => $status,
			'search'  => $search,
		);

		$total_findings = $scan_id ? Clariway_DB::count_findings( $filter_args ) : 0;
		$total_pages    = max( 1, (int) ceil( $total_findings / $per_page ) );
		if ( $paged > $total_pages ) {
			$paged = $total_pages;
		}

		$findings = $scan_id
			? Clariway_DB::get_findings(
				array_merge(
					$filter_args,
					array(
						'limit'  => $per_page,
						'offset' => ( $paged - 1 ) * $per_page,
					)
				)
			)
			: array();

		$pagination_base = array(
			'page'    => 'clariway-accessibility-audit-findings',
			'scan_id' => $scan_id,
		);
		if ( '' !== $impact ) {
			$pagination_base['impact'] = $impact;
		}
		if ( '' !== $status ) {
			$pagination_base['status'] = $status;
		}
		if ( '' !== $search ) {
			$pagination_base['s'] = $search;
		}

		$export_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=clariway_export_csv&scan_id=' . absint( $scan_id ) ),
			'clariway_export_csv'
		);
		?>
		<div class="wrap clariway-wrap">
			<div class="clariway-card-head">
				<h1><?php esc_html_e( 'Findings Explorer', 'clariway-accessibility-audit' ); ?></h1>
				<?php if ( $scan_id ) : ?>
					<div>
						<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Export CSV Report', 'clariway-accessibility-audit' ); ?>
						</a>
						<button type="button" class="button clariway-print-btn">
							<?php esc_html_e( 'Print / Save PDF', 'clariway-accessibility-audit' ); ?>
						</button>
					</div>
				<?php endif; ?>
			</div>

			<form method="get" class="clariway-filters">
				<input type="hidden" name="page" value="clariway-accessibility-audit-findings">

				<select name="scan_id" aria-label="<?php esc_attr_e( 'Select scan', 'clariway-accessibility-audit' ); ?>">
					<?php foreach ( $scans as $s ) : ?>
						<option value="<?php echo absint( $s['id'] ); ?>" <?php selected( $scan_id, (int) $s['id'] ); ?>>
							<?php
							printf(
								/* translators: 1: Scan ID, 2: UTC Date */
								esc_html__( 'Scan #%1$d (%2$s)', 'clariway-accessibility-audit' ),
								absint( $s['id'] ),
								esc_html( $s['created_at'] )
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>

				<select name="impact" aria-label="<?php esc_attr_e( 'Filter by severity', 'clariway-accessibility-audit' ); ?>">
					<option value=""><?php esc_html_e( 'All Severities', 'clariway-accessibility-audit' ); ?></option>
					<option value="critical" <?php selected( $impact, 'critical' ); ?>><?php esc_html_e( 'Critical', 'clariway-accessibility-audit' ); ?></option>
					<option value="serious" <?php selected( $impact, 'serious' ); ?>><?php esc_html_e( 'Serious', 'clariway-accessibility-audit' ); ?></option>
					<option value="moderate" <?php selected( $impact, 'moderate' ); ?>><?php esc_html_e( 'Moderate', 'clariway-accessibility-audit' ); ?></option>
					<option value="minor" <?php selected( $impact, 'minor' ); ?>><?php esc_html_e( 'Minor', 'clariway-accessibility-audit' ); ?></option>
				</select>

				<select name="status" aria-label="<?php esc_attr_e( 'Filter by status', 'clariway-accessibility-audit' ); ?>">
					<option value=""><?php esc_html_e( 'All Statuses', 'clariway-accessibility-audit' ); ?></option>
					<option value="open" <?php selected( $status, 'open' ); ?>><?php esc_html_e( 'Open', 'clariway-accessibility-audit' ); ?></option>
					<option value="reviewed" <?php selected( $status, 'reviewed' ); ?>><?php esc_html_e( 'Reviewed', 'clariway-accessibility-audit' ); ?></option>
					<option value="fixed" <?php selected( $status, 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'clariway-accessibility-audit' ); ?></option>
				</select>

				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search rule, page, selector…', 'clariway-accessibility-audit' ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'clariway-accessibility-audit' ); ?></button>
			</form>

			<?php if ( $total_findings > 0 ) : ?>
				<div class="clariway-results-summary" role="status">
					<?php
					$first = ( ( $paged - 1 ) * $per_page ) + 1;
					$last  = min( $total_findings, $paged * $per_page );
					printf(
						/* translators: 1: first row number, 2: last row number, 3: total matching findings */
						esc_html__( 'Showing findings %1$s–%2$s of %3$s matching your filters.', 'clariway-accessibility-audit' ),
						esc_html( number_format_i18n( $first ) ),
						esc_html( number_format_i18n( $last ) ),
						esc_html( number_format_i18n( $total_findings ) )
					);
					if ( $total_pages > 1 ) {
						echo ' ';
						printf(
							/* translators: 1: current page, 2: total pages, 3: rows per page */
							esc_html__( 'Results are paginated: page %1$s of %2$s (%3$s per page). Use the pagination links below to see the rest.', 'clariway-accessibility-audit' ),
							esc_html( number_format_i18n( $paged ) ),
							esc_html( number_format_i18n( $total_pages ) ),
							esc_html( number_format_i18n( $per_page ) )
						);
					}
					?>
				</div>
			<?php endif; ?>

			<?php if ( empty( $findings ) ) : ?>
				<div class="clariway-card">
					<p><?php esc_html_e( 'No findings match your current filters.', 'clariway-accessibility-audit' ); ?></p>
				</div>
			<?php else : ?>
				<table class="widefat striped clariway-findings-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Severity', 'clariway-accessibility-audit' ); ?></th>
							<th><?php esc_html_e( 'Issue & Guidance', 'clariway-accessibility-audit' ); ?></th>
							<th><?php esc_html_e( 'Page', 'clariway-accessibility-audit' ); ?></th>
							<th><?php esc_html_e( 'Selector & HTML', 'clariway-accessibility-audit' ); ?></th>
							<th><?php esc_html_e( 'Status', 'clariway-accessibility-audit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $findings as $f ) : ?>
							<tr>
								<td>
									<span class="clariway-badge clariway-badge--<?php echo esc_attr( $f['impact'] ); ?>">
										<?php echo esc_html( ucfirst( $f['impact'] ) ); ?>
									</span>
									<?php if ( 'incomplete' === $f['finding_type'] ) : ?>
										<div class="clariway-subtag"><?php esc_html_e( 'Manual check', 'clariway-accessibility-audit' ); ?></div>
									<?php endif; ?>
								</td>
								<td>
									<strong><?php echo esc_html( $f['help_text'] ); ?></strong>
									<div class="clariway-meta">
										<code><?php echo esc_html( $f['rule_id'] ); ?></code>
										<?php if ( ! empty( $f['wcag_tags'] ) ) : ?>
											· <?php echo esc_html( $f['wcag_tags'] ); ?>
										<?php endif; ?>
									</div>
									<?php if ( ! empty( $f['failure_summary'] ) ) : ?>
										<p class="clariway-summary"><?php echo esc_html( $f['failure_summary'] ); ?></p>
									<?php endif; ?>
									<?php if ( ! empty( $f['help_url'] ) ) : ?>
										<a href="<?php echo esc_url( $f['help_url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'WCAG remediation guide ↗', 'clariway-accessibility-audit' ); ?>
										</a>
									<?php endif; ?>
								</td>
								<td>
									<a href="<?php echo esc_url( $f['page_url'] ); ?>" target="_blank" rel="noopener noreferrer">
										<?php echo esc_html( $f['page_title'] ? $f['page_title'] : $f['page_url'] ); ?>
									</a>
								</td>
								<td>
									<div class="clariway-selector-row">
										<code class="clariway-code"><?php echo esc_html( $f['selector'] ); ?></code>
										<?php if ( ! empty( $f['selector'] ) ) : ?>
											<button type="button" class="button button-small clariway-copy-btn" data-copy="<?php echo esc_attr( $f['selector'] ); ?>">
												<?php esc_html_e( 'Copy selector', 'clariway-accessibility-audit' ); ?>
											</button>
										<?php endif; ?>
									</div>
									<?php if ( ! empty( $f['html_snippet'] ) ) : ?>
										<pre class="clariway-snippet"><?php echo esc_html( $f['html_snippet'] ); ?></pre>
									<?php endif; ?>
								</td>
								<td>
									<select class="clariway-status-select" data-finding-id="<?php echo absint( $f['id'] ); ?>" aria-label="<?php esc_attr_e( 'Finding status', 'clariway-accessibility-audit' ); ?>">
										<option value="open" <?php selected( $f['status'], 'open' ); ?>><?php esc_html_e( 'Open', 'clariway-accessibility-audit' ); ?></option>
										<option value="reviewed" <?php selected( $f['status'], 'reviewed' ); ?>><?php esc_html_e( 'Reviewed', 'clariway-accessibility-audit' ); ?></option>
										<option value="fixed" <?php selected( $f['status'], 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'clariway-accessibility-audit' ); ?></option>
									</select>
									<div class="clariway-note-box">
										<textarea class="clariway-note-input" rows="2" data-finding-id="<?php echo absint( $f['id'] ); ?>" placeholder="<?php esc_attr_e( 'Reviewer note…', 'clariway-accessibility-audit' ); ?>" aria-label="<?php esc_attr_e( 'Reviewer note', 'clariway-accessibility-audit' ); ?>"><?php echo esc_textarea( $f['reviewer_note'] ?? '' ); ?></textarea>
										<button type="button" class="button button-small clariway-save-note-btn" data-finding-id="<?php echo absint( $f['id'] ); ?>">
											<?php esc_html_e( 'Save note', 'clariway-accessibility-audit' ); ?>
										</button>
									</div>
									<div class="clariway-note">
										<label class="clariway-note__label" for="clariway-note-<?php echo absint( $f['id'] ); ?>"><?php esc_html_e( 'Reviewer note', 'clariway-accessibility-audit' ); ?></label>
										<textarea id="clariway-note-<?php echo absint( $f['id'] ); ?>" class="clariway-note__input" rows="2" maxlength="2000" data-finding-id="<?php echo absint( $f['id'] ); ?>"><?php echo esc_textarea( isset( $f['reviewer_note'] ) ? $f['reviewer_note'] : '' ); ?></textarea>
										<button type="button" class="button button-small clariway-note__save" data-finding-id="<?php echo absint( $f['id'] ); ?>"><?php esc_html_e( 'Save note', 'clariway-accessibility-audit' ); ?></button>
										<span class="clariway-note__status" role="status" aria-live="polite"></span>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $total_pages > 1 ) : ?>
					<nav class="clariway-pagination tablenav" aria-label="<?php esc_attr_e( 'Findings pagination', 'clariway-accessibility-audit' ); ?>">
						<div class="tablenav-pages">
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'      => add_query_arg( $pagination_base, admin_url( 'admin.php' ) ) . '&paged=%#%',
										'format'    => '',
										'current'   => $paged,
										'total'     => $total_pages,
										'prev_text' => __( '&laquo; Previous', 'clariway-accessibility-audit' ),
										'next_text' => __( 'Next &raquo;', 'clariway-accessibility-audit' ),
									)
								)
							);
							?>
						</div>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render EAA Accessibility Statement generator page.
	 *
	 * @return void
	 */
	public static function render_statement_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s       = Clariway_Statement::get_settings();
		$page_id = absint( $s['statement_page_id'] );
		$page_url = ( $page_id && get_post( $page_id ) && 'trash' !== get_post_status( $page_id ) ) ? get_permalink( $page_id ) : '';
		?>
		<div class="wrap clariway-wrap">
			<h1><?php esc_html_e( 'EAA / WCAG 2.2 Accessibility Statement Generator', 'clariway-accessibility-audit' ); ?></h1>
			<p class="clariway-subtitle">
				<?php esc_html_e( 'Assist your site with a clear, transparent Accessibility Statement template aligned with the European Accessibility Act (EU Directive 2019/882) and WCAG 2.2 Level AA. Embed anywhere using shortcode [clariway_statement].', 'clariway-accessibility-audit' ); ?>
			</p>

			<div class="clariway-honest-box" role="note">
				<strong><?php esc_html_e( 'Legal notice:', 'clariway-accessibility-audit' ); ?></strong>
				<?php esc_html_e( 'No plugin can provide or guarantee 100% legal compliance. This generator provides a self-assessment template to assist your team and does not constitute legal advice. Website operators remain responsible for verifying applicable national EAA, RGAA, or ADA requirements.', 'clariway-accessibility-audit' ); ?>
			</div>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['updated'] ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Accessibility Statement settings saved.', 'clariway-accessibility-audit' ); ?></p></div>
			<?php endif; ?>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['published'] ) && $page_url ) :
				?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php esc_html_e( 'Accessibility Statement page published!', 'clariway-accessibility-audit' ); ?>
						<a href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page ↗', 'clariway-accessibility-audit' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<div class="clariway-grid-2">
				<div class="clariway-card">
					<h2><?php esc_html_e( 'Statement Configuration', 'clariway-accessibility-audit' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="clariway_save_statement">
						<?php wp_nonce_field( 'clariway_save_statement', 'clariway_nonce' ); ?>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="la-lang"><?php esc_html_e( 'Statement Language', 'clariway-accessibility-audit' ); ?></label></th>
								<td>
									<select id="la-lang" name="language">
										<option value="en" <?php selected( $s['language'], 'en' ); ?>>English</option>
										<option value="fr" <?php selected( $s['language'], 'fr' ); ?>>Français</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="la-org"><?php esc_html_e( 'Organization / Site Owner', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-org" type="text" name="organization_name" class="regular-text" value="<?php echo esc_attr( $s['organization_name'] ); ?>" required></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-url"><?php esc_html_e( 'Website URL', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-url" type="url" name="website_url" class="regular-text" value="<?php echo esc_attr( $s['website_url'] ); ?>" required></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-std"><?php esc_html_e( 'Target Standard', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-std" type="text" name="standard" class="regular-text" value="<?php echo esc_attr( $s['standard'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-status"><?php esc_html_e( 'Conformance Status', 'clariway-accessibility-audit' ); ?></label></th>
								<td>
									<select id="la-status" name="conformance_status">
										<option value="fully" <?php selected( $s['conformance_status'], 'fully' ); ?>><?php esc_html_e( 'Fully conformant', 'clariway-accessibility-audit' ); ?></option>
										<option value="partially" <?php selected( $s['conformance_status'], 'partially' ); ?>><?php esc_html_e( 'Partially conformant (recommended during remediation)', 'clariway-accessibility-audit' ); ?></option>
										<option value="non" <?php selected( $s['conformance_status'], 'non' ); ?>><?php esc_html_e( 'Non-conformant', 'clariway-accessibility-audit' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="la-email"><?php esc_html_e( 'Contact Email', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-email" type="email" name="contact_email" class="regular-text" value="<?php echo esc_attr( $s['contact_email'] ); ?>" required></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-phone"><?php esc_html_e( 'Contact Phone (optional)', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-phone" type="text" name="contact_phone" class="regular-text" value="<?php echo esc_attr( $s['contact_phone'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-resp"><?php esc_html_e( 'Typical Response Time', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-resp" type="text" name="response_time" class="regular-text" value="<?php echo esc_attr( $s['response_time'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-lim"><?php esc_html_e( 'Known Limitations (optional notes)', 'clariway-accessibility-audit' ); ?></label></th>
								<td><textarea id="la-lim" name="known_limitations" rows="3" class="large-text"><?php echo esc_textarea( $s['known_limitations'] ); ?></textarea></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Auto-list Open Scan Issues', 'clariway-accessibility-audit' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="include_scan_issues" value="1" <?php checked( ! empty( $s['include_scan_issues'] ) ); ?>>
										<?php esc_html_e( 'Automatically include top open findings from your latest local scan in Known Limitations.', 'clariway-accessibility-audit' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="la-enf"><?php esc_html_e( 'National Enforcement Body (optional)', 'clariway-accessibility-audit' ); ?></label></th>
								<td><textarea id="la-enf" name="enforcement_body" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'e.g., Défenseur des droits / national EAA authority link', 'clariway-accessibility-audit' ); ?>"><?php echo esc_textarea( $s['enforcement_body'] ); ?></textarea></td>
							</tr>
							<tr>
								<th scope="row"><label for="la-date"><?php esc_html_e( 'Last Review Date', 'clariway-accessibility-audit' ); ?></label></th>
								<td><input id="la-date" type="date" name="last_reviewed" value="<?php echo esc_attr( $s['last_reviewed'] ); ?>"></td>
							</tr>
						</table>

						<?php submit_button( __( 'Save Statement Settings', 'clariway-accessibility-audit' ) ); ?>
					</form>

					<hr>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="clariway_publish_statement">
						<?php wp_nonce_field( 'clariway_publish_statement', 'clariway_nonce' ); ?>
						<button type="submit" class="button button-secondary">
							<?php echo $page_url ? esc_html__( 'Update Published Statement Page', 'clariway-accessibility-audit' ) : esc_html__( 'Create & Publish Accessibility Statement Page', 'clariway-accessibility-audit' ); ?>
						</button>
						<?php if ( $page_url ) : ?>
							<a class="button button-link" href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Open published page ↗', 'clariway-accessibility-audit' ); ?>
							</a>
						<?php endif; ?>
					</form>
				</div>

				<div class="clariway-card">
					<h2><?php esc_html_e( 'Live Preview', 'clariway-accessibility-audit' ); ?></h2>
					<p><code>[clariway_statement]</code></p>
					<div class="clariway-preview">
						<?php echo wp_kses_post( Clariway_Statement::render_shortcode() ); ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Manual EAA testing items (criteria automated tools cannot fully verify).
	 *
	 * @return array
	 */
	public static function get_manual_checklist_items() {
		return array(
			'keyboard_nav'       => array(
				'wcag'  => 'WCAG 2.1.1 / 2.1.2 (A)',
				'title' => __( 'Full keyboard-only navigation (Tab / Shift+Tab / Enter / Esc)', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Verify every menu, dropdown, modal, cart drawer, and form can be operated without a mouse and has no keyboard trap.', 'clariway-accessibility-audit' ),
			),
			'focus_visible'      => array(
				'wcag'  => 'WCAG 2.4.7 / 2.4.11 (AA)',
				'title' => __( 'Visible focus indicator not hidden behind sticky headers', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Check that the currently focused link or button is clearly visible and never completely covered by a sticky bar or cookie banner.', 'clariway-accessibility-audit' ),
			),
			'screen_reader'      => array(
				'wcag'  => 'WCAG 1.3.1 / 4.1.2 (A)',
				'title' => __( 'Screen reader walkthrough (NVDA / VoiceOver)', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Listen to key templates (Homepage, Navigation, Contact/Checkout form) to confirm meaningful headings, landmarks, and announcements.', 'clariway-accessibility-audit' ),
			),
			'meaningful_alt'     => array(
				'wcag'  => 'WCAG 1.1.1 (A)',
				'title' => __( 'Meaningful alt text (not just non-empty)', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Automated tools only detect missing alt attributes. Confirm informative images describe their purpose and decorative images use alt="".', 'clariway-accessibility-audit' ),
			),
			'reflow_zoom'        => array(
				'wcag'  => 'WCAG 1.4.4 / 1.4.10 (AA)',
				'title' => __( '200% text resize & 400% zoom reflow without horizontal scrolling', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Zoom the browser to 200% and 400% at 1280px width; ensure no overlapping text or clipped buttons.', 'clariway-accessibility-audit' ),
			),
			'captions_media'     => array(
				'wcag'  => 'WCAG 1.2.2 / 1.2.3 (A/AA)',
				'title' => __( 'Captions and transcripts for audio & video', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Confirm embedded videos have accurate synchronized captions and audio content has text transcripts.', 'clariway-accessibility-audit' ),
			),
			'error_recovery'     => array(
				'wcag'  => 'WCAG 3.3.1 / 3.3.3 (A/AA)',
				'title' => __( 'Clear form error identification & recovery', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Submit forms with empty or invalid fields and confirm clear text instructions explain how to fix each error.', 'clariway-accessibility-audit' ),
			),
			'target_size'        => array(
				'wcag'  => 'WCAG 2.5.8 (AA — 2.2 New)',
				'title' => __( 'Minimum 24×24px interactive target spacing', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Check mobile icon buttons, pagination links, and close icons to ensure comfortable tap targets.', 'clariway-accessibility-audit' ),
			),
			'accessible_auth'    => array(
				'wcag'  => 'WCAG 3.3.8 (AA — 2.2 New)',
				'title' => __( 'Accessible authentication (no paste-blocking or cognitive-only puzzles)', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Ensure password managers and copy-paste work on login/checkout forms.', 'clariway-accessibility-audit' ),
			),
			'statement_linked'   => array(
				'wcag'  => 'EAA Directive 2019/882',
				'title' => __( 'Accessibility Statement published and linked in site footer', 'clariway-accessibility-audit' ),
				'desc'  => __( 'Publish your statement via Clariway → EAA Statement and add a visible footer link.', 'clariway-accessibility-audit' ),
			),
		);
	}

	/**
	 * Render Manual Checklist page.
	 *
	 * @return void
	 */
	public static function render_checklist_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$items = self::get_manual_checklist_items();
		$saved = get_option( self::CHECKLIST_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$completed = 0;
		foreach ( $items as $key => $meta ) {
			if ( ! empty( $saved[ $key ] ) ) {
				++$completed;
			}
		}
		?>
		<div class="wrap clariway-wrap">
			<h1><?php esc_html_e( 'Manual WCAG 2.2 & EAA Verification Checklist', 'clariway-accessibility-audit' ); ?></h1>
			<p class="clariway-subtitle">
				<?php
				printf(
					/* translators: 1: completed count, 2: total count */
					esc_html__( 'Progress: %1$d / %2$d manual checks verified. Complete these alongside automated scans for a genuine accessibility audit.', 'clariway-accessibility-audit' ),
					absint( $completed ),
					absint( count( $items ) )
				);
				?>
			</p>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['updated'] ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Manual checklist progress saved.', 'clariway-accessibility-audit' ); ?></p></div>
			<?php endif; ?>

			<div class="clariway-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="clariway_save_checklist">
					<?php wp_nonce_field( 'clariway_save_checklist', 'clariway_nonce' ); ?>

					<ul class="clariway-checklist">
						<?php foreach ( $items as $key => $item ) : ?>
							<li class="clariway-checklist__item">
								<label>
									<input type="checkbox" name="checks[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $saved[ $key ] ) ); ?>>
									<span>
										<strong><?php echo esc_html( $item['title'] ); ?></strong>
										<span class="clariway-wcag-pill"><?php echo esc_html( $item['wcag'] ); ?></span>
										<br>
										<span class="description"><?php echo esc_html( $item['desc'] ); ?></span>
									</span>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>

					<?php submit_button( __( 'Save Checklist Progress', 'clariway-accessibility-audit' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Save EAA statement settings handler.
	 *
	 * @return void
	 */
	public static function handle_save_statement() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'clariway-accessibility-audit' ) );
		}
		check_admin_referer( 'clariway_save_statement', 'clariway_nonce' );

		Clariway_Statement::save_settings( wp_unslash( $_POST ) );
		wp_safe_redirect( admin_url( 'admin.php?page=clariway-accessibility-audit-statement&updated=1' ) );
		exit;
	}

	/**
	 * Publish EAA statement page handler.
	 *
	 * @return void
	 */
	public static function handle_publish_statement() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'clariway-accessibility-audit' ) );
		}
		check_admin_referer( 'clariway_publish_statement', 'clariway_nonce' );

		Clariway_Statement::publish_statement_page();
		wp_safe_redirect( admin_url( 'admin.php?page=clariway-accessibility-audit-statement&published=1' ) );
		exit;
	}

	/**
	 * Save manual checklist handler.
	 *
	 * @return void
	 */
	public static function handle_save_checklist() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'clariway-accessibility-audit' ) );
		}
		check_admin_referer( 'clariway_save_checklist', 'clariway_nonce' );

		$items = self::get_manual_checklist_items();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized key-by-key against allowlist below.
		$raw   = isset( $_POST['checks'] ) && is_array( $_POST['checks'] ) ? wp_unslash( $_POST['checks'] ) : array();
		$clean = array();

		foreach ( array_keys( $items ) as $key ) {
			$clean[ $key ] = ! empty( $raw[ $key ] ) ? 1 : 0;
		}

		update_option( self::CHECKLIST_OPTION, $clean );
		wp_safe_redirect( admin_url( 'admin.php?page=clariway-accessibility-audit-checklist&updated=1' ) );
		exit;
	}

	/**
	 * Clear scan history handler.
	 *
	 * @return void
	 */
	public static function handle_clear_scans() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'clariway-accessibility-audit' ) );
		}
		check_admin_referer( 'clariway_clear_scans', 'clariway_nonce' );

		Clariway_DB::clear_all();
		wp_safe_redirect( admin_url( 'admin.php?page=clariway-accessibility-audit' ) );
		exit;
	}

	/**
	 * Neutralize spreadsheet formula injection characters in CSV cells.
	 *
	 * @param string $value Raw cell value.
	 * @return string
	 */
	private static function safe_csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Save audit settings handler.
	 *
	 * @return void
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'clariway-accessibility-audit' ) );
		}
		check_admin_referer( 'clariway_save_settings', 'clariway_nonce' );

		$settings = self::get_settings();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above with check_admin_referer().
		$viewport = isset( $_POST['default_viewport'] ) ? sanitize_key( wp_unslash( $_POST['default_viewport'] ) ) : 'desktop';
		$settings['default_viewport'] = in_array( $viewport, array( 'desktop', 'mobile' ), true ) ? $viewport : 'desktop';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above with check_admin_referer().
		$settings['enable_admin_bar'] = empty( $_POST['enable_admin_bar'] ) ? 0 : 1;

		update_option( 'clariway_settings', $settings );
		wp_safe_redirect( admin_url( 'admin.php?page=clariway-accessibility-audit&settings-updated=1' ) );
		exit;
	}

	/**
	 * Export findings as RFC-4180 CSV.
	 *
	 * @return void
	 */
	public static function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'clariway-accessibility-audit' ) );
		}
		check_admin_referer( 'clariway_export_csv' );

		$scan_id  = isset( $_GET['scan_id'] ) ? absint( $_GET['scan_id'] ) : 0;
		$filename = 'clariway-audit-scan-' . $scan_id . '-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$output = fopen( 'php://output', 'w' );
		if ( ! $output ) {
			exit;
		}

		// UTF-8 BOM ensures Excel opens European/French characters cleanly.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( $output, "\xEF\xBB\xBF" );

		fputcsv(
			$output,
			array( 'Severity', 'Type', 'Rule ID', 'WCAG Tags', 'Issue', 'Failure Summary', 'Page Title', 'Page URL', 'CSS Selector', 'Status', 'Reviewer Note', 'Guide URL' )
		);

		$offset     = 0;
		$chunk_size = 500;
		$max_rows   = 10000;

		while ( $offset < $max_rows ) {
			$chunk = Clariway_DB::get_findings(
				array(
					'scan_id' => $scan_id,
					'limit'   => $chunk_size,
					'offset'  => $offset,
				)
			);
			if ( empty( $chunk ) ) {
				break;
			}
			foreach ( $chunk as $f ) {
				fputcsv(
					$output,
					array(
						self::safe_csv_cell( $f['impact'] ),
						self::safe_csv_cell( $f['finding_type'] ),
						self::safe_csv_cell( $f['rule_id'] ),
						self::safe_csv_cell( $f['wcag_tags'] ),
						self::safe_csv_cell( $f['help_text'] ),
						self::safe_csv_cell( $f['failure_summary'] ),
						self::safe_csv_cell( $f['page_title'] ),
						self::safe_csv_cell( $f['page_url'] ),
						self::safe_csv_cell( $f['selector'] ),
						self::safe_csv_cell( $f['status'] ),
						self::safe_csv_cell( $f['reviewer_note'] ?? '' ),
						self::safe_csv_cell( $f['help_url'] ),
					)
				);
			}
			if ( count( $chunk ) < $chunk_size ) {
				break;
			}
			$offset += $chunk_size;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $output );
		exit;
	}
}
