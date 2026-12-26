<?php
/**
 * REST API controller for Clariway.
 *
 * @package ClariwayAccessibilityAudit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Clariway_REST
 */
class Clariway_REST {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	const NAMESPACE = 'clariway/v1';

	/**
	 * Hook REST route registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register REST endpoints.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/targets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_targets' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 100,
						'minimum'           => 1,
						'maximum'           => 100,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quick-audit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_quick_audit' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/scans',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_scans' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_scan' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/scans/(?P<id>\d+)/results',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'store_page_results' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/scans/(?P<id>\d+)/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'complete_scan' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/findings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_findings' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/findings/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'update_finding' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * Permission callback: administrators only.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Return published site URLs available to audit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_targets( WP_REST_Request $request ) {
		$public_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $public_types['attachment'] );
		$post_types  = (array) apply_filters( 'clariway_scan_post_types', array_values( $public_types ) );
		$batch_limit = max( 1, absint( apply_filters( 'clariway_max_batch_urls', 250 ) ) );
		$page        = max( 1, absint( $request->get_param( 'page' ) ?? 1 ) );
		$targets     = array();

		if ( 1 === $page ) {
			$targets[] = array(
				'post_id' => 0,
				'title'   => __( 'Homepage', 'clariway-accessibility-audit' ) . ' — ' . get_bloginfo( 'name' ),
				'url'     => home_url( '/' ),
				'type'    => 'home',
			);
		}

		$home_url = trailingslashit( home_url( '/' ) );

		$query = new WP_Query(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => $batch_limit,
				'paged'          => $page,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => false,
			)
		);

		foreach ( $query->posts as $post ) {
			$permalink = get_permalink( $post );
			if ( ! $permalink || trailingslashit( $permalink ) === $home_url ) {
				continue;
			}
			$targets[] = array(
				'post_id' => (int) $post->ID,
				'title'   => wp_strip_all_tags( get_the_title( $post ) ),
				'url'     => $permalink,
				'type'    => $post->post_type,
			);
			if ( count( $targets ) >= $batch_limit ) {
				break;
			}
		}

		return rest_ensure_response(
			array(
				'targets'     => $targets,
				'batch_limit' => $batch_limit,
				'page'        => $page,
				'total_found' => (int) $query->found_posts,
				'has_more'    => $page < (int) $query->max_num_pages,
			)
		);
	}

	/**
	 * List recent scans.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_scans() {
		return rest_ensure_response(
			array(
				'scans'   => Clariway_DB::get_scans( 20 ),
				'summary' => Clariway_DB::get_summary(),
			)
		);
	}

	/**
	 * Start a new scan.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_scan( WP_REST_Request $request ) {
		$wcag_level  = sanitize_key( $request->get_param( 'wcag_level' ) ?? 'wcag22aa' );
		$viewport    = sanitize_key( $request->get_param( 'viewport' ) ?? 'desktop' );
		$total_pages = absint( $request->get_param( 'total_pages' ) ?? 0 );

		$allowed_levels = array( 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' );
		if ( ! in_array( $wcag_level, $allowed_levels, true ) ) {
			$wcag_level = 'wcag22aa';
		}

		if ( ! in_array( $viewport, array( 'desktop', 'mobile' ), true ) ) {
			$viewport = 'desktop';
		}

		// Targets are fetched page by page, so a scan may legitimately exceed 100 URLs.
		$total_pages = min( $total_pages, 100000 );

		$scan_id = Clariway_DB::create_scan(
			array(
				'wcag_level'  => $wcag_level,
				'viewport'    => $viewport,
				'total_pages' => $total_pages,
			)
		);

		if ( ! $scan_id ) {
			return new WP_Error( 'clariway_scan_create_failed', __( 'Could not create scan record.', 'clariway-accessibility-audit' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response(
			array(
				'scan_id' => $scan_id,
			)
		);
	}

	/**
	 * Store findings from one scanned page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function store_page_results( WP_REST_Request $request ) {
		$scan_id    = absint( $request['id'] );
		$post_id    = absint( $request->get_param( 'post_id' ) ?? 0 );
		$page_title = sanitize_text_field( $request->get_param( 'page_title' ) ?? '' );
		$page_url   = esc_url_raw( $request->get_param( 'page_url' ) ?? '' );
		$findings   = $request->get_param( 'findings' );

		if ( ! $scan_id || empty( $page_url ) ) {
			return new WP_Error( 'clariway_invalid_payload', __( 'Missing scan ID or page URL.', 'clariway-accessibility-audit' ), array( 'status' => 400 ) );
		}

		// Ensure URL belongs to the current WordPress site (same host).
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = wp_parse_url( $page_url, PHP_URL_HOST );
		if ( ! $site_host || ! $url_host || strtolower( $site_host ) !== strtolower( $url_host ) ) {
			return new WP_Error( 'clariway_invalid_origin', __( 'Only same-site URLs can be stored.', 'clariway-accessibility-audit' ), array( 'status' => 400 ) );
		}

		if ( ! is_array( $findings ) ) {
			$findings = array();
		}

		// Cap per-page findings to avoid accidental huge payloads.
		$findings = array_slice( $findings, 0, 500 );

		$counts = Clariway_DB::add_page_findings( $scan_id, $post_id, $page_title, $page_url, $findings );

		return rest_ensure_response(
			array(
				'saved'  => true,
				'counts' => $counts,
			)
		);
	}

	/**
	 * Mark a scan as completed or cancelled.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function complete_scan( WP_REST_Request $request ) {
		$scan_id = absint( $request['id'] );
		$status  = sanitize_key( $request->get_param( 'status' ) ?? 'completed' );
		$ok      = Clariway_DB::finish_scan( $scan_id, $status );

		return rest_ensure_response(
			array(
				'updated' => $ok,
				'summary' => Clariway_DB::get_summary(),
			)
		);
	}

	/**
	 * Fetch filtered findings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_findings( WP_REST_Request $request ) {
		$rows = Clariway_DB::get_findings(
			array(
				'scan_id'      => $request->get_param( 'scan_id' ),
				'impact'       => $request->get_param( 'impact' ),
				'finding_type' => $request->get_param( 'finding_type' ),
				'status'       => $request->get_param( 'status' ),
				'search'       => $request->get_param( 'search' ),
				'limit'        => $request->get_param( 'limit' ) ?? 100,
				'offset'       => $request->get_param( 'offset' ) ?? 0,
			)
		);

		return rest_ensure_response(
			array(
				'findings' => $rows,
			)
		);
	}

	/**
	 * Update status/note on a finding.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_finding( WP_REST_Request $request ) {
		$finding_id = absint( $request['id'] );
		$has_status = null !== $request->get_param( 'status' );
		$has_note   = null !== $request->get_param( 'reviewer_note' );
		$status     = $has_status ? sanitize_key( (string) $request->get_param( 'status' ) ) : null;
		$note       = $has_note ? sanitize_textarea_field( (string) $request->get_param( 'reviewer_note' ) ) : null;

		if ( ! $has_status && ! $has_note ) {
			return new WP_Error( 'clariway_nothing_to_update', __( 'Nothing to update.', 'clariway-accessibility-audit' ), array( 'status' => 400 ) );
		}

		if ( $has_status && ! in_array( $status, array( 'open', 'reviewed', 'fixed' ), true ) ) {
			return new WP_Error( 'clariway_invalid_status', __( 'Invalid finding status.', 'clariway-accessibility-audit' ), array( 'status' => 400 ) );
		}

		$updated = Clariway_DB::update_finding_status( $finding_id, $status, $note );

		return rest_ensure_response(
			array(
				'updated' => $updated,
			)
		);
	}

	/**
	 * Save a single-page front-end (admin bar) quick audit as a completed scan.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_quick_audit( WP_REST_Request $request ) {
		$post_id    = absint( $request->get_param( 'post_id' ) ?? 0 );
		$page_title = sanitize_text_field( (string) ( $request->get_param( 'page_title' ) ?? '' ) );
		$page_url   = esc_url_raw( (string) ( $request->get_param( 'page_url' ) ?? '' ) );
		$viewport   = sanitize_key( (string) ( $request->get_param( 'viewport' ) ?? 'desktop' ) );
		$findings   = $request->get_param( 'findings' );

		if ( empty( $page_url ) ) {
			return new WP_Error( 'clariway_invalid_payload', __( 'Missing page URL.', 'clariway-accessibility-audit' ), array( 'status' => 400 ) );
		}

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = wp_parse_url( $page_url, PHP_URL_HOST );
		if ( ! $site_host || ! $url_host || strtolower( $site_host ) !== strtolower( $url_host ) ) {
			return new WP_Error( 'clariway_invalid_origin', __( 'Only same-site URLs can be stored.', 'clariway-accessibility-audit' ), array( 'status' => 400 ) );
		}

		if ( ! in_array( $viewport, array( 'desktop', 'mobile' ), true ) ) {
			$viewport = 'desktop';
		}

		if ( ! is_array( $findings ) ) {
			$findings = array();
		}
		$findings = array_slice( $findings, 0, 500 );

		$scan_id = Clariway_DB::create_scan(
			array(
				'wcag_level'  => 'wcag22aa',
				'viewport'    => $viewport,
				'total_pages' => 1,
			)
		);

		if ( ! $scan_id ) {
			return new WP_Error( 'clariway_scan_create_failed', __( 'Could not create scan record.', 'clariway-accessibility-audit' ), array( 'status' => 500 ) );
		}

		$counts = Clariway_DB::add_page_findings( $scan_id, $post_id, $page_title, $page_url, $findings );
		Clariway_DB::finish_scan( $scan_id, 'completed' );

		return rest_ensure_response(
			array(
				'saved'        => true,
				'scan_id'      => $scan_id,
				'counts'       => $counts,
				'findings_url' => admin_url( 'admin.php?page=clariway-accessibility-audit-findings&scan_id=' . $scan_id ),
			)
		);
	}
}
