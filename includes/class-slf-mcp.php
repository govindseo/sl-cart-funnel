<?php
/**
 * AI tools: a built-in MCP server (Model Context Protocol) plus WordPress Abilities.
 *
 * Lets Claude or any MCP client list and build funnels, read reports, leads and
 * abandoned carts. Off by default. Only users who can manage WooCommerce can use it
 * (sign in with a WordPress Application Password).
 *
 * Endpoint: /wp-json/sl-cart-funnel/v1/mcp (JSON-RPC 2.0, MCP streamable HTTP, JSON responses).
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * MCP + Abilities.
 */
class SLCF_MCP {

	const PROTOCOL = '2025-06-18';

	/**
	 * Init.
	 */
	public static function init() {
		if ( ! SLCF_Helper::module( 'mcp' ) ) {
			return;
		}
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'ability_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
	}

	/**
	 * Endpoint URL.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( 'sl-cart-funnel/v1/mcp' );
	}

	/**
	 * Can the current user use the tools?
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Load admin helpers used by some tools.
	 */
	private static function load_admin() {
		if ( ! class_exists( 'SLCF_Admin_Funnels', false ) ) {
			require_once SLCF_DIR . 'includes/admin/class-slf-admin.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-funnels.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-step-meta.php';
		}
	}

	/* ------------------------------------------------------------- Tools */

