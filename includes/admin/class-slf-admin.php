<?php
/**
 * Admin shell: menu, header, dashboard, analytics, leads.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class SLCF_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'redirect_old_pages' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 55 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . SLCF_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_post_slcf_export_leads', array( __CLASS__, 'export_leads' ) );
		add_action( 'admin_post_slcf_delete_lead', array( __CLASS__, 'delete_lead' ) );
		add_filter( 'parent_file', array( __CLASS__, 'highlight_menu' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_init', array( 'SLCF_Admin_Explore', 'maybe_export' ) );
	}

	/**
	 * Admin pages were renamed from "slf-*" to "slcf-*" in 2.0.1: send old bookmarks to the new page.
	 */
	public static function redirect_old_pages() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$old  = array( 'slf-dashboard', 'slf-funnels', 'slf-analytics', 'slf-carts', 'slf-leads', 'slf-settings', 'slf-orders', 'slf-import' );
		if ( ! in_array( $page, $old, true ) ) {
			return;
		}
		$url = add_query_arg( 'page', 'slcf-' . substr( $page, 4 ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Setup checklist items: [done, label, url].
	 *
	 * @return array
	 */
	public static function checklist() {
		$funnels   = SLCF_Helper::funnel_choices();
		$has_bump  = false;
		$has_offer = false;
		$steps     = get_posts(
			array(
				'post_type'      => 'slcf_step',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
			)
		);
		foreach ( $steps as $sid ) {
			$type = get_post_meta( $sid, '_slcf_step_type', true );
			if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
				$has_offer = true;
			}
			if ( 'checkout' === $type && ! $has_bump ) {
				$st       = (array) get_post_meta( $sid, '_slcf_settings', true );
				$has_bump = ! empty( $st['bumps'] );
			}
		}
		$has_tracking = SLCF_Helper::setting( 'fb_pixel' ) || SLCF_Helper::setting( 'ga4_id' ) || SLCF_Helper::setting( 'gtm_id' ) || SLCF_Helper::setting( 'tiktok_pixel' );
		return array(
			array( ! empty( $funnels ), __( 'Create your first funnel', 'sl-cart-funnel' ), admin_url( 'admin.php?page=slcf-funnels&new=1' ) ),
			array( $has_bump, __( 'Offer an add-on with an order bump', 'sl-cart-funnel' ), admin_url( 'admin.php?page=slcf-funnels' ) ),
			array( $has_offer, __( 'Raise order value with an upsell', 'sl-cart-funnel' ), admin_url( 'admin.php?page=slcf-funnels' ) ),
			array( (bool) SLCF_Helper::setting( 'store_checkout' ), __( 'Set up the store checkout', 'sl-cart-funnel' ), admin_url( 'admin.php?page=slcf-settings' ) ),
			array( (bool) SLCF_Cart_Recovery::templates( true ), __( 'Turn on cart recovery emails', 'sl-cart-funnel' ), admin_url( 'admin.php?page=slcf-carts&tab=emails' ) ),
			array( (bool) $has_tracking, __( 'Connect Pixel or Google Analytics', 'sl-cart-funnel' ), admin_url( 'admin.php?page=slcf-settings&tab=tracking' ) ),
		);
	}

	/**
	 * WordPress Dashboard widget.
	 */
	public static function dashboard_widget() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_add_dashboard_widget( 'slcf_overview', __( 'SL Cart Funnel - Quick overview', 'sl-cart-funnel' ), array( __CLASS__, 'render_dashboard_widget' ) );
	}

	/**
	 * Dashboard widget body.
	 */
	public static function render_dashboard_widget() {
		$to    = current_time( 'mysql', true );
		$from  = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$tot   = array( 'visits' => 0, 'conversions' => 0, 'revenue' => 0, 'offer_revenue' => 0, 'bump_revenue' => 0 );
		foreach ( SLCF_Analytics::funnel_stats( $from, $to ) as $s ) {
			foreach ( $tot as $k => $v ) {
				$tot[ $k ] += isset( $s[ $k ] ) ? (float) $s[ $k ] : 0;
			}
		}
		$carts = SLCF_Admin_Carts::stats( $from, $to );
		$rate  = $tot['visits'] ? round( 100 * $tot['conversions'] / $tot['visits'], 1 ) : 0;
		$daily = SLCF_Analytics::daily_revenue( $from, $to );
		$vals  = array();
		foreach ( (array) $daily as $d ) {
			$vals[] = is_array( $d ) ? (float) ( isset( $d['revenue'] ) ? $d['revenue'] : end( $d ) ) : (float) $d;
		}
		$tiles = array(
			array( __( 'Funnel revenue', 'sl-cart-funnel' ), wc_price( $tot['revenue'] + $tot['offer_revenue'] ) ),
			array( __( 'Orders', 'sl-cart-funnel' ), number_format_i18n( $tot['conversions'] ) ),
			array( __( 'Order bump revenue', 'sl-cart-funnel' ), wc_price( $tot['bump_revenue'] ) ),
			array( __( 'Upsell revenue', 'sl-cart-funnel' ), wc_price( $tot['offer_revenue'] ) ),
			array( __( 'Recovered carts', 'sl-cart-funnel' ), wc_price( $carts['recovered_value'] ) ),
			array( __( 'Conversion rate', 'sl-cart-funnel' ), $rate . '%' ),
		);
		$list = self::checklist();
		$done = count( array_filter( wp_list_pluck( $list, 0 ) ) );
		?>
		<?php ob_start(); ?>
			#slcf_overview .slf-w-head{display:flex;justify-content:space-between;align-items:baseline;margin:0 0 10px}
			#slcf_overview .slf-w-head p{margin:0;color:#50575e}
			#slcf_overview .slf-w-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
			#slcf_overview .slf-w-tile{border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px}
			#slcf_overview .slf-w-tile > span{display:block;font-size:12px;color:#646970}
			#slcf_overview .slf-w-tile b{display:block;font-size:18px;color:#1d2327;margin-top:2px;line-height:1.3}
			#slcf_overview .slf-w-spark{margin:12px 0 4px;height:44px}
			#slcf_overview .slf-w-spark svg{width:100%;height:44px;display:block}
			#slcf_overview .slf-w-check{margin:12px 0 0;padding:10px 0 0;border-top:1px solid #f0f0f1}
			#slcf_overview .slf-w-check ul{margin:6px 0 0}
			#slcf_overview .slf-w-check li{display:flex;gap:6px;align-items:center;margin:0 0 4px}
			#slcf_overview .slf-w-check li.is-done a{color:#646970;text-decoration:line-through}
			#slcf_overview .slf-w-check .dashicons{font-size:18px;width:18px;height:18px;color:#c3c4c7}
			#slcf_overview .slf-w-check li.is-done .dashicons{color:#1a8cff}
			#slcf_overview .slf-w-foot{display:flex;justify-content:space-between;margin-top:12px;padding-top:10px;border-top:1px solid #f0f0f1}
		<?php SLCF_Helper::inline_css( ob_get_clean() ); ?>
		<div class="slf-w-head"><p><?php esc_html_e( 'Your funnels in the last 30 days', 'sl-cart-funnel' ); ?></p></div>
		<div class="slf-w-grid">
			<?php foreach ( $tiles as $tile ) : ?>
				<div class="slf-w-tile"><span><?php echo esc_html( $tile[0] ); ?></span><b><?php echo wp_kses_post( $tile[1] ); ?></b></div>
			<?php endforeach; ?>
		</div>
		<?php if ( $vals && max( $vals ) > 0 ) : ?>
			<div class="slf-w-spark" aria-label="<?php esc_attr_e( 'Daily funnel revenue', 'sl-cart-funnel' ); ?>">
				<?php
				$max = max( $vals );
				$n   = max( 1, count( $vals ) - 1 );
				$pts = array();
				foreach ( $vals as $i => $v ) {
					$pts[] = round( 300 * $i / $n, 1 ) . ',' . round( 40 - 36 * $v / $max, 1 );
				}
				echo '<svg viewBox="0 0 300 44" preserveAspectRatio="none" role="img"><polyline fill="none" stroke="#1a8cff" stroke-width="2" vector-effect="non-scaling-stroke" points="' . esc_attr( implode( ' ', $pts ) ) . '"/></svg>';
				?>
			</div>
		<?php endif; ?>
		<?php if ( $done < count( $list ) ) : ?>
			<div class="slf-w-check">
				<strong><?php echo esc_html( sprintf( /* translators: 1: done 2: total */ __( 'Setup: %1$d of %2$d done', 'sl-cart-funnel' ), $done, count( $list ) ) ); ?></strong>
				<ul>
					<?php foreach ( $list as $c ) : ?>
						<li class="<?php echo $c[0] ? 'is-done' : ''; ?>"><span class="dashicons <?php echo $c[0] ? 'dashicons-yes-alt' : 'dashicons-marker'; ?>"></span><a href="<?php echo esc_url( $c[2] ); ?>"><?php echo esc_html( $c[1] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<div class="slf-w-foot">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-analytics' ) ); ?>"><?php esc_html_e( 'View full report', 'sl-cart-funnel' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels&new=1' ) ); ?>"><?php esc_html_e( 'New funnel', 'sl-cart-funnel' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Menu icon (funnel).
	 *
	 * @return string
	 */
	public static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M2 3h16l-6.2 7.2V15l-3.6 2.2v-7z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- inline SVG menu icon.
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_menu_page( __( 'SL Cart Funnel', 'sl-cart-funnel' ), __( 'SL Cart Funnel', 'sl-cart-funnel' ), self::CAP, 'slcf-dashboard', array( __CLASS__, 'page_dashboard' ), self::menu_icon(), 56 );
		add_submenu_page( 'slcf-dashboard', __( 'Dashboard', 'sl-cart-funnel' ), __( 'Dashboard', 'sl-cart-funnel' ), self::CAP, 'slcf-dashboard', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'slcf-dashboard', __( 'Funnels', 'sl-cart-funnel' ), __( 'Funnels', 'sl-cart-funnel' ), self::CAP, 'slcf-funnels', array( 'SLCF_Admin_Funnels', 'page' ) );
		add_submenu_page( 'slcf-dashboard', __( 'Analytics', 'sl-cart-funnel' ), __( 'Analytics', 'sl-cart-funnel' ), self::CAP, 'slcf-analytics', array( __CLASS__, 'page_analytics' ) );
		add_submenu_page( 'slcf-dashboard', __( 'Mail Marketing', 'sl-cart-funnel' ), __( 'Mail Marketing', 'sl-cart-funnel' ), self::CAP, 'slcf-carts', array( 'SLCF_Admin_Carts', 'page' ) );
		add_submenu_page( 'slcf-dashboard', __( 'Leads', 'sl-cart-funnel' ), __( 'Leads', 'sl-cart-funnel' ), self::CAP, 'slcf-leads', array( __CLASS__, 'page_leads' ) );
		add_submenu_page( 'slcf-dashboard', __( 'Settings', 'sl-cart-funnel' ), __( 'Settings', 'sl-cart-funnel' ), self::CAP, 'slcf-settings', array( 'SLCF_Admin_Settings', 'page' ) );
	}

	/**
	 * Keep our menu open on the step editor.
	 *
	 * @param string $parent Parent file.
	 * @return string
	 */
	public static function highlight_menu( $parent ) {
		global $submenu_file, $current_screen;
		if ( $current_screen && 'slcf_step' === $current_screen->post_type ) {
			$submenu_file = 'slcf-funnels'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return 'slcf-dashboard';
		}
		return $parent;
	}

	/**
	 * Is this one of our screens?
	 *
	 * @return bool
	 */
	public static function is_our_screen() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}
		return false !== strpos( $screen->id, 'slcf-' ) || 'slcf_step' === $screen->post_type;
	}

	/**
	 * Assets.
	 */
	public static function assets() {
		if ( ! self::is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'slf-admin', SLCF_URL . 'assets/css/admin.css', array(), SLCF_VERSION );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'slf-admin', SLCF_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'wp-color-picker' ), SLCF_VERSION, true );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && 'slcf-carts' === $_GET['page'] && ( isset( $_GET['email'] ) || isset( $_GET['edit'] ) ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'slf-email-builder', SLCF_URL . 'assets/js/email-builder.js', array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-draggable', 'wp-color-picker', 'slf-admin' ), SLCF_VERSION, true );
		}
		wp_localize_script(
			'slf-admin',
			'slcfAdmin',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'slcf_admin' ),
				'confirm' => __( 'Are you sure? This cannot be undone.', 'sl-cart-funnel' ),
				'saved'   => __( 'Order saved', 'sl-cart-funnel' ),
			)
		);
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=slcf-funnels' ) ) . '">' . esc_html__( 'Funnels', 'sl-cart-funnel' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=slcf-settings' ) ) . '">' . esc_html__( 'Settings', 'sl-cart-funnel' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Brand header with navigation.
	 *
	 * @param string $active Active page slug.
	 */
	public static function header( $active ) {
		$tabs = array(
			'slcf-dashboard' => __( 'Dashboard', 'sl-cart-funnel' ),
			'slcf-funnels'   => __( 'Funnels', 'sl-cart-funnel' ),
			'slcf-analytics' => __( 'Analytics', 'sl-cart-funnel' ),
			'slcf-carts'     => __( 'Mail Marketing', 'sl-cart-funnel' ),
			'slcf-leads'     => __( 'Leads', 'sl-cart-funnel' ),
			'slcf-orders'    => __( 'Orders & Shipping', 'sl-cart-funnel' ),
			'slcf-settings'  => __( 'Settings', 'sl-cart-funnel' ),
			'slcf-import'    => __( 'Import', 'sl-cart-funnel' ),
		);
		?>
		<div class="slf-topbar">
			<a class="slf-brand" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-dashboard' ) ); ?>">
				<span class="slf-logo" aria-hidden="true">SL</span>
				<span class="slf-brand-name"><?php esc_html_e( 'SL Cart Funnel', 'sl-cart-funnel' ); ?></span>
			</a>
			<nav class="slf-nav">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="<?php echo $slug === $active ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<span class="slf-version">v<?php echo esc_html( SLCF_VERSION ); ?></span>
		</div>
		<?php
		self::notices();
	}

	/**
	 * Flash notices (?slcf_msg=).
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['slcf_msg'] ) ? sanitize_key( wp_unslash( $_GET['slcf_msg'] ) ) : '';
		$map = array(
			'saved'      => __( 'Changes saved.', 'sl-cart-funnel' ),
			'created'    => __( 'Funnel created.', 'sl-cart-funnel' ),
			'deleted'    => __( 'Deleted.', 'sl-cart-funnel' ),
			'duplicated' => __( 'Duplicated.', 'sl-cart-funnel' ),
			'imported'   => __( 'Funnel imported.', 'sl-cart-funnel' ),
			'template_saved' => __( 'Saved to My templates. Pick it below to create a new funnel from it.', 'sl-cart-funnel' ),
			'sent'       => __( 'Email sent.', 'sl-cart-funnel' ),
			'notsent'    => __( 'The email could not be sent. Check your site mail settings.', 'sl-cart-funnel' ),
			'error'      => __( 'Something went wrong. Please try again.', 'sl-cart-funnel' ),
			'winner'     => __( 'Winner declared. The winning variant is now the main step.', 'sl-cart-funnel' ),
			'reset'      => __( 'Analytics reset.', 'sl-cart-funnel' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			$type = in_array( $msg, array( 'error', 'notsent' ), true ) ? 'error' : 'success';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible slf-notice-bar"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}

	/**
	 * Redirect back with a message.
	 *
	 * @param string $url URL.
	 * @param string $msg Message key.
	 */
	public static function redirect( $url, $msg = 'saved' ) {
		wp_safe_redirect( add_query_arg( 'slcf_msg', $msg, $url ) );
		exit;
	}

	/**
	 * Stat card.
	 *
	 * @param string $label Label.
	 * @param string $value Value (HTML allowed: prices).
	 * @param string $hint  Hint.
	 */
	public static function card( $label, $value, $hint = '' ) {
		echo '<div class="slf-card slf-stat"><span class="slf-stat-label">' . esc_html( $label ) . '</span><span class="slf-stat-value">' . wp_kses_post( $value ) . '</span>';
		if ( $hint ) {
			echo '<span class="slf-stat-hint">' . esc_html( $hint ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Date range form.
	 *
	 * @param string $page  Page slug.
	 * @param array  $extra Extra hidden fields.
	 */
	public static function range_form( $page, $extra = array() ) {
		list( , , $from, $to ) = SLCF_Analytics::request_range();
		$presets               = array(
			7   => __( 'Last 7 days', 'sl-cart-funnel' ),
			30  => __( 'Last 30 days', 'sl-cart-funnel' ),
			90  => __( 'Last 90 days', 'sl-cart-funnel' ),
			365 => __( 'Last 12 months', 'sl-cart-funnel' ),
		);
		$today                 = current_time( 'Y-m-d' );
		?>
		<form method="get" class="slf-range">
			<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>" />
			<?php foreach ( $extra as $k => $v ) : ?>
				<?php foreach ( (array) $v as $one ) : ?>
					<input type="hidden" name="<?php echo esc_attr( is_array( $v ) ? $k . '[]' : $k ); ?>" value="<?php echo esc_attr( $one ); ?>" />
				<?php endforeach; ?>
			<?php endforeach; ?>
			<span class="slf-presets">
				<?php
				foreach ( $presets as $days => $label ) {
					$f   = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );
					$url = add_query_arg(
						array_merge(
							array(
								'page' => $page,
								'from' => $f,
								'to'   => $today,
							),
							$extra
						),
						admin_url( 'admin.php' )
					);
					echo '<a class="' . ( $f === $from && $today === $to ? 'is-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
				}
				?>
			</span>
			<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" />
			<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" />
			<button class="button"><?php esc_html_e( 'Apply', 'sl-cart-funnel' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Simple SVG bar chart.
	 *
	 * @param array  $series date => value.
	 * @param string $from   Y-m-d.
	 * @param string $to     Y-m-d.
	 */
	public static function chart( $series, $from, $to ) {
		$days = array();
		$d    = strtotime( $from );
		$end  = strtotime( $to );
		while ( $d <= $end && count( $days ) < 400 ) {
			$k          = gmdate( 'Y-m-d', $d );
			$days[ $k ] = isset( $series[ $k ] ) ? (float) $series[ $k ] : 0;
			$d         += DAY_IN_SECONDS;
		}
		$max = max( 1, max( $days ? $days : array( 0 ) ) );
		$n   = max( 1, count( $days ) );
		$w   = 100 / $n;
		echo '<div class="slf-chart" role="img" aria-label="' . esc_attr__( 'Daily revenue', 'sl-cart-funnel' ) . '"><svg viewBox="0 0 100 40" preserveAspectRatio="none">';
		$i = 0;
		foreach ( $days as $day => $v ) {
			$h = $v > 0 ? max( 0.6, 38 * $v / $max ) : 0.3;
			printf(
				'<rect x="%1$s" y="%2$s" width="%3$s" height="%4$s" rx="0.4"><title>%5$s</title></rect>',
				esc_attr( round( $i * $w + $w * 0.15, 3 ) ),
				esc_attr( round( 40 - $h, 3 ) ),
				esc_attr( round( $w * 0.7, 3 ) ),
				esc_attr( round( $h, 3 ) ),
				esc_html( date_i18n( get_option( 'date_format' ), strtotime( $day ) ) . ': ' . html_entity_decode( wp_strip_all_tags( wc_price( $v ) ), ENT_QUOTES, 'UTF-8' ) )
			);
			++$i;
		}
		echo '</svg><div class="slf-chart-axis"><span>' . esc_html( date_i18n( 'M j', strtotime( $from ) ) ) . '</span><span>' . esc_html( date_i18n( 'M j', strtotime( $to ) ) ) . '</span></div></div>';
	}

	/**
	 * Interactive multi-series chart with tick boxes (tick = show line, untick = hide).
	 *
	 * @param array  $series   From SLCF_Analytics::daily_series().
	 * @param string $from     Y-m-d.
	 * @param string $to       Y-m-d.
	 * @param array  $defaults Keys ticked by default.
	 */
	public static function report_chart( $series, $from, $to, $defaults = array( 'visits', 'orders', 'revenue' ) ) {
		$days = array();
		$d    = strtotime( $from );
		$end  = strtotime( $to );
		while ( $d <= $end && count( $days ) < 400 ) {
			$days[] = gmdate( 'Y-m-d', $d );
			$d     += DAY_IN_SECONDS;
		}
		$out = array();
		foreach ( $series as $key => $se ) {
			$vals = array();
			foreach ( $days as $day ) {
				$vals[] = isset( $se['data'][ $day ] ) ? round( (float) $se['data'][ $day ], 2 ) : 0;
			}
			$out[] = array(
				'key'   => $key,
				'label' => $se['label'],
				'type'  => $se['type'],
				'on'    => in_array( $key, $defaults, true ),
				'total' => array_sum( $vals ),
				'vals'  => $vals,
			);
		}
		$labels = array_map(
			function ( $day ) {
				return date_i18n( 'M j', strtotime( $day ) );
			},
			$days
		);
		$cfg    = array(
			'labels'   => $labels,
			'series'   => $out,
			'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'empty'    => __( 'Tick at least one item to see the graph.', 'sl-cart-funnel' ),
		);
		wp_enqueue_script( 'slf-report-chart', SLCF_URL . 'assets/js/report-chart.js', array(), SLCF_VERSION, true );
		echo '<div class="slf-report" data-slf-report="' . esc_attr( wp_json_encode( $cfg ) ) . '"><div class="slf-report-toggles"></div><div class="slf-report-canvas"></div></div>';
	}

	/**
	 * Dashboard page.
	 */
	public static function page_dashboard() {
		list( $from, $to, $f, $t ) = SLCF_Analytics::request_range();
		$stats                     = SLCF_Analytics::funnel_stats( $from, $to );
		$tot                       = array(
			'visits'        => 0,
			'conversions'   => 0,
			'revenue'       => 0,
			'offer_revenue' => 0,
			'bump_revenue'  => 0,
		);
		foreach ( $stats as $s ) {
			foreach ( $tot as $k => $v ) {
				$tot[ $k ] += (float) $s[ $k ];
			}
		}
		$carts   = SLCF_Admin_Carts::stats( $from, $to );
		$funnels = SLCF_Helper::funnel_choices();
		?>
		<div class="wrap slf-wrap">
			<?php self::header( 'slcf-dashboard' ); ?>
			<h1 class="slf-h1"><?php esc_html_e( 'Dashboard', 'sl-cart-funnel' ); ?></h1>

			<?php if ( empty( $funnels ) ) : ?>
				<div class="slf-card slf-welcome">
					<div>
						<h2><?php esc_html_e( 'Welcome to SL Cart Funnel', 'sl-cart-funnel' ); ?></h2>
						<p><?php esc_html_e( 'Build a sales funnel in minutes: a landing page, a high-converting checkout, order bumps, one-click upsells and a thank you page. Abandoned carts are recovered automatically by email.', 'sl-cart-funnel' ); ?></p>
						<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels&new=1' ) ); ?>"><?php esc_html_e( 'Create your first funnel', 'sl-cart-funnel' ); ?></a>
					</div>
				</div>
			<?php endif; ?>

			<?php self::range_form( 'slcf-dashboard' ); ?>
			<div class="slf-grid slf-grid-5">
				<?php
				self::card( __( 'Funnel revenue', 'sl-cart-funnel' ), wc_price( $tot['revenue'] + $tot['offer_revenue'] ) );
				self::card( __( 'Funnel orders', 'sl-cart-funnel' ), number_format_i18n( $tot['conversions'] ) );
				self::card( __( 'Visits', 'sl-cart-funnel' ), number_format_i18n( $tot['visits'] ) );
				self::card( __( 'Bump + offer revenue', 'sl-cart-funnel' ), wc_price( $tot['bump_revenue'] + $tot['offer_revenue'] ) );
				self::card( __( 'Recovered carts', 'sl-cart-funnel' ), wc_price( $carts['recovered_value'] ), sprintf( /* translators: %d: count */ _n( '%d order', '%d orders', (int) $carts['recovered'], 'sl-cart-funnel' ), (int) $carts['recovered'] ) );
				?>
			</div>

			<div class="slf-card">
				<h2><?php esc_html_e( 'Report', 'sl-cart-funnel' ); ?> <span class="slf-muted" style="font-size:13px;font-weight:400"><?php esc_html_e( 'Tick what you want to see', 'sl-cart-funnel' ); ?></span></h2>
				<?php self::report_chart( SLCF_Analytics::daily_series( $from, $to ), $f, $t ); ?>
			</div>
			<div class="slf-card">
				<h2><?php esc_html_e( 'Revenue', 'sl-cart-funnel' ); ?></h2>
				<?php self::chart( SLCF_Analytics::daily_revenue( $from, $to ), $f, $t ); ?>
			</div>

			<div class="slf-grid slf-grid-2">
				<div class="slf-card">
					<h2><?php esc_html_e( 'Get started', 'sl-cart-funnel' ); ?></h2>
					<?php
					$checklist = self::checklist();
					$done      = count( array_filter( wp_list_pluck( $checklist, 0 ) ) );
					echo '<p class="slf-muted">' . esc_html( sprintf( /* translators: 1: done 2: total */ __( '%1$d of %2$d completed', 'sl-cart-funnel' ), $done, count( $checklist ) ) ) . '</p>';
					echo '<div class="slf-progress"><span style="width:' . esc_attr( round( 100 * $done / count( $checklist ) ) ) . '%"></span></div>';
					echo '<ul class="slf-checklist">';
					foreach ( $checklist as $c ) {
						echo '<li class="' . ( $c[0] ? 'is-done' : '' ) . '"><span class="dashicons ' . ( $c[0] ? 'dashicons-yes-alt' : 'dashicons-marker' ) . '"></span><a href="' . esc_url( $c[2] ) . '">' . esc_html( $c[1] ) . '</a></li>';
					}
					echo '</ul>';
					?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Recent funnel orders', 'sl-cart-funnel' ); ?></h2>
					<?php
					$orders = wc_get_orders(
						array(
							'limit'      => 6,
							'orderby'    => 'date',
							'order'      => 'DESC',
							'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
								array(
									'key'     => '_slcf_funnel_id',
									'compare' => 'EXISTS',
								),
							),
						)
					);
					if ( ! $orders ) {
						echo '<p class="slf-muted">' . esc_html__( 'Orders placed through your funnels will appear here.', 'sl-cart-funnel' ) . '</p>';
					} else {
						echo '<table class="slf-table"><tbody>';
						foreach ( $orders as $o ) {
							echo '<tr><td><a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a> ' . esc_html( $o->get_formatted_billing_full_name() ) . '</td><td>' . esc_html( get_the_title( (int) $o->get_meta( '_slcf_funnel_id' ) ) ) . '</td><td><span class="slf-badge status-' . esc_attr( $o->get_status() ) . '">' . esc_html( wc_get_order_status_name( $o->get_status() ) ) . '</span></td><td class="num">' . wp_kses_post( $o->get_formatted_order_total() ) . '</td></tr>';
						}
						echo '</tbody></table>';
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Analytics page.
	 */
	public static function page_analytics() {
		list( $from, $to, $f, $t ) = SLCF_Analytics::request_range();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$funnel_id = isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0;
		$funnels   = SLCF_Helper::funnel_choices();
		$stats     = SLCF_Analytics::funnel_stats( $from, $to );
		?>
		<div class="wrap slf-wrap">
			<?php self::header( 'slcf-analytics' ); ?>
			<h1 class="slf-h1"><?php esc_html_e( 'Analytics', 'sl-cart-funnel' ); ?></h1>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$atab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
			$tabs = array(
				'overview' => __( 'Overview', 'sl-cart-funnel' ),
				'explore'  => __( 'Explore: traffic and events', 'sl-cart-funnel' ),
				'orders'   => __( 'Orders', 'sl-cart-funnel' ),
			);
			echo '<nav class="slf-subtabs">';
			foreach ( $tabs as $k => $label ) {
				echo '<a class="' . ( $k === $atab ? 'is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=slcf-analytics&tab=' . $k ) ) . '">' . esc_html( $label ) . '</a>';
			}
			echo '</nav>';
			if ( 'explore' === $atab ) {
				SLCF_Admin_Explore::render();
				echo '</div>';
				return;
			}
			if ( 'orders' === $atab ) {
				SLCF_Admin_Explore::render_orders();
				echo '</div>';
				return;
			}
			?>
			<?php self::range_form( 'slcf-analytics', $funnel_id ? array( 'funnel' => $funnel_id ) : array() ); ?>

			<?php if ( $funnel_id && isset( $funnels[ $funnel_id ] ) ) : ?>
				<?php
				$fs    = isset( $stats[ $funnel_id ] ) ? $stats[ $funnel_id ] : array();
				$steps = SLCF_Analytics::step_stats( $funnel_id, $from, $to );
				?>
				<p><a href="<?php echo esc_url( remove_query_arg( 'funnel' ) ); ?>">&larr; <?php esc_html_e( 'All funnels', 'sl-cart-funnel' ); ?></a></p>
				<h2><?php echo esc_html( $funnels[ $funnel_id ] ); ?></h2>
				<div class="slf-grid slf-grid-4">
					<?php
					$visits = isset( $fs['visits'] ) ? (int) $fs['visits'] : 0;
					$conv   = isset( $fs['conversions'] ) ? (int) $fs['conversions'] : 0;
					self::card( __( 'Visits', 'sl-cart-funnel' ), number_format_i18n( $visits ), sprintf( /* translators: %s: number */ __( '%s unique', 'sl-cart-funnel' ), number_format_i18n( isset( $fs['uniques'] ) ? (int) $fs['uniques'] : 0 ) ) );
					self::card( __( 'Orders / leads', 'sl-cart-funnel' ), number_format_i18n( $conv ), $visits ? sprintf( /* translators: %s: percent */ __( '%s%% conversion rate', 'sl-cart-funnel' ), number_format_i18n( 100 * $conv / max( 1, isset( $fs['uniques'] ) ? (int) $fs['uniques'] : 1 ), 1 ) ) : '' );
					self::card( __( 'Checkout revenue', 'sl-cart-funnel' ), wc_price( isset( $fs['revenue'] ) ? $fs['revenue'] : 0 ), sprintf( /* translators: %s: price */ __( 'Bumps: %s', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( isset( $fs['bump_revenue'] ) ? $fs['bump_revenue'] : 0 ) ), ENT_QUOTES, 'UTF-8' ) ) );
					self::card( __( 'Offer revenue', 'sl-cart-funnel' ), wc_price( isset( $fs['offer_revenue'] ) ? $fs['offer_revenue'] : 0 ), sprintf( /* translators: %d: count */ __( '%d offers accepted', 'sl-cart-funnel' ), isset( $fs['offers_accepted'] ) ? (int) $fs['offers_accepted'] : 0 ) );
					?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Report', 'sl-cart-funnel' ); ?></h2>
					<?php self::report_chart( SLCF_Analytics::daily_series( $from, $to, $funnel_id ), $f, $t ); ?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Revenue', 'sl-cart-funnel' ); ?></h2>
					<?php self::chart( SLCF_Analytics::daily_revenue( $from, $to, $funnel_id ), $f, $t ); ?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Steps', 'sl-cart-funnel' ); ?></h2>
					<table class="slf-table widefat">
						<thead><tr><th><?php esc_html_e( 'Step', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Visits', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Unique', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Conversions', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Rate', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Revenue', 'sl-cart-funnel' ); ?></th></tr></thead>
						<tbody>
						<?php
						foreach ( SLCF_Helper::funnel_steps( $funnel_id ) as $sid ) {
							$ids = array( $sid );
							$s   = SLCF_Helper::step_settings( $sid );
							foreach ( (array) $s['ab_variants'] as $v ) {
								if ( ! empty( $v['id'] ) ) {
									$ids[] = absint( $v['id'] );
								}
							}
							foreach ( $ids as $n => $id ) {
								$r    = isset( $steps[ $id ] ) ? $steps[ $id ] : array();
								$u    = isset( $r['uniques'] ) ? (int) $r['uniques'] : 0;
								$c    = isset( $r['conversions'] ) ? (int) $r['conversions'] : 0;
								$name = get_the_title( $id );
								echo '<tr' . ( $n ? ' class="slf-variant-row"' : '' ) . '><td>' . ( $n ? '&#8627; ' . esc_html__( 'Variant:', 'sl-cart-funnel' ) . ' ' : '' ) . '<strong>' . esc_html( $name ) . '</strong> <span class="slf-type slf-type-' . esc_attr( SLCF_Helper::step_type( $id ) ) . '">' . esc_html( SLCF_Helper::step_types()[ SLCF_Helper::step_type( $id ) ] ) . '</span></td>';
								echo '<td class="num">' . esc_html( number_format_i18n( isset( $r['visits'] ) ? (int) $r['visits'] : 0 ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $u ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $c ) ) . '</td><td class="num">' . esc_html( $u ? number_format_i18n( 100 * $c / $u, 1 ) . '%' : '-' ) . '</td><td class="num">' . wp_kses_post( wc_price( isset( $r['revenue'] ) ? $r['revenue'] : 0 ) ) . '</td></tr>';
							}
						}
						?>
						</tbody>
					</table>
				</div>
			<?php else : ?>
				<?php $store = SLCF_Analytics::store_summary( $from, $to ); ?>
				<h2><?php esc_html_e( 'Store sales (all orders)', 'sl-cart-funnel' ); ?></h2>
				<div class="slf-grid slf-grid-4">
					<?php
					self::card( __( 'Orders', 'sl-cart-funnel' ), number_format_i18n( $store['orders'] ), sprintf( /* translators: 1: funnel count, 2: store count */ __( 'Funnels: %1$s, Store: %2$s', 'sl-cart-funnel' ), number_format_i18n( $store['funnel_orders'] ), number_format_i18n( $store['store_orders'] ) ) );
					self::card( __( 'Net sales', 'sl-cart-funnel' ), wc_price( $store['revenue'] ), $store['refunds'] > 0 ? sprintf( /* translators: %s: price */ __( 'Refunds: %s', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( $store['refunds'] ) ), ENT_QUOTES, 'UTF-8' ) ) : '' );
					self::card( __( 'Average order value', 'sl-cart-funnel' ), wc_price( $store['aov'] ) );
					self::card( __( 'Funnel share', 'sl-cart-funnel' ), $store['revenue'] > 0 ? number_format_i18n( 100 * $store['funnel_revenue'] / $store['revenue'], 1 ) . '%' : '-', sprintf( /* translators: %s: price */ __( 'Funnel sales: %s', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( $store['funnel_revenue'] ) ), ENT_QUOTES, 'UTF-8' ) ) );
					?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Store revenue (all orders)', 'sl-cart-funnel' ); ?></h2>
					<?php self::chart( $store['daily'], $f, $t ); ?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Sales by source', 'sl-cart-funnel' ); ?></h2>
					<table class="slf-table widefat">
						<thead><tr><th><?php esc_html_e( 'Source / medium', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Orders', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Net sales', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Share', 'sl-cart-funnel' ); ?></th></tr></thead>
						<tbody>
						<?php
						if ( ! $store['sources'] ) {
							echo '<tr><td colspan="4" class="slf-muted">' . esc_html__( 'No orders in this period.', 'sl-cart-funnel' ) . '</td></tr>';
						}
						foreach ( array_slice( $store['sources'], 0, 15, true ) as $sname => $sr ) {
							echo '<tr><td>' . esc_html( $sname ) . '</td><td class="num">' . esc_html( number_format_i18n( $sr['orders'] ) ) . '</td><td class="num">' . wp_kses_post( wc_price( $sr['revenue'] ) ) . '</td><td class="num">' . esc_html( $store['revenue'] > 0 ? number_format_i18n( 100 * $sr['revenue'] / $store['revenue'], 1 ) . '%' : '-' ) . '</td></tr>';
						}
						?>
						</tbody>
					</table>
					<p class="slf-muted"><a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-analytics&tab=orders' ) ); ?>"><?php esc_html_e( 'See all orders', 'sl-cart-funnel' ); ?> &rarr;</a></p>
				</div>
				<h2><?php esc_html_e( 'Funnels', 'sl-cart-funnel' ); ?></h2>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Report', 'sl-cart-funnel' ); ?></h2>
					<?php self::report_chart( SLCF_Analytics::daily_series( $from, $to ), $f, $t ); ?>
				</div>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Revenue', 'sl-cart-funnel' ); ?></h2>
					<?php self::chart( SLCF_Analytics::daily_revenue( $from, $to ), $f, $t ); ?>
				</div>
				<div class="slf-card">
					<table class="slf-table widefat">
						<thead><tr><th><?php esc_html_e( 'Funnel', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Visits', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Unique', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Conversions', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Rate', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Revenue', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Offer revenue', 'sl-cart-funnel' ); ?></th></tr></thead>
						<tbody>
						<?php
						if ( ! $funnels ) {
							echo '<tr><td colspan="7" class="slf-muted">' . esc_html__( 'No funnels yet.', 'sl-cart-funnel' ) . '</td></tr>';
						}
						foreach ( $funnels as $id => $title ) {
							$r = isset( $stats[ $id ] ) ? $stats[ $id ] : array();
							$u = isset( $r['uniques'] ) ? (int) $r['uniques'] : 0;
							$c = isset( $r['conversions'] ) ? (int) $r['conversions'] : 0;
							echo '<tr><td><a href="' . esc_url( add_query_arg( 'funnel', $id ) ) . '"><strong>' . esc_html( $title ) . '</strong></a></td><td class="num">' . esc_html( number_format_i18n( isset( $r['visits'] ) ? (int) $r['visits'] : 0 ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $u ) ) . '</td><td class="num">' . esc_html( number_format_i18n( $c ) ) . '</td><td class="num">' . esc_html( $u ? number_format_i18n( 100 * $c / $u, 1 ) . '%' : '-' ) . '</td><td class="num">' . wp_kses_post( wc_price( isset( $r['revenue'] ) ? $r['revenue'] : 0 ) ) . '</td><td class="num">' . wp_kses_post( wc_price( isset( $r['offer_revenue'] ) ? $r['offer_revenue'] : 0 ) ) . '</td></tr>';
						}
						?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Leads page.
	 */
	public static function page_leads() {
		global $wpdb;
		$table = $wpdb->prefix . 'slcf_leads';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$per   = 30;
		$where = '1=1';
		if ( $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = $wpdb->prepare( '(email LIKE %s OR name LIKE %s OR phone LIKE %s)', $like, $like, $like );
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) );
		// phpcs:enable
		?>
		<div class="wrap slf-wrap">
			<?php self::header( 'slcf-leads' ); ?>
			<div class="slf-page-head">
				<h1 class="slf-h1"><?php esc_html_e( 'Leads', 'sl-cart-funnel' ); ?> <span class="slf-count"><?php echo esc_html( number_format_i18n( $total ) ); ?></span></h1>
				<div>
					<form method="get" class="slf-inline">
						<input type="hidden" name="page" value="slcf-leads" />
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search leads', 'sl-cart-funnel' ); ?>" />
					</form>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_export_leads' ), 'slcf_export_leads' ) ); ?>"><?php esc_html_e( 'Export CSV', 'sl-cart-funnel' ); ?></a>
				</div>
			</div>
			<div class="slf-card">
				<table class="slf-table widefat">
					<thead><tr><th><?php esc_html_e( 'Name', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Email', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Phone', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Funnel', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Date', 'sl-cart-funnel' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="6" class="slf-muted"><?php esc_html_e( 'No leads yet. Add an Optin step to a funnel to start collecting leads.', 'sl-cart-funnel' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( (array) $rows as $r ) : ?>
						<tr>
							<td><?php echo esc_html( $r->name ); ?></td>
							<td><a href="mailto:<?php echo esc_attr( $r->email ); ?>"><?php echo esc_html( $r->email ); ?></a></td>
							<td><?php echo esc_html( $r->phone ); ?></td>
							<td><?php echo esc_html( get_the_title( (int) $r->funnel_id ) ); ?>
								<?php
								$ld = json_decode( (string) $r->data, true );
								if ( ! empty( $ld['answers'] ) && is_array( $ld['answers'] ) ) {
									echo '<div class="slf-muted" style="font-size:12px;margin-top:4px">';
									foreach ( $ld['answers'] as $q => $a ) {
										echo '<div><strong>' . esc_html( $q ) . ':</strong> ' . esc_html( $a ) . '</div>';
									}
									echo '</div>';
								}
								if ( ! empty( $ld['source']['source'] ) ) {
									echo '<div class="slf-muted" style="font-size:12px;margin-top:4px"><strong>' . esc_html__( 'Source:', 'sl-cart-funnel' ) . '</strong> ' . esc_html( $ld['source']['source'] . ' / ' . $ld['source']['medium'] . ( ! empty( $ld['source']['campaign'] ) ? ' (' . $ld['source']['campaign'] . ')' : '' ) ) . '</div>';
								}
								?>
							</td>
							<td><?php echo esc_html( get_date_from_gmt( $r->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							<td class="num"><a class="slf-danger" data-confirm href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_delete_lead&id=' . $r->id ), 'slcf_delete_lead_' . $r->id ) ); ?>"><?php esc_html_e( 'Delete', 'sl-cart-funnel' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php self::pagination( $total, $per, $paged ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Rows per page for a list (remembered per user).
	 *
	 * @param string $key     List key.
	 * @param int    $default Default.
	 * @return int
	 */
	public static function per_page( $key, $default = 10 ) {
		$allowed = array( 10, 20, 30, 50, 100, 500 );
		$meta    = 'slcf_per_page_' . sanitize_key( $key );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$want = isset( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : 0;
		if ( in_array( $want, $allowed, true ) ) {
			update_user_meta( get_current_user_id(), $meta, $want );
			return $want;
		}
		$saved = absint( get_user_meta( get_current_user_id(), $meta, true ) );
		return in_array( $saved, $allowed, true ) ? $saved : $default;
	}

	/**
	 * "Show N per page" picker and the "1-10 of 52" label.
	 *
	 * @param int $total Total rows.
	 * @param int $per   Per page.
	 * @param int $paged Current page.
	 */
	public static function per_page_picker( $total, $per, $paged ) {
		$first = $total ? ( $paged - 1 ) * $per + 1 : 0;
		$last  = min( $total, $paged * $per );
		echo '<div class="slf-perpage"><span class="slf-muted">' . esc_html( sprintf( /* translators: 1: first 2: last 3: total */ __( '%1$s-%2$s of %3$s', 'sl-cart-funnel' ), number_format_i18n( $first ), number_format_i18n( $last ), number_format_i18n( $total ) ) ) . '</span>';
		echo '<label>' . esc_html__( 'Show', 'sl-cart-funnel' ) . ' <select onchange="window.location.href=this.value">';
		foreach ( array( 10, 20, 30, 50, 100, 500 ) as $n ) {
			echo '<option value="' . esc_url( add_query_arg( array( 'per_page' => $n, 'paged' => 1 ) ) ) . '"' . selected( $per, $n, false ) . '>' . esc_html( $n ) . '</option>';
		}
		echo '</select> ' . esc_html__( 'per page', 'sl-cart-funnel' ) . '</label></div>';
	}

	/**
	 * Pagination links.
	 *
	 * @param int $total Total.
	 * @param int $per   Per page.
	 * @param int $paged Page.
	 */
	public static function pagination( $total, $per, $paged ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="slf-pagination">' . wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '&lsaquo;',
					'next_text' => '&rsaquo;',
				)
			)
		) . '</div>';
	}

	/**
	 * Export leads CSV.
	 */
	public static function export_leads() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_export_leads' );
		global $wpdb;
		$table = $wpdb->prefix . 'slcf_leads';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		self::send_csv( 'leads-' . gmdate( 'Y-m-d' ) . '.csv', array( 'name', 'email', 'phone', 'funnel', 'date', 'answers', 'source', 'medium', 'campaign' ), array_map(
			function ( $r ) {
				$d   = json_decode( (string) $r['data'], true );
				$ans = array();
				foreach ( ( ! empty( $d['answers'] ) && is_array( $d['answers'] ) ) ? $d['answers'] : array() as $q => $a ) {
					$ans[] = $q . ': ' . $a;
				}
				$src = ( ! empty( $d['source'] ) && is_array( $d['source'] ) ) ? $d['source'] : array();
				return array( $r['name'], $r['email'], $r['phone'], get_the_title( (int) $r['funnel_id'] ), $r['created_at'], implode( ' | ', $ans ), isset( $src['source'] ) ? $src['source'] : '', isset( $src['medium'] ) ? $src['medium'] : '', isset( $src['campaign'] ) ? $src['campaign'] : '' );
			},
			(array) $rows
		) );
	}

	/**
	 * Output a CSV download (cells starting with = + - @ are escaped).
	 *
	 * @param string $filename Name.
	 * @param array  $head     Header.
	 * @param array  $rows     Rows.
	 */
	public static function send_csv( $filename, $head, $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, $head );
		foreach ( $rows as $row ) {
			$row = array_map(
				function ( $c ) {
					$c = (string) $c;
					return preg_match( '/^[=+\-@]/', $c ) ? "'" . $c : $c;
				},
				$row
			);
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Delete a lead.
	 */
	public static function delete_lead() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_delete_lead_' . $id );
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'slcf_leads', array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::redirect( admin_url( 'admin.php?page=slcf-leads' ), 'deleted' );
	}
}
