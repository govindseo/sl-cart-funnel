<?php
/**
 * FunnelKit importer: copies FunnelKit funnels (landing, checkout, order
 * bumps, upsell / downsell offers, thank you, opt-in pages) into SL Cart
 * Funnel. Nothing in FunnelKit is changed or deleted, and running it twice
 * skips what was already copied.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * FunnelKit importer.
 */
class SLCF_Importer_FK {

	/**
	 * Option holding FunnelKit funnel id => SL funnel id.
	 */
	const MAP = 'slcf_fk_imported';

	/**
	 * Errors.
	 *
	 * @var string[]
	 */
	public static $errors = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_urls' ), 0 );
		if ( is_admin() ) {
			add_action( 'admin_post_slcf_fk_import', array( __CLASS__, 'handle' ) );
		}
	}

	/**
	 * Funnels table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bwf_funnels';
	}

	/**
	 * Is FunnelKit data on this site?
	 *
	 * @return bool
	 */
	public static function available() {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * FunnelKit funnels with their steps.
	 *
	 * @return array[] Each: id, title, steps (array of [type,id,substeps]).
	 */
	public static function funnels() {
		if ( ! self::available() ) {
			return array();
		}
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY id ASC LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$steps = json_decode( isset( $r['steps'] ) ? (string) $r['steps'] : '', true );
			$steps = is_array( $steps ) ? array_values( array_filter( $steps, function ( $s ) {
				return is_array( $s ) && ! empty( $s['id'] ) && ! empty( $s['type'] );
			} ) ) : array();
			$out[] = array(
				'id'    => (int) $r['id'],
				'title' => isset( $r['title'] ) && '' !== $r['title'] ? (string) $r['title'] : sprintf( /* translators: %d: id */ __( 'FunnelKit funnel #%d', 'sl-cart-funnel' ), (int) $r['id'] ),
				'steps' => $steps,
			);
		}
		return $out;
	}

	/**
	 * SL funnel imported from a FunnelKit funnel.
	 *
	 * @param int $fk FunnelKit funnel id.
	 * @return int
	 */
	public static function imported_id( $fk ) {
		$map = get_option( self::MAP, array() );
		$id  = is_array( $map ) && isset( $map[ $fk ] ) ? absint( $map[ $fk ] ) : 0;
		return ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) ? $id : 0;
	}

	/**
	 * Human labels for FunnelKit step types.
	 *
	 * @param string $type FunnelKit type.
	 * @return string
	 */
	public static function type_label( $type ) {
		$labels = array(
			'landing'     => __( 'Sales page', 'sl-cart-funnel' ),
			'wc_checkout' => __( 'Checkout', 'sl-cart-funnel' ),
			'wc_upsells'  => __( 'Upsells', 'sl-cart-funnel' ),
			'wc_thankyou' => __( 'Thank you', 'sl-cart-funnel' ),
			'optin'       => __( 'Opt-in', 'sl-cart-funnel' ),
			'optin_ty'    => __( 'Opt-in thank you', 'sl-cart-funnel' ),
		);
		return isset( $labels[ $type ] ) ? $labels[ $type ] : $type;
	}

	/**
	 * Discount from FunnelKit (percent_discount_sale, fixed_discount_reg, ...).
	 *
	 * @param string $t Type.
	 * @param mixed  $v Value.
	 * @return array [type, value]
	 */
	public static function discount( $t, $v ) {
		$t = (string) $t;
		if ( '' === (string) $v || ! (float) $v ) {
			return array( 'none', '' );
		}
		if ( false !== strpos( $t, 'percent' ) ) {
			return array( 'percent', (float) $v );
		}
		if ( false !== strpos( $t, 'fixed' ) || false !== strpos( $t, 'flat' ) || false !== strpos( $t, 'amount' ) ) {
			return array( 'flat', (float) $v );
		}
		return array( 'none', '' );
	}

	/**
	 * Products from a FunnelKit product list (array or object keyed by hash).
	 *
	 * @param mixed $list List.
	 * @return array[] Each: product, qty, discount_type, discount_value.
	 */
	public static function products( $list ) {
		$out = array();
		if ( is_object( $list ) ) {
			$list = json_decode( wp_json_encode( $list ), true );
		}
		foreach ( (array) $list as $key => $p ) {
			if ( is_object( $p ) ) {
				$p = json_decode( wp_json_encode( $p ), true );
			}
			$pid = 0;
			if ( is_array( $p ) ) {
				foreach ( array( 'id', 'product_id', 'product' ) as $k ) {
					if ( ! empty( $p[ $k ] ) ) {
						$pid = absint( is_array( $p[ $k ] ) ? reset( $p[ $k ] ) : $p[ $k ] );
						break;
					}
				}
			} elseif ( is_numeric( $p ) ) {
				$pid = absint( $p );
			}
			if ( ! $pid && is_numeric( $key ) ) {
				$pid = absint( $key );
			}
			if ( ! $pid ) {
				continue;
			}
			$d     = self::discount( isset( $p['discount_type'] ) ? $p['discount_type'] : '', isset( $p['discount_amount'] ) ? $p['discount_amount'] : ( isset( $p['discount'] ) ? $p['discount'] : '' ) );
			$out[] = array(
				'product'        => $pid,
				'qty'            => max( 1, absint( isset( $p['quantity'] ) ? $p['quantity'] : 1 ) ),
				'discount_type'  => $d[0],
				'discount_value' => $d[1],
			);
		}
		return $out;
	}

	/**
	 * Ids from a substep list (ints or arrays with id).
	 *
	 * @param mixed $list List.
	 * @return int[]
	 */
	private static function ids( $list ) {
		$ids = array();
		foreach ( (array) $list as $x ) {
			$id = is_array( $x ) ? absint( isset( $x['id'] ) ? $x['id'] : 0 ) : absint( $x );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Order bumps attached to a checkout.
	 *
	 * @param array $step FunnelKit step.
	 * @return array[] SL bumps.
	 */
	private static function bumps( $step ) {
		$ids = array();
		if ( ! empty( $step['substeps'] ) && is_array( $step['substeps'] ) ) {
			foreach ( array( 'wc_order_bump', 'order_bump' ) as $k ) {
				if ( ! empty( $step['substeps'][ $k ] ) ) {
					$ids = array_merge( $ids, self::ids( $step['substeps'][ $k ] ) );
				}
			}
		}
		$out = array();
		foreach ( array_unique( $ids ) as $bid ) {
			$post = get_post( $bid );
			if ( ! $post ) {
				continue;
			}
			$design = get_post_meta( $bid, '_wfob_design_data', true );
			$design = is_array( $design ) ? $design : array();
			$text   = function ( $keys ) use ( $design ) {
				foreach ( $design as $k => $v ) {
					foreach ( $keys as $want ) {
						if ( is_string( $v ) && '' !== trim( $v ) && false !== strpos( (string) $k, $want ) ) {
							return wp_strip_all_tags( $v );
						}
					}
				}
				return '';
			};
			foreach ( self::products( get_post_meta( $bid, '_wfob_selected_products', true ) ) as $p ) {
				$label = $text( array( 'product_title', 'checkbox_label', 'heading' ) );
				$out[] = array(
					'enabled'        => 'publish' === $post->post_status ? 1 : 0,
					'product'        => $p['product'],
					'qty'            => $p['qty'],
					'discount_type'  => $p['discount_type'],
					'discount_value' => $p['discount_value'],
					'label'          => $label ? $label : __( 'Yes, add this to my order!', 'sl-cart-funnel' ),
					'title'          => $text( array( 'small_description', 'sub_title', 'subtitle' ) ),
					'desc'           => $text( array( 'product_description', 'description' ) ),
					'show_image'     => 1,
					'position'       => 'before_payment',
					'style'          => 'classic',
					'min_total'      => '',
					'max_total'      => '',
					'req_products'   => array(),
					'color'          => '',
				);
			}
		}
		return $out;
	}

	/**
	 * Copy page content meta (Elementor, page template).
	 *
	 * @param int $from Source.
	 * @param int $to   Target.
	 */
	private static function copy_meta( $from, $to ) {
		$skip_exact  = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_slcf_imported_to', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_experiment_status' );
		$skip_prefix = array( '_wfacp', 'wfacp', '_wffn', 'wffn', '_bwf', 'bwf', '_wfocu', 'wfocu', '_wfob', 'wfob', '_wfop', 'wfop', '_wfty', 'wfty', '_slcf_' );
		foreach ( get_post_meta( $from ) as $key => $values ) {
			if ( in_array( $key, $skip_exact, true ) ) {
				continue;
			}
			foreach ( $skip_prefix as $p ) {
				if ( 0 === strpos( $key, $p ) ) {
					continue 2;
				}
			}
			foreach ( $values as $v ) {
				add_post_meta( $to, $key, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
	}

	/**
	 * Create one SL step from a FunnelKit page.
	 *
	 * @param WP_Post $post      Source page.
	 * @param string  $type      SL type.
	 * @param array   $settings  SL settings.
	 * @param int     $funnel_id SL funnel.
	 * @return int|WP_Error
	 */
	private static function make_step( $post, $type, $settings, $funnel_id ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'slcf_step',
				'post_title'   => $post->post_title,
				'post_name'    => $post->post_name,
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => in_array( $post->post_status, array( 'publish', 'draft', 'private' ), true ) ? $post->post_status : 'draft',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::copy_meta( $post->ID, $id );
		$settings['template'] = 'canvas';
		update_post_meta( $id, '_slcf_funnel_id', $funnel_id );
		update_post_meta( $id, '_slcf_step_type', $type );
		update_post_meta( $id, '_slcf_fk_source', $post->ID );
		update_post_meta( $id, '_slcf_fk_slug', $post->post_name );
		update_post_meta( $id, '_slcf_settings', $settings );
		update_post_meta( $post->ID, '_slcf_imported_to', $id );
		return $id;
	}

	/**
	 * Import one FunnelKit funnel.
	 *
	 * @param array $fk Funnel from funnels().
	 * @return array Report row.
	 */
	public static function import_funnel( $fk ) {
		$existing = self::imported_id( $fk['id'] );
		if ( $existing ) {
			return array( 'flow' => $fk['title'], 'funnel' => $existing, 'skipped' => true, 'steps' => array() );
		}
		$funnel_id = wp_insert_post(
			array(
				'post_type'   => 'slcf_funnel',
				'post_title'  => $fk['title'],
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $funnel_id ) ) {
			return array( 'flow' => $fk['title'], 'error' => $funnel_id->get_error_message(), 'steps' => array() );
		}
		update_post_meta( $funnel_id, '_slcf_fk_source', $fk['id'] );
		$map              = get_option( self::MAP, array() );
		$map              = is_array( $map ) ? $map : array();
		$map[ $fk['id'] ] = $funnel_id;
		update_option( self::MAP, $map, false );

		$order  = array();
		$report = array();
		foreach ( $fk['steps'] as $step ) {
			$sid  = absint( $step['id'] );
			$type = (string) $step['type'];

			if ( 'wc_upsells' === $type ) {
				// One FunnelKit upsell set holds several offers (upsell / downsell).
				$offers = get_post_meta( $sid, '_funnel_steps', true );
				foreach ( (array) $offers as $o ) {
					$o   = is_object( $o ) ? (array) $o : $o;
					$oid = is_array( $o ) ? absint( isset( $o['id'] ) ? $o['id'] : 0 ) : absint( $o );
					$op  = $oid ? get_post( $oid ) : null;
					if ( ! $op ) {
						continue;
					}
					$kind = is_array( $o ) && isset( $o['type'] ) && 'downsell' === $o['type'] ? 'downsell' : 'upsell';
					$s    = SLCF_Helper::default_step_settings( $kind );
					$cfg  = get_post_meta( $oid, '_wfocu_setting', true );
					$cfg  = is_object( $cfg ) ? json_decode( wp_json_encode( $cfg ), true ) : (array) $cfg;
					$prod = self::products( isset( $cfg['products'] ) ? $cfg['products'] : array() );
					$note = array();
					if ( $prod ) {
						$s['product']        = $prod[0]['product'];
						$s['qty']            = $prod[0]['qty'];
						$s['discount_type']  = $prod[0]['discount_type'];
						$s['discount_value'] = $prod[0]['discount_value'];
						/* translators: %s: product */
						$note[] = sprintf( __( 'offer: %s', 'sl-cart-funnel' ), get_the_title( $prod[0]['product'] ) );
						if ( count( $prod ) > 1 ) {
							$note[] = __( 'only the first offer product was copied', 'sl-cart-funnel' );
						}
					}
					$id = self::make_step( $op, $kind, $s, $funnel_id );
					if ( is_wp_error( $id ) ) {
						$report[] = array( 'title' => $op->post_title, 'type' => $kind, 'error' => $id->get_error_message() );
						continue;
					}
					$order[]  = $id;
					$report[] = array( 'title' => $op->post_title, 'type' => $kind, 'id' => $id, 'notes' => array_merge( $note, SLCF_Importer::content_parts( $id ) ) );
				}
				continue;
			}

			$post = get_post( $sid );
			if ( ! $post ) {
				continue;
			}
			$types   = array(
				'landing'     => 'landing',
				'wc_checkout' => 'checkout',
				'wc_thankyou' => 'thankyou',
				'optin'       => 'optin',
				'optin_ty'    => 'thankyou',
			);
			$sl_type = isset( $types[ $type ] ) ? $types[ $type ] : 'landing';
			$s       = SLCF_Helper::default_step_settings( $sl_type );
			$notes   = array();
			if ( 'checkout' === $sl_type ) {
				foreach ( self::products( get_post_meta( $sid, '_wfacp_selected_products', true ) ) as $p ) {
					$s['products'][] = array_merge( $p, array( 'default' => 0, 'subtext' => '' ) );
				}
				/* translators: %d: count */
				$notes[]    = sprintf( _n( '%d product', '%d products', count( $s['products'] ), 'sl-cart-funnel' ), count( $s['products'] ) );
				$s['bumps'] = self::bumps( $step );
				if ( $s['bumps'] ) {
					/* translators: %d: count */
					$notes[] = sprintf( _n( '%d order bump', '%d order bumps', count( $s['bumps'] ), 'sl-cart-funnel' ), count( $s['bumps'] ) );
				}
			}
			$id = self::make_step( $post, $sl_type, $s, $funnel_id );
			if ( is_wp_error( $id ) ) {
				$report[] = array( 'title' => $post->post_title, 'type' => $sl_type, 'error' => $id->get_error_message() );
				continue;
			}
			$order[]  = $id;
			$report[] = array( 'title' => $post->post_title, 'type' => $sl_type, 'id' => $id, 'notes' => array_merge( $notes, SLCF_Importer::content_parts( $id ) ) );
		}
		update_post_meta( $funnel_id, '_slcf_steps', $order );
		return array( 'flow' => $fk['title'], 'funnel' => $funnel_id, 'steps' => $report );
	}

	/**
	 * Link past FunnelKit orders to the imported funnels.
	 *
	 * @return int
	 */
	public static function link_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$count = 0;
		$ids   = wc_get_orders(
			array(
				'limit'      => 2000,
				'return'     => 'ids',
				'meta_query' => array( array( 'key' => '_wfacp_post_id', 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( (array) $ids as $oid ) {
			$order = wc_get_order( $oid );
			if ( ! $order || $order->get_meta( '_slcf_funnel_id' ) ) {
				continue;
			}
			$step = SLCF_Importer::imported_id( absint( $order->get_meta( '_wfacp_post_id' ) ) );
			$fid  = $step ? absint( get_post_meta( $step, '_slcf_funnel_id', true ) ) : 0;
			if ( ! $fid ) {
				continue;
			}
			$order->update_meta_data( '_slcf_funnel_id', $fid );
			$order->update_meta_data( '_slcf_checkout_id', $step );
			$order->save();
			++$count;
		}
		return $count;
	}

	/**
	 * Handle the import form.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_fk_import' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$picked = isset( $_POST['funnels'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['funnels'] ) ) : array();
		$result = array( 'flows' => array(), 'carts' => 0, 'orders' => 0, 'time' => time(), 'source' => 'funnelkit' );
		foreach ( self::funnels() as $fk ) {
			if ( in_array( $fk['id'], $picked, true ) ) {
				$result['flows'][] = self::import_funnel( $fk );
			}
		}
		$result['orders'] = self::link_orders();
		$result['errors'] = array_slice( array_unique( self::$errors ), 0, 5 );
		update_option( 'slcf_cf_import_report', $result, false );
		flush_rewrite_rules( false );
		wp_safe_redirect( admin_url( 'admin.php?page=slcf-import&source=funnelkit&done=1' ) );
		exit;
	}

	/**
	 * Old FunnelKit page URLs => new SL step URLs (301), once FunnelKit is off.
	 */
	public static function redirect_old_urls() {
		if ( ! is_404() || post_type_exists( 'wffn_landing' ) || post_type_exists( 'wfacp_checkout' ) ) {
			return;
		}
		$path  = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$parts = explode( '/', $path );
		if ( count( $parts ) < 2 ) {
			return;
		}
		$slug = sanitize_title( end( $parts ) );
		$base = prev( $parts );
		$bases = apply_filters( 'slcf_fk_url_bases', array( 'checkouts', 'checkout', 'sp', 'op', 'op-confirmed', 'order-confirmed', 'offer', 'offers', 'thank-you' ) );
		if ( ! $slug || ! in_array( $base, (array) $bases, true ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'slcf_step',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_slcf_fk_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $ids ) {
			wp_safe_redirect( get_permalink( $ids[0] ), 301, 'SL Cart Funnel' );
			exit;
		}
	}

	/**
	 * Import tab body.
	 */
	public static function page() {
		$funnels = self::funnels();
		?>
		<div class="slf-card">
			<?php if ( ! self::available() ) : ?>
				<p class="slf-muted"><?php esc_html_e( 'No FunnelKit data found on this site. Keep FunnelKit installed (active or not) while you import, so its funnels can be read.', 'sl-cart-funnel' ); ?></p>
			<?php elseif ( ! $funnels ) : ?>
				<p class="slf-muted"><?php esc_html_e( 'FunnelKit is installed but has no funnels yet.', 'sl-cart-funnel' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="slcf_fk_import" />
					<?php wp_nonce_field( 'slcf_fk_import' ); ?>
					<p><?php esc_html_e( 'Pick the FunnelKit funnels to copy. Sales pages, checkouts with their products and order bumps, upsell and downsell offers, thank you and opt-in pages are copied, including Elementor or block designs. FunnelKit stays untouched.', 'sl-cart-funnel' ); ?></p>
					<table class="slf-table widefat">
						<thead><tr><th style="width:30px"></th><th><?php esc_html_e( 'FunnelKit funnel', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Steps', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Status', 'sl-cart-funnel' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $funnels as $fk ) : ?>
							<?php $done = self::imported_id( $fk['id'] ); ?>
							<tr>
								<td><input type="checkbox" name="funnels[]" value="<?php echo esc_attr( $fk['id'] ); ?>" <?php checked( ! $done ); ?> <?php disabled( (bool) $done ); ?> /></td>
								<td><strong><?php echo esc_html( $fk['title'] ); ?></strong></td>
								<td>
									<?php
									$labels = array();
									foreach ( $fk['steps'] as $st ) {
										$labels[] = self::type_label( $st['type'] ) . ': ' . get_the_title( absint( $st['id'] ) );
									}
									echo esc_html( implode( ' > ', $labels ) );
									?>
								</td>
								<td><?php echo $done ? '<a href="' . esc_url( admin_url( 'admin.php?page=slcf-funnels&funnel=' . $done ) ) . '">' . esc_html__( 'Imported', 'sl-cart-funnel' ) . '</a>' : esc_html__( 'Not imported', 'sl-cart-funnel' ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><button class="button button-primary"><?php esc_html_e( 'Import now', 'sl-cart-funnel' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