	/**
	 * Tool definitions.
	 *
	 * @return array name => array( description, input schema, callback, readonly )
	 */
	public static function tools() {
		$obj  = function ( $props = array(), $required = array() ) {
			$s = array(
				'type'       => 'object',
				'properties' => (object) $props,
			);
			if ( $required ) {
				$s['required'] = $required;
			}
			return $s;
		};
		$date = array(
			'type'        => 'string',
			'description' => 'Date as YYYY-MM-DD',
		);
		return array(
			'list_templates'       => array( 'List the ready-made funnel templates (sales, course, lead generation, store checkout).', $obj(), array( __CLASS__, 't_templates' ), true ),
			'list_funnels'         => array( 'List all funnels with their steps (id, title, type, URL) and whether they are live.', $obj(), array( __CLASS__, 't_funnels' ), true ),
			'create_funnel'        => array(
				'Create a new funnel from a template. Returns the funnel id, step ids and URLs.',
				$obj(
					array(
						'template'          => array( 'type' => 'string', 'description' => 'Template key from list_templates' ),
						'title'             => array( 'type' => 'string' ),
						'product_id'        => array( 'type' => 'integer', 'description' => 'Optional WooCommerce product for the checkout step' ),
						'upsell_product_id' => array( 'type' => 'integer', 'description' => 'Optional product for upsell / downsell steps' ),
					),
					array( 'template', 'title' )
				),
				array( __CLASS__, 't_create' ),
				false,
			),
			'set_funnel_status'    => array( 'Turn a funnel on (live) or off (draft).', $obj( array( 'funnel_id' => array( 'type' => 'integer' ), 'live' => array( 'type' => 'boolean' ) ), array( 'funnel_id', 'live' ) ), array( __CLASS__, 't_status' ), false ),
			'get_step'             => array( 'Read one step: type, title, URL, content and all settings (products, order bumps, offers, form fields, design).', $obj( array( 'step_id' => array( 'type' => 'integer' ) ), array( 'step_id' ) ), array( __CLASS__, 't_get_step' ), true ),
			'update_step'          => array(
				'Change a step. Pass only what you want to change: title, content (block markup or text) and/or settings (same keys as get_step returns).',
				$obj(
					array(
						'step_id'  => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'content'  => array( 'type' => 'string' ),
						'settings' => array( 'type' => 'object' ),
					),
					array( 'step_id' )
				),
				array( __CLASS__, 't_update_step' ),
				false,
			),
			'get_report'           => array( 'Funnel report for a date range: visits, unique visitors, orders, leads, revenue, upsells, abandoned and recovered carts, with daily numbers.', $obj( array( 'from' => $date, 'to' => $date, 'funnel_id' => array( 'type' => 'integer', 'description' => 'Optional; all funnels when empty' ) ) ), array( __CLASS__, 't_report' ), true ),
			'list_leads'           => array( 'List leads from optin forms (name, email, phone, answers, funnel, date).', $obj( array( 'search' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer', 'description' => 'Max 200, default 50' ) ) ), array( __CLASS__, 't_leads' ), true ),
			'list_abandoned_carts' => array( 'List abandoned carts with contact details, value, items, status (abandoned, recovered, lost) and recovery link.', $obj( array( 'status' => array( 'type' => 'string', 'enum' => array( 'abandoned', 'recovered', 'lost', 'tracking', 'any' ) ), 'limit' => array( 'type' => 'integer' ) ) ), array( __CLASS__, 't_carts' ), true ),
			'find_products'        => array( 'Search WooCommerce products to get product ids and prices.', $obj( array( 'search' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer' ) ) ), array( __CLASS__, 't_products' ), true ),
		);
	}

	/**
	 * Step summary.
	 *
	 * @param int $id Step.
	 * @return array
	 */
	private static function step_row( $id ) {
		return array(
			'id'    => $id,
			'title' => get_the_title( $id ),
			'type'  => SLCF_Helper::step_type( $id ),
			'url'   => get_permalink( $id ),
		);
	}

	/**
	 * Templates.
	 *
	 * @return array
	 */
	public static function t_templates() {
		self::load_admin();
		$out = array();
		foreach ( SLCF_Admin_Funnels::templates() as $key => $t ) {
			$out[] = array(
				'key'         => $key,
				'name'        => $t['name'],
				'description' => isset( $t['desc'] ) ? $t['desc'] : '',
				'steps'       => array_values( (array) $t['steps'] ),
			);
		}
		return $out;
	}

	/**
	 * Funnels.
	 *
	 * @return array
	 */
	public static function t_funnels() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'slcf_funnel', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200 ) ) as $f ) {
			$out[] = array(
				'id'             => $f->ID,
				'title'          => $f->post_title,
				'live'           => 'publish' === $f->post_status,
				'store_checkout' => (int) SLCF_Helper::setting( 'store_checkout' ) === $f->ID,
				'steps'          => array_map( array( __CLASS__, 'step_row' ), SLCF_Helper::funnel_steps( $f->ID ) ),
			);
		}
		return $out;
	}

	/**
	 * Create funnel.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function t_create( $a ) {
		self::load_admin();
		$templates = SLCF_Admin_Funnels::templates();
		$template  = sanitize_key( isset( $a['template'] ) ? $a['template'] : '' );
		if ( ! isset( $templates[ $template ] ) ) {
			return new WP_Error( 'slcf_template', 'Unknown template. Use list_templates.' );
		}
		$id = SLCF_Admin_Funnels::build_funnel( $template, sanitize_text_field( isset( $a['title'] ) ? $a['title'] : '' ), absint( isset( $a['product_id'] ) ? $a['product_id'] : 0 ), absint( isset( $a['upsell_product_id'] ) ? $a['upsell_product_id'] : 0 ) );
		if ( ! $id ) {
			return new WP_Error( 'slcf_create', 'Could not create the funnel.' );
		}
		return array(
			'funnel_id' => $id,
			'edit_url'  => admin_url( 'admin.php?page=slcf-funnels&funnel=' . $id ),
			'steps'     => array_map( array( __CLASS__, 'step_row' ), SLCF_Helper::funnel_steps( $id ) ),
		);
	}

	/**
	 * Funnel status.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function t_status( $a ) {
		$id = absint( isset( $a['funnel_id'] ) ? $a['funnel_id'] : 0 );
		if ( 'slcf_funnel' !== get_post_type( $id ) ) {
			return new WP_Error( 'slcf_funnel', 'Funnel not found.' );
		}
		wp_update_post( array( 'ID' => $id, 'post_status' => ! empty( $a['live'] ) ? 'publish' : 'draft' ) );
		return array( 'funnel_id' => $id, 'live' => 'publish' === get_post_status( $id ) );
	}

	/**
	 * Get step.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function t_get_step( $a ) {
		$id = absint( isset( $a['step_id'] ) ? $a['step_id'] : 0 );
		if ( 'slcf_step' !== get_post_type( $id ) ) {
			return new WP_Error( 'slcf_step', 'Step not found.' );
		}
		return array_merge(
			self::step_row( $id ),
			array(
				'funnel_id' => SLCF_Helper::funnel_id( SLCF_Helper::control_step( $id ) ),
				'content'   => get_post_field( 'post_content', $id ),
				'settings'  => SLCF_Helper::step_settings( $id ),
			)
		);
	}

	/**
	 * Update step.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function t_update_step( $a ) {
		$id = absint( isset( $a['step_id'] ) ? $a['step_id'] : 0 );
		if ( 'slcf_step' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'slcf_step', 'Step not found.' );
		}
		$post = array( 'ID' => $id );
		if ( isset( $a['title'] ) ) {
			$post['post_title'] = sanitize_text_field( $a['title'] );
		}
		if ( isset( $a['content'] ) ) {
			$post['post_content'] = current_user_can( 'unfiltered_html' ) ? (string) $a['content'] : wp_kses_post( (string) $a['content'] );
		}
		if ( count( $post ) > 1 ) {
			wp_update_post( wp_slash( $post ) );
		}
		if ( ! empty( $a['settings'] ) && is_array( $a['settings'] ) ) {
			self::load_admin();
			$type    = SLCF_Helper::step_type( $id );
			$current = SLCF_Helper::step_settings( $id );
			$raw     = array_merge( $current, $a['settings'] );
			update_post_meta( $id, '_slcf_settings', SLCF_Admin_Step_Meta::sanitize_settings( $type, $raw, true, $current ) );
		}
		return self::t_get_step( array( 'step_id' => $id ) );
	}

	/**
	 * Report.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	public static function t_report( $a ) {
		$f = isset( $a['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $a['from'] ) ? $a['from'] : gmdate( 'Y-m-d', strtotime( '-29 days', current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$t = isset( $a['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $a['to'] ) ? $a['to'] : gmdate( 'Y-m-d', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$from   = get_gmt_from_date( $f . ' 00:00:00' );
		$to     = get_gmt_from_date( $t . ' 23:59:59' );
		$funnel = absint( isset( $a['funnel_id'] ) ? $a['funnel_id'] : 0 );
		$series = SLCF_Analytics::daily_series( $from, $to, $funnel );
		$totals = array();
		$daily  = array();
		foreach ( $series as $k => $s ) {
			$totals[ $k ] = round( array_sum( $s['data'] ), 2 );
			$daily[ $k ]  = $s['data'];
		}
		$per_funnel = array();
		foreach ( SLCF_Analytics::funnel_stats( $from, $to, $funnel ) as $fid => $st ) {
			$per_funnel[] = array_merge( array( 'funnel_id' => $fid, 'title' => get_the_title( $fid ) ), (array) $st );
		}
		return array(
			'from'       => $f,
			'to'         => $t,
			'currency'   => get_woocommerce_currency(),
			'totals'     => $totals,
			'per_funnel' => $per_funnel,
			'daily'      => $daily,
		);
	}

	/**
	 * Leads.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	public static function t_leads( $a ) {
		global $wpdb;
		$table = $wpdb->prefix . 'slcf_leads';
		$limit = min( 200, max( 1, absint( isset( $a['limit'] ) ? $a['limit'] : 50 ) ) );
		$where = '1=1';
		if ( ! empty( $a['search'] ) ) {
			$like  = '%' . $wpdb->esc_like( sanitize_text_field( $a['search'] ) ) . '%';
			$where = $wpdb->prepare( '(email LIKE %s OR name LIKE %s OR phone LIKE %s)', $like, $like, $like );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d", $limit ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$d     = json_decode( (string) $r->data, true );
			$out[] = array(
				'name'    => $r->name,
				'email'   => $r->email,
				'phone'   => $r->phone,
				'answers' => isset( $d['answers'] ) ? $d['answers'] : array(),
				'funnel'  => get_the_title( (int) $r->funnel_id ),
				'date'    => get_date_from_gmt( $r->created_at ),
			);
		}
		return $out;
	}

	/**
	 * Carts.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	public static function t_carts( $a ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'slcf_carts';
		$limit  = min( 200, max( 1, absint( isset( $a['limit'] ) ? $a['limit'] : 50 ) ) );
		$status = isset( $a['status'] ) ? sanitize_key( $a['status'] ) : 'abandoned';
		$where  = 'any' === $status ? '1=1' : $wpdb->prepare( 'status = %s', $status );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d", $limit ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$items = array();
			foreach ( (array) json_decode( (string) $r->cart_contents, true ) as $it ) {
				$items[] = array(
					'product'  => get_the_title( ! empty( $it['variation_id'] ) ? $it['variation_id'] : $it['product_id'] ),
					'quantity' => (int) $it['quantity'],
				);
			}
			$out[] = array(
				'id'           => (int) $r->id,
				'name'         => trim( $r->first_name . ' ' . $r->last_name ),
				'email'        => $r->email,
				'phone'        => $r->phone,
				'total'        => (float) $r->cart_total,
				'currency'     => $r->currency,
				'status'       => $r->status,
				'items'        => $items,
				'abandoned_at' => $r->abandoned_at ? get_date_from_gmt( $r->abandoned_at ) : '',
				'recover_url'  => add_query_arg( 'slcf_recover', $r->token, home_url( '/' ) ),
			);
		}
		return $out;
	}

	/**
	 * Products.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	public static function t_products( $a ) {
		$ids = wc_get_products(
			array(
				's'      => isset( $a['search'] ) ? sanitize_text_field( $a['search'] ) : '',
				'limit'  => min( 50, max( 1, absint( isset( $a['limit'] ) ? $a['limit'] : 20 ) ) ),
				'status' => 'publish',
				'return' => 'ids',
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$p     = wc_get_product( $id );
			$out[] = array(
				'id'    => $id,
				'name'  => $p->get_name(),
				'type'  => $p->get_type(),
				'price' => (float) $p->get_price(),
				'url'   => get_permalink( $id ),
			);
		}
		return $out;
	}

	/* ------------------------------------------------------- MCP server */

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			'sl-cart-funnel/v1',
			'/mcp',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
				array(
					'methods'             => 'GET',
					'callback'            => function () {
						return new WP_REST_Response( array( 'error' => 'Use POST (MCP streamable HTTP).' ), 405 );
					},
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * JSON-RPC result / error.
	 *
	 * @param mixed $id     Request id.
	 * @param mixed $result Result.
	 * @param array $error  Error.
	 * @return array
	 */
	private static function rpc( $id, $result = null, $error = null ) {
		$r = array( 'jsonrpc' => '2.0', 'id' => $id );
		if ( $error ) {
			$r['error'] = $error;
		} else {
			$r['result'] = $result;
		}
		return $r;
	}

	/**
	 * Handle one message.
	 *
	 * @param array $m Message.
	 * @return array|null Null for notifications.
	 */
	public static function dispatch( $m ) {
		$id     = isset( $m['id'] ) ? $m['id'] : null;
		$method = isset( $m['method'] ) ? (string) $m['method'] : '';
		$params = isset( $m['params'] ) && is_array( $m['params'] ) ? $m['params'] : array();
		if ( 0 === strpos( $method, 'notifications/' ) ) {
			return null;
		}
		switch ( $method ) {
			case 'initialize':
				return self::rpc(
					$id,
					array(
						'protocolVersion' => isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : self::PROTOCOL,
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array( 'name' => 'sl-cart-funnel', 'title' => 'SL Cart Funnel', 'version' => SLCF_VERSION ),
						'instructions'    => 'Tools for the SL Cart Funnel WordPress plugin on ' . home_url() . ': build sales and lead funnels, read reports, leads and abandoned carts. Prices are in ' . get_woocommerce_currency() . '.',
					)
				);
			case 'ping':
				return self::rpc( $id, (object) array() );
			case 'tools/list':
				$list = array();
				foreach ( self::tools() as $name => $t ) {
					$list[] = array(
						'name'        => $name,
						'description' => $t[0],
						'inputSchema' => $t[1],
						'annotations' => array( 'readOnlyHint' => (bool) $t[3] ),
					);
				}
				return self::rpc( $id, array( 'tools' => $list ) );
			case 'tools/call':
				$tools = self::tools();
				$name  = isset( $params['name'] ) ? (string) $params['name'] : '';
				if ( ! isset( $tools[ $name ] ) ) {
					return self::rpc( $id, null, array( 'code' => -32602, 'message' => 'Unknown tool: ' . $name ) );
				}
				$args   = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
				$result = call_user_func( $tools[ $name ][2], $args );
				if ( is_wp_error( $result ) ) {
					return self::rpc( $id, array( 'content' => array( array( 'type' => 'text', 'text' => $result->get_error_message() ) ), 'isError' => true ) );
				}
				return self::rpc(
					$id,
					array(
						'content'           => array( array( 'type' => 'text', 'text' => wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) ),
						'structuredContent' => array( 'result' => $result ),
					)
				);
			default:
				return self::rpc( $id, null, array( 'code' => -32601, 'message' => 'Method not found' ) );
		}
	}

	/**
	 * REST handler.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function handle( $req ) {
		$body = json_decode( $req->get_body(), true );
		if ( ! is_array( $body ) ) {
			return new WP_REST_Response( self::rpc( null, null, array( 'code' => -32700, 'message' => 'Parse error' ) ), 400 );
		}
		$batch = isset( $body[0] );
		$out   = array();
		foreach ( $batch ? $body : array( $body ) as $m ) {
			$r = is_array( $m ) ? self::dispatch( $m ) : null;
			if ( null !== $r ) {
				$out[] = $r;
			}
		}
		if ( ! $out ) {
			return new WP_REST_Response( null, 202 );
		}
		$res = new WP_REST_Response( $batch ? $out : $out[0], 200 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/* ---------------------------------------------------------- Abilities */

	/**
	 * Abilities category.
	 */
	public static function ability_category() {
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category( 'sl-cart-funnel', array( 'label' => 'SL Cart Funnel', 'description' => 'Sales and lead funnels for WooCommerce.' ) );
		}
	}

	/**
	 * Register every tool as a WordPress Ability (WordPress 6.9+), so the MCP Adapter and other AI tools can use them.
	 */
	public static function abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( self::tools() as $name => $t ) {
			$cb = $t[2];
			wp_register_ability(
				'sl-cart-funnel/' . str_replace( '_', '-', $name ),
				array(
					'label'               => ucwords( str_replace( '_', ' ', $name ) ),
					'description'         => $t[0],
					'category'            => 'sl-cart-funnel',
					'input_schema'        => $t[1],
					'execute_callback'    => function ( $input = array() ) use ( $cb ) {
						return call_user_func( $cb, is_array( $input ) ? $input : array() );
					},
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'meta'                => array(
						'annotations'  => array( 'readonly' => (bool) $t[3] ),
						'show_in_rest' => true,
						'mcp'          => array( 'public' => true ),
					),
				)
			);
		}
	}
}
