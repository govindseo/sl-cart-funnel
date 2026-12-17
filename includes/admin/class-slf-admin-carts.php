<?php
/**
 * Cart Recovery admin: overview, carts list, email automation, settings.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin carts.
 */
class SLCF_Admin_Carts {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_slcf_cart_action', array( __CLASS__, 'cart_action' ) );
		add_action( 'admin_post_slcf_save_email', array( __CLASS__, 'save_email' ) );
		add_action( 'admin_post_slcf_email_action', array( __CLASS__, 'email_action' ) );
		add_action( 'admin_post_slcf_export_carts', array( __CLASS__, 'export' ) );
		add_action( 'wp_ajax_slcf_email_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_slcf_email_products', array( __CLASS__, 'ajax_products' ) );
		add_action( 'admin_post_slcf_test_address', array( __CLASS__, 'save_test_address' ) );
		add_action( 'admin_post_slcf_cart_mail', array( __CLASS__, 'cart_mail' ) );
	}

	/**
	 * Base URL.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private static function url( $tab = '' ) {
		return admin_url( 'admin.php?page=slcf-carts' . ( $tab ? '&tab=' . $tab : '' ) );
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'tracking'  => __( 'In progress', 'sl-cart-funnel' ),
			'abandoned' => __( 'Abandoned', 'sl-cart-funnel' ),
			'recovered' => __( 'Recovered', 'sl-cart-funnel' ),
			'lost'      => __( 'Lost', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Stats for a range.
	 *
	 * @param string $from UTC.
	 * @param string $to   UTC.
	 * @return array
	 */
	public static function stats( $from, $to ) {
		global $wpdb;
		$table = SLCF_Cart_Recovery::table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$r = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(status IN ('abandoned','lost')) AS abandoned,
					SUM(CASE WHEN status IN ('abandoned','lost') THEN cart_total ELSE 0 END) AS abandoned_value,
					SUM(status = 'recovered') AS recovered,
					SUM(CASE WHEN status = 'recovered' THEN cart_total ELSE 0 END) AS recovered_value
				FROM {$table} WHERE created_at BETWEEN %s AND %s",
				$from,
				$to
			),
			ARRAY_A
		);
		$sent = $wpdb->get_col( $wpdb->prepare( "SELECT sent_emails FROM {$table} WHERE created_at BETWEEN %s AND %s AND sent_emails <> '[]'", $from, $to ) );
		// phpcs:enable
		$emails = 0;
		foreach ( (array) $sent as $s ) {
			$emails += count( (array) json_decode( (string) $s, true ) );
		}
		$out           = array_map( 'floatval', wp_parse_args( (array) $r, array( 'abandoned' => 0, 'abandoned_value' => 0, 'recovered' => 0, 'recovered_value' => 0 ) ) );
		$out['emails'] = $emails;
		$base          = $out['abandoned'] + $out['recovered'];
		$out['rate']   = $base > 0 ? 100 * $out['recovered'] / $base : 0;
		return $out;
	}

	/**
	 * Page router.
	 */
	public static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'campaigns';
		$tabs = array(
			'campaigns' => __( 'Campaigns', 'sl-cart-funnel' ),
			'emails'    => __( 'Automations', 'sl-cart-funnel' ),
			'carts'     => __( 'Abandoned carts', 'sl-cart-funnel' ),
			'templates' => __( 'Templates', 'sl-cart-funnel' ),
			'settings'  => __( 'Settings', 'sl-cart-funnel' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'campaigns';
		}
		echo '<div class="wrap slf-wrap">';
		SLCF_Admin::header( 'slcf-carts' );
		echo '<div class="slf-page-head"><h1 class="slf-h1">' . esc_html__( 'Mail Marketing', 'sl-cart-funnel' ) . '</h1>';
		echo '</div>';
		if ( in_array( $tab, array( 'emails', 'carts' ), true ) && ! SLCF_Helper::module( 'cart_recovery' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Cart recovery is switched off.', 'sl-cart-funnel' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=slcf-settings&tab=features' ) ) . '">' . esc_html__( 'Turn it on', 'sl-cart-funnel' ) . '</a></p></div>';
		}
		echo '<nav class="slf-subtabs">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="' . ( $k === $tab ? 'is-active' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'campaigns' === $tab ) {
			SLCF_Admin_Mail::tab_campaigns();
		} elseif ( 'templates' === $tab ) {
			SLCF_Admin_Mail::tab_templates();
		} else {
			call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		}
		echo '</div>';
	}

	/**
	 * Carts tab.
	 */
	private static function tab_carts() {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$one = isset( $_GET['cart'] ) ? absint( $_GET['cart'] ) : 0;
		if ( $one ) {
			self::cart_view( $one );
			return;
		}
		list( $from, $to ) = SLCF_Analytics::request_range();
		$st                = self::stats( $from, $to );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
		$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$table = SLCF_Cart_Recovery::table();
		$where = $wpdb->prepare( 'created_at BETWEEN %s AND %s', $from, $to );
		if ( isset( self::statuses()[ $status ] ) ) {
			$where .= $wpdb->prepare( ' AND status = %s', $status );
		}
		if ( $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND (email LIKE %s OR phone LIKE %s OR first_name LIKE %s OR last_name LIKE %s)', $like, $like, $like, $like );
		}
		$per = SLCF_Admin::per_page( 'carts', 20 );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) );
		// phpcs:enable
		$templates = SLCF_Cart_Recovery::templates( true );
		$names     = array();
		foreach ( SLCF_Cart_Recovery::templates() as $tpl ) {
			$names[ $tpl['id'] ] = $tpl['name'];
		}

		SLCF_Admin::range_form( 'slcf-carts', array( 'tab' => 'carts' ) );
		echo '<div class="slf-grid slf-grid-5">';
		SLCF_Admin::card( __( 'Recoverable revenue', 'sl-cart-funnel' ), wc_price( $st['abandoned_value'] ), sprintf( /* translators: %d: count */ _n( '%d abandoned cart', '%d abandoned carts', (int) $st['abandoned'], 'sl-cart-funnel' ), (int) $st['abandoned'] ) );
		SLCF_Admin::card( __( 'Recovered revenue', 'sl-cart-funnel' ), wc_price( $st['recovered_value'] ), sprintf( /* translators: %d: count */ _n( '%d order', '%d orders', (int) $st['recovered'], 'sl-cart-funnel' ), (int) $st['recovered'] ) );
		SLCF_Admin::card( __( 'Recovery rate', 'sl-cart-funnel' ), number_format_i18n( $st['rate'], 1 ) . '%' );
		SLCF_Admin::card( __( 'Emails sent', 'sl-cart-funnel' ), number_format_i18n( $st['emails'] ) );
		SLCF_Admin::card( __( 'Active emails', 'sl-cart-funnel' ), number_format_i18n( count( $templates ) ), __( 'in the automation', 'sl-cart-funnel' ) );
		echo '</div>';
		?>
		<div class="slf-card slf-card-flush">
			<div class="slf-table-tools">
				<span class="slf-filters">
					<a class="<?php echo '' === $status ? 'is-active' : ''; ?>" href="<?php echo esc_url( remove_query_arg( array( 'status', 'paged' ) ) ); ?>"><?php esc_html_e( 'All', 'sl-cart-funnel' ); ?></a>
					<?php foreach ( self::statuses() as $k => $label ) : ?>
						<a class="<?php echo $k === $status ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', $k, remove_query_arg( 'paged' ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</span>
				<span>
					<form method="get" class="slf-inline">
						<input type="hidden" name="page" value="slcf-carts" />
						<input type="hidden" name="tab" value="carts" />
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search email, phone or name', 'sl-cart-funnel' ); ?>" />
					</form>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_export_carts' ), 'slcf_export_carts' ) ); ?>"><?php esc_html_e( 'Export CSV', 'sl-cart-funnel' ); ?></a>
				</span>
			</div>
			<div class="slf-table-scroll"><table class="slf-table widefat slf-carts-table">
				<thead><tr>
					<th><?php esc_html_e( 'Checkout', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Date', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Items', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Email status', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Recovery status', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Total', 'sl-cart-funnel' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7" class="slf-empty"><?php esc_html_e( 'No carts yet. Carts are saved as soon as a visitor types an email or phone number on the checkout.', 'sl-cart-funnel' ); ?></td></tr>
				<?php endif; ?>
				<?php
				$n_tpl = count(
					array_filter(
						(array) SLCF_Cart_Recovery::templates(),
						function ( $t ) {
							return ! empty( $t['enabled'] );
						}
					)
				);
				foreach ( (array) $rows as $r ) :
					$sent  = (array) json_decode( (string) $r->sent_emails, true );
					$items = 0;
					foreach ( (array) json_decode( (string) $r->cart_contents, true ) as $it ) {
						$items += isset( $it['quantity'] ) ? (int) $it['quantity'] : 1;
					}
					$view = add_query_arg( array( 'page' => 'slcf-carts', 'tab' => 'carts', 'cart' => $r->id ), admin_url( 'admin.php' ) );
					$name = trim( $r->first_name . ' ' . $r->last_name );
					$rec  = array(
						'recovered'  => array( 'slf-cart-recovered', __( 'Recovered', 'sl-cart-funnel' ) ),
						'lost'       => array( 'slf-cart-lost', __( 'Lost', 'sl-cart-funnel' ) ),
						'abandoned'  => array( 'slf-cart-abandoned', __( 'Not recovered', 'sl-cart-funnel' ) ),
					);
					$rs   = isset( $rec[ $r->status ] ) ? $rec[ $r->status ] : array( 'slf-cart-tracking', __( 'In progress', 'sl-cart-funnel' ) );
					?>
					<tr class="slf-click-row" data-href="<?php echo esc_url( $view ); ?>">
						<td><a href="<?php echo esc_url( $view ); ?>"><strong>#<?php echo esc_html( $r->id ); ?></strong></a></td>
						<td class="slf-cust">
							<strong><?php echo esc_html( '' !== $name ? $name : __( 'Guest', 'sl-cart-funnel' ) ); ?></strong>
							<?php if ( $r->email || $r->phone ) : ?>
								<span><?php echo esc_html( $r->email ? $r->email : $r->phone ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( get_date_from_gmt( $r->created_at, 'M j, g:i a' ) ); ?></td>
						<td class="num"><?php echo esc_html( $items ); ?></td>
						<td>
							<?php if ( $sent ) : ?>
								<span class="slf-badge slf-mail-sent">
								<?php
								echo esc_html(
									$n_tpl > 0
										/* translators: 1: sent, 2: total emails */
										? sprintf( __( 'Sent %1$d of %2$d', 'sl-cart-funnel' ), min( count( $sent ), max( $n_tpl, count( $sent ) ) ), max( $n_tpl, count( $sent ) ) )
										: __( 'Sent', 'sl-cart-funnel' )
								);
								?>
								</span>
							<?php elseif ( $r->unsubscribed ) : ?>
								<span class="slf-badge"><?php esc_html_e( 'Stopped', 'sl-cart-funnel' ); ?></span>
							<?php else : ?>
								<span class="slf-badge slf-mail-none"><?php esc_html_e( 'Not sent', 'sl-cart-funnel' ); ?></span>
							<?php endif; ?>
						</td>
						<td><span class="slf-badge <?php echo esc_attr( $rs[0] ); ?>"><?php echo esc_html( $rs[1] ); ?></span></td>
						<td class="num"><?php echo wp_kses_post( wc_price( $r->cart_total, array( 'currency' => $r->currency ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<div class="slf-table-foot"><?php SLCF_Admin::per_page_picker( $total, $per, $paged ); ?><?php SLCF_Admin::pagination( $total, $per, $paged ); ?></div>
		</div>
		<p class="description"><?php esc_html_e( 'A cart is marked abandoned when the customer leaves the checkout without ordering. It becomes "Recovered" when they come back and complete the order.', 'sl-cart-funnel' ); ?></p>
		<?php
	}

	/**
	 * Email automation tab.
	 */
	private static function tab_emails() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit = isset( $_GET['email'] ) ? sanitize_key( $_GET['email'] ) : '';
		if ( $edit ) {
			self::email_editor( $edit );
			return;
		}
		$templates = SLCF_Cart_Recovery::templates();
		?>
		<div class="slf-page-head">
			<p class="slf-intro"><?php esc_html_e( 'These emails are sent in order after a cart is abandoned. Each one waits for its delay, counted from the moment the cart was abandoned. Emails stop as soon as the customer orders or unsubscribes.', 'sl-cart-funnel' ); ?></p>
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'email', 'new', self::url( 'emails' ) ) ); ?>"><?php esc_html_e( '+ Add email', 'sl-cart-funnel' ); ?></a>
		</div>
		<div class="slf-timeline">
			<div class="slf-timeline-start"><span class="dashicons dashicons-cart"></span> <?php echo esc_html( sprintf( /* translators: %d: minutes */ __( 'Cart abandoned (no order %d minutes after the customer left the checkout)', 'sl-cart-funnel' ), (int) SLCF_Helper::setting( 'cart_cutoff', 15 ) ) ); ?></div>
			<?php if ( ! $templates ) : ?>
				<div class="slf-card"><?php esc_html_e( 'No emails yet.', 'sl-cart-funnel' ); ?></div>
			<?php endif; ?>
			<?php
			foreach ( $templates as $t ) :
				$nonce = wp_create_nonce( 'slcf_email_action_' . $t['id'] );
				$act   = function ( $do ) use ( $t, $nonce ) {
					return admin_url( 'admin-post.php?action=slcf_email_action&do=' . $do . '&email=' . rawurlencode( $t['id'] ) . '&_wpnonce=' . $nonce );
				};
				?>
				<div class="slf-card slf-email-card <?php echo empty( $t['enabled'] ) ? 'is-off' : ''; ?>">
					<div class="slf-email-delay"><?php echo esc_html( self::delay_label( (int) $t['delay'], $t['delay_unit'] ) ); ?></div>
					<div class="slf-email-main">
						<strong><?php echo esc_html( $t['name'] ); ?></strong>
						<span class="slf-muted"><?php esc_html_e( 'Subject:', 'sl-cart-funnel' ); ?> <?php echo esc_html( $t['subject'] ); ?></span>
						<span>
							<?php if ( ! empty( $t['coupon'] ) ) : ?>
								<span class="slf-badge slf-badge-green"><?php echo esc_html( sprintf( /* translators: %s: discount */ __( 'Coupon: %s', 'sl-cart-funnel' ), 'percent' === $t['coupon_type'] ? $t['coupon_value'] . '%' : html_entity_decode( wp_strip_all_tags( wc_price( $t['coupon_value'] ) ), ENT_QUOTES, 'UTF-8' ) ) ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== (string) $t['min_total'] ) : ?>
								<span class="slf-badge"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( 'Cart total at least %s', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( $t['min_total'] ) ), ENT_QUOTES, 'UTF-8' ) ) ); ?></span>
							<?php endif; ?>
							<span class="slf-badge"><?php echo esc_html( 'builder' === ( isset( $t['design'] ) ? $t['design'] : 'woo' ) ? __( 'Drag and drop design', 'sl-cart-funnel' ) : ( 'plain' === ( isset( $t['design'] ) ? $t['design'] : 'woo' ) ? __( 'Plain email', 'sl-cart-funnel' ) : __( 'Store email style', 'sl-cart-funnel' ) ) ); ?></span>
						</span>
						<?php
						$es   = SLCF_Cart_Recovery::stats_for( $t['id'] );
						$pct  = function ( $a, $b ) {
							return $b ? round( 100 * $a / $b ) . '%' : '-';
						};
						?>
						<span class="slf-email-stats">
							<span><b><?php echo esc_html( number_format_i18n( $es['sent'] ) ); ?></b> <?php esc_html_e( 'sent', 'sl-cart-funnel' ); ?></span>
							<span><b><?php echo esc_html( $pct( $es['opens'], $es['sent'] ) ); ?></b> <?php esc_html_e( 'opened', 'sl-cart-funnel' ); ?></span>
							<span><b><?php echo esc_html( $pct( $es['clicks'], $es['sent'] ) ); ?></b> <?php esc_html_e( 'clicked', 'sl-cart-funnel' ); ?></span>
							<span><b><?php echo esc_html( number_format_i18n( $es['orders'] ) ); ?></b> <?php esc_html_e( 'orders', 'sl-cart-funnel' ); ?></span>
							<span><b><?php echo wp_kses_post( wc_price( $es['revenue'] ) ); ?></b> <?php esc_html_e( 'recovered', 'sl-cart-funnel' ); ?></span>
						</span>
					</div>
					<div class="slf-email-actions">
						<a href="<?php echo esc_url( $act( 'toggle' ) ); ?>" class="slf-switch <?php echo ! empty( $t['enabled'] ) ? 'is-on' : ''; ?>"><span></span><?php echo ! empty( $t['enabled'] ) ? esc_html__( 'On', 'sl-cart-funnel' ) : esc_html__( 'Off', 'sl-cart-funnel' ); ?></a>
						<a class="button" href="<?php echo esc_url( add_query_arg( 'email', $t['id'], self::url( 'emails' ) ) ); ?>"><?php esc_html_e( 'Edit', 'sl-cart-funnel' ); ?></a>
						<a class="button" href="<?php echo esc_url( $act( 'test' ) ); ?>"><?php esc_html_e( 'Send test', 'sl-cart-funnel' ); ?></a>
						<a class="button" href="<?php echo esc_url( $act( 'duplicate' ) ); ?>"><?php esc_html_e( 'Duplicate', 'sl-cart-funnel' ); ?></a>
						<a class="button-link slf-danger" data-confirm href="<?php echo esc_url( $act( 'delete' ) ); ?>"><?php esc_html_e( 'Delete', 'sl-cart-funnel' ); ?></a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="slf-email-foot">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-test-to">
				<?php wp_nonce_field( 'slcf_test_address' ); ?>
				<input type="hidden" name="action" value="slcf_test_address" />
				<label for="slf-test-to"><?php esc_html_e( 'Send test emails to', 'sl-cart-funnel' ); ?></label>
				<input type="email" id="slf-test-to" name="test_to" required value="<?php echo esc_attr( self::test_address() ); ?>" />
				<button class="button"><?php esc_html_e( 'Save', 'sl-cart-funnel' ); ?></button>
				<span class="description"><?php esc_html_e( 'Any address you like. Tests use your latest saved cart (or sample data).', 'sl-cart-funnel' ); ?></span>
			</form>
			<a class="slf-restore" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_email_action&do=restore&email=all' ), 'slcf_email_action_all' ) ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Replace all emails above with the recommended 3-email sequence? Your current emails will be removed.', 'sl-cart-funnel' ) ); ?>');"><?php esc_html_e( 'Use the recommended 3-email sequence', 'sl-cart-funnel' ); ?></a>
		</div>
		<?php
	}

	/**
	 * One abandoned checkout: customer, cart, timeline and actions.
	 *
	 * @param int $id Cart id.
	 */
	private static function cart_view( $id ) {
		$r = SLCF_Cart_Recovery::get( $id );
		echo '<p><a href="' . esc_url( self::url( 'carts' ) ) . '">&larr; ' . esc_html__( 'All abandoned carts', 'sl-cart-funnel' ) . '</a></p>';
		if ( ! $r ) {
			echo '<div class="slf-card">' . esc_html__( 'Cart not found.', 'sl-cart-funnel' ) . '</div>';
			return;
		}
		$names = array();
		foreach ( SLCF_Cart_Recovery::templates() as $t ) {
			$names[ $t['id'] ] = $t['name'];
		}
		$label = function ( $tid ) use ( $names ) {
			return isset( $names[ $tid ] ) ? $names[ $tid ] : ( is_numeric( $tid ) ? sprintf( /* translators: %d: number */ __( 'Email %d', 'sl-cart-funnel' ), (int) $tid ) : $tid );
		};
		$sent      = (array) json_decode( (string) $r->sent_emails, true );
		$elog      = isset( $r->email_log ) ? (array) json_decode( (string) $r->email_log, true ) : array();
		$templates = SLCF_Cart_Recovery::templates( true );
		$order     = ( 'recovered' === $r->status && $r->order_id ) ? wc_get_order( $r->order_id ) : null;
		$by        = $order ? (string) $order->get_meta( '_slcf_recovered_by_email' ) : '';
		$nonce     = wp_create_nonce( 'slcf_cart_action_' . $r->id );
		$act       = function ( $do ) use ( $r, $nonce ) {
			return admin_url( 'admin-post.php?action=slcf_cart_action&do=' . $do . '&id=' . $r->id . '&_wpnonce=' . $nonce );
		};
		$wa        = SLCF_Cart_Recovery::whatsapp_url( $r );
		$rec       = array(
			'recovered' => __( 'Recovered', 'sl-cart-funnel' ),
			'lost'      => __( 'Lost', 'sl-cart-funnel' ),
			'abandoned' => __( 'Not recovered', 'sl-cart-funnel' ),
		);
		$fmt       = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$timeline  = array( array( strtotime( $r->created_at . ' UTC' ), __( 'Checkout started', 'sl-cart-funnel' ), '' ) );
		if ( $r->abandoned_at ) {
			$timeline[] = array( strtotime( $r->abandoned_at . ' UTC' ), __( 'Left the checkout (abandoned)', 'sl-cart-funnel' ), '' );
		}
		$logged = array();
		foreach ( $elog as $e ) {
			if ( ! empty( $e['at'] ) ) {
				$timeline[] = array( (int) $e['at'], sprintf( /* translators: %s: email name */ __( 'Email sent: %s', 'sl-cart-funnel' ), ! empty( $e['name'] ) ? $e['name'] : $label( $e['id'] ) ), ! empty( $e['subject'] ) ? $e['subject'] : '' );
				$logged[]   = isset( $e['id'] ) ? $e['id'] : '';
			}
		}
		foreach ( $sent as $tid ) {
			if ( ! in_array( $tid, $logged, true ) ) {
				$timeline[] = array( 0, sprintf( /* translators: %s: email name */ __( 'Email sent: %s', 'sl-cart-funnel' ), $label( $tid ) ), '' );
			}
		}
		if ( $order && $order->get_date_created() ) {
			$timeline[] = array( $order->get_date_created()->getTimestamp(), sprintf( /* translators: %s: order */ __( 'Order #%s placed', 'sl-cart-funnel' ), $order->get_order_number() ), $by ? sprintf( /* translators: %s: email */ __( 'After clicking %s', 'sl-cart-funnel' ), $label( $by ) ) : '' );
		}
		usort(
			$timeline,
			function ( $a, $b ) {
				return ( $a[0] ? $a[0] : PHP_INT_MAX ) <=> ( $b[0] ? $b[0] : PHP_INT_MAX );
			}
		);
		?>
		<div class="slf-order-head">
			<h2><?php echo esc_html( sprintf( /* translators: %d: id */ __( 'Checkout #%d', 'sl-cart-funnel' ), $r->id ) ); ?>
				<span class="slf-badge slf-cart-<?php echo esc_attr( $r->status ); ?>"><?php echo esc_html( isset( $rec[ $r->status ] ) ? $rec[ $r->status ] : __( 'In progress', 'sl-cart-funnel' ) ); ?></span>
				<span class="slf-badge <?php echo $sent ? 'slf-mail-sent' : 'slf-mail-none'; ?>"><?php echo $sent ? esc_html__( 'Email sent', 'sl-cart-funnel' ) : esc_html__( 'Email not sent', 'sl-cart-funnel' ); ?></span>
			</h2>
			<span class="slf-muted"><?php echo esc_html( get_date_from_gmt( $r->created_at, $fmt ) ); ?></span>
			<span class="slf-head-actions">
				<button type="button" class="button slf-copy" data-copy="<?php echo esc_attr( SLCF_Cart_Recovery::recovery_url( $r ) ); ?>"><?php esc_html_e( 'Copy recovery link', 'sl-cart-funnel' ); ?></button>
				<?php if ( $wa ) : ?><a class="button" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'WhatsApp', 'sl-cart-funnel' ); ?></a><?php endif; ?>
			</span>
		</div>
		<div class="slf-grid slf-grid-main">
			<div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Cart', 'sl-cart-funnel' ); ?></h3>
					<?php echo SLCF_Email_Builder::products_table( $r, array( 'image' => 1, 'qty' => 1, 'price' => 1, 'total' => 1 ), SLCF_Email_Builder::default_style() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping. ?>
				</div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Timeline', 'sl-cart-funnel' ); ?></h3>
					<ol class="slf-journey">
						<?php foreach ( $timeline as $tl ) : ?>
							<li class="<?php echo false !== strpos( $tl[1], '#' ) ? 'slf-journey-conversion' : ''; ?>">
								<span class="slf-journey-time"><?php echo $tl[0] ? esc_html( wp_date( 'M j, g:i a', $tl[0] ) ) : '-'; ?></span>
								<strong><?php echo esc_html( $tl[1] ); ?></strong>
								<?php if ( $tl[2] ) : ?><span class="slf-muted"><?php echo esc_html( $tl[2] ); ?></span><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ol>
					<p class="slf-muted"><?php echo esc_html( sprintf( /* translators: %d: clicks */ _n( 'The recovery link was clicked %d time.', 'The recovery link was clicked %d times.', (int) $r->clicks, 'sl-cart-funnel' ), (int) $r->clicks ) ); ?></p>
				</div>
				<?php if ( $r->email && ! $r->unsubscribed && 'recovered' !== $r->status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-card">
						<h3><?php esc_html_e( 'Send a personal email', 'sl-cart-funnel' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Write to this customer yourself. The cart and a button back to the checkout are added below your message.', 'sl-cart-funnel' ); ?></p>
						<?php wp_nonce_field( 'slcf_cart_mail_' . $r->id ); ?>
						<input type="hidden" name="action" value="slcf_cart_mail" />
						<input type="hidden" name="id" value="<?php echo esc_attr( $r->id ); ?>" />
						<p><input type="text" name="subject" class="large-text" required value="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( '%s, can I help with your order?', 'sl-cart-funnel' ), $r->first_name ? $r->first_name : __( 'Hi', 'sl-cart-funnel' ) ) ); ?>" /></p>
						<p><textarea name="message" class="large-text" rows="6" required><?php echo esc_textarea( sprintf( /* translators: 1: name 2: store */ __( "Hi %1\$s,\n\nI saw you were about to order but did not finish. Is there anything I can help with?\n\nThanks,\n%2\$s", 'sl-cart-funnel' ), $r->first_name ? $r->first_name : '', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ); ?></textarea></p>
						<p><label><input type="checkbox" name="with_cart" value="1" checked /> <?php esc_html_e( 'Add the cart and the "Complete my order" button', 'sl-cart-funnel' ); ?></label></p>
						<p><button class="button button-primary"><?php esc_html_e( 'Send email', 'sl-cart-funnel' ); ?></button></p>
					</form>
				<?php endif; ?>
			</div>
			<div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Customer', 'sl-cart-funnel' ); ?></h3>
					<p><strong><?php echo esc_html( trim( $r->first_name . ' ' . $r->last_name ) ? trim( $r->first_name . ' ' . $r->last_name ) : '-' ); ?></strong><br>
					<?php if ( $r->email ) : ?><a href="mailto:<?php echo esc_attr( $r->email ); ?>"><?php echo esc_html( $r->email ); ?></a><br><?php endif; ?>
					<?php echo esc_html( $r->phone ); ?></p>
					<?php if ( $r->unsubscribed ) : ?><p><span class="slf-badge"><?php esc_html_e( 'Unsubscribed from these emails', 'sl-cart-funnel' ); ?></span></p><?php endif; ?>
				</div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Recovery report', 'sl-cart-funnel' ); ?></h3>
					<dl class="slf-detail slf-detail-1">
						<div><dt><?php esc_html_e( 'Automation emails sent', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( sprintf( /* translators: 1: sent 2: total */ __( '%1$d of %2$d', 'sl-cart-funnel' ), count( array_filter( $sent, 'is_scalar' ) ), max( count( $sent ), count( $templates ) ) ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Link clicks', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $r->clicks ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Coupon', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( $r->coupon_code ? $r->coupon_code : '-' ); ?></dd></div>
						<?php if ( $order ) : ?>
							<div><dt><?php esc_html_e( 'Recovered order', 'sl-cart-funnel' ); ?></dt><dd><a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-analytics&tab=orders&order=' . $order->get_id() ) ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a> <?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Recovered by', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( $by ? $label( $by ) : ( $sent ? __( 'Came back on their own after the emails', 'sl-cart-funnel' ) : __( 'Came back on their own', 'sl-cart-funnel' ) ) ); ?></dd></div>
						<?php endif; ?>
					</dl>
				</div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Actions', 'sl-cart-funnel' ); ?></h3>
					<p class="slf-stack">
						<?php if ( in_array( $r->status, array( 'abandoned', 'lost' ), true ) && $r->email && ! $r->unsubscribed && count( $sent ) < count( $templates ) ) : ?>
							<a class="button" href="<?php echo esc_url( $act( 'send_next' ) ); ?>"><?php esc_html_e( 'Send the next automation email now', 'sl-cart-funnel' ); ?></a>
						<?php endif; ?>
						<?php if ( ! $r->unsubscribed && 'recovered' !== $r->status ) : ?>
							<a class="button" href="<?php echo esc_url( $act( 'unsubscribe' ) ); ?>"><?php esc_html_e( 'Stop automation emails', 'sl-cart-funnel' ); ?></a>
						<?php endif; ?>
						<a class="button slf-danger" data-confirm href="<?php echo esc_url( $act( 'delete' ) ); ?>"><?php esc_html_e( 'Delete this cart', 'sl-cart-funnel' ); ?></a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Send a personal email to one cart.
	 */
	public static function cart_mail() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_cart_mail_' . $id );
		$row  = SLCF_Cart_Recovery::get( $id );
		$back = add_query_arg( array( 'page' => 'slcf-carts', 'tab' => 'carts', 'cart' => $id ), admin_url( 'admin.php' ) );
		if ( ! $row || ! is_email( $row->email ) ) {
			SLCF_Admin::redirect( $back, 'error' );
		}
		$types  = SLCF_Email_Builder::block_types();
		$blocks = array(
			array( 'type' => 'logo', 'props' => array_merge( $types['logo']['props'], array( 'align' => 'left' ) ) ),
			array( 'type' => 'text', 'props' => array_merge( $types['text']['props'], array( 'text' => isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '' ) ) ),
		);
		if ( ! empty( $_POST['with_cart'] ) ) {
			$blocks[] = array( 'type' => 'products', 'props' => $types['products']['props'] );
			$blocks[] = array( 'type' => 'button', 'props' => $types['button']['props'] );
		}
		$blocks[] = array( 'type' => 'footer', 'props' => $types['footer']['props'] );
		$tpl      = array(
			'id'      => '',
			'name'    => __( 'Personal email', 'sl-cart-funnel' ),
			'subject' => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
			'heading' => '',
			'body'    => '',
			'design'  => 'builder',
			'blocks'  => $blocks,
			'style'   => SLCF_Email_Builder::default_style(),
			'coupon'  => 0,
		);
		$ok = SLCF_Cart_Recovery::send_email( $row, $tpl, '', true );
		SLCF_Admin::redirect( $back, $ok ? 'sent' : 'notsent' );
	}

	/**
	 * Where test emails go for the current user.
	 *
	 * @return string
	 */
	public static function test_address() {
		$to = (string) get_user_meta( get_current_user_id(), 'slcf_test_email', true );
		return is_email( $to ) ? $to : wp_get_current_user()->user_email;
	}

	/**
	 * Save the test address.
	 */
	public static function save_test_address() {
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_test_address' );
		$to = isset( $_POST['test_to'] ) ? sanitize_email( wp_unslash( $_POST['test_to'] ) ) : '';
		if ( is_email( $to ) ) {
			update_user_meta( get_current_user_id(), 'slcf_test_email', $to );
		}
		SLCF_Admin::redirect( self::url( 'emails' ), 'saved' );
	}

	/**
	 * "After 2 hours" style label.
	 *
	 * @param int    $n    Number.
	 * @param string $unit Unit.
	 * @return string
	 */
	private static function delay_label( $n, $unit ) {
		if ( 'minute' === $unit ) {
			/* translators: %d: minutes */
			return sprintf( _n( 'After %d minute', 'After %d minutes', $n, 'sl-cart-funnel' ), $n );
		}
		if ( 'day' === $unit ) {
			/* translators: %d: days */
			return sprintf( _n( 'After %d day', 'After %d days', $n, 'sl-cart-funnel' ), $n );
		}
		/* translators: %d: hours */
		return sprintf( _n( 'After %d hour', 'After %d hours', $n, 'sl-cart-funnel' ), $n );
	}

	/**
	 * Find a template.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	private static function find_template( $id ) {
		foreach ( (array) get_option( 'slcf_cart_emails', array() ) as $t ) {
			if ( isset( $t['id'] ) && $t['id'] === $id ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * "New email" chooser: ready designs, build your own, or a plain email.
	 */
	private static function email_chooser() {
		$base  = add_query_arg( 'email', 'new', self::url( 'emails' ) );
		$modes = array(
			'blank'  => array( __( 'Design from scratch', 'sl-cart-funnel' ), __( 'Drag and drop blocks: logo, text, products, coupon, button and more.', 'sl-cart-funnel' ) ),
			'plain'  => array( __( 'Plain email, no template', 'sl-cart-funnel' ), __( 'Write it like a normal email. Nothing else is added.', 'sl-cart-funnel' ) ),
			'woo'    => array( __( 'Store email style', 'sl-cart-funnel' ), __( 'Your message inside the same header and footer as your WooCommerce emails.', 'sl-cart-funnel' ) ),
		);
		?>
		<p><a href="<?php echo esc_url( self::url( 'emails' ) ); ?>">&larr; <?php esc_html_e( 'All emails', 'sl-cart-funnel' ); ?></a></p>
		<h2 class="slf-h2"><?php esc_html_e( 'Start with a ready design', 'sl-cart-funnel' ); ?></h2>
		<div class="slf-starters">
			<?php foreach ( SLCF_Email_Builder::starters() as $key => $st ) : ?>
				<a class="slf-starter" href="<?php echo esc_url( add_query_arg( 'start', $key, $base ) ); ?>">
					<span class="slf-starter-mode"><?php echo 'plain' === $st['design'] ? esc_html__( 'Plain', 'sl-cart-funnel' ) : esc_html__( 'Designed', 'sl-cart-funnel' ); ?></span>
					<strong><?php echo esc_html( $st['name'] ); ?></strong>
					<span><?php echo esc_html( $st['desc'] ); ?></span>
					<em><?php echo esc_html( self::delay_label( (int) $st['delay'], $st['unit'] ) ); ?><?php echo ! empty( $st['coupon'] ) ? ' &middot; ' . esc_html__( 'with coupon', 'sl-cart-funnel' ) : ''; ?></em>
				</a>
			<?php endforeach; ?>
		</div>
		<h2 class="slf-h2"><?php esc_html_e( 'Or start empty', 'sl-cart-funnel' ); ?></h2>
		<div class="slf-starters">
			<?php foreach ( $modes as $key => $m ) : ?>
				<a class="slf-starter is-empty" href="<?php echo esc_url( add_query_arg( 'start', $key, $base ) ); ?>">
					<strong><?php echo esc_html( $m[0] ); ?></strong>
					<span><?php echo esc_html( $m[1] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Email editor.
	 *
	 * @param string $id Template id or "new".
	 */
	private static function email_editor( $id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$start = isset( $_GET['start'] ) ? sanitize_key( $_GET['start'] ) : '';
		if ( 'new' === $id && ! $start ) {
			self::email_chooser();
			return;
		}
		$t        = 'new' === $id ? null : self::find_template( $id );
		$starter  = array();
		$starters = SLCF_Email_Builder::starters();
		if ( ! $t && isset( $starters[ $start ] ) ) {
			$st      = $starters[ $start ];
			$starter = array(
				'name'       => $st['name'],
				'subject'    => $st['subject'],
				'design'     => $st['design'],
				'blocks'     => isset( $st['blocks'] ) ? $st['blocks'] : array(),
				'body'       => isset( $st['body'] ) ? $st['body'] : '',
				'delay'      => $st['delay'],
				'delay_unit' => $st['unit'],
				'coupon'     => $st['coupon'],
			);
		} elseif ( ! $t && in_array( $start, array( 'blank', 'plain', 'woo' ), true ) ) {
			$starter = array( 'design' => 'blank' === $start ? 'builder' : $start );
			if ( 'blank' === $start ) {
				$types             = SLCF_Email_Builder::block_types();
				$starter['blocks'] = array(
					array( 'type' => 'logo', 'props' => $types['logo']['props'] ),
					array( 'type' => 'heading', 'props' => $types['heading']['props'] ),
					array( 'type' => 'text', 'props' => $types['text']['props'] ),
					array( 'type' => 'button', 'props' => $types['button']['props'] ),
					array( 'type' => 'footer', 'props' => $types['footer']['props'] ),
				);
			} elseif ( 'plain' === $start ) {
				$starter['body'] = "Hi {{customer.firstname}},\n\nYou left {{cart.product.names}} in your cart. You can finish your order here: {{cart.checkout_url}}\n\nThanks,\n{{site.title}}\n\n{{cart.unsubscribe}}";
			}
		}
		$t = wp_parse_args(
			$t ? $t : $starter,
			array(
				'id'           => 'new',
				'enabled'      => 1,
				'name'         => '',
				'subject'      => '',
				'heading'      => '',
				'body'         => "Hi {{customer.firstname}},\n\n{{cart.product.table}}\n\n<a href=\"{{cart.checkout_url}}\" style=\"display:inline-block;background:#2563eb;color:#ffffff;padding:12px 26px;border-radius:6px;text-decoration:none;font-weight:bold;\">Complete your order</a>\n\n<small>{{cart.unsubscribe}}</small>",
				'delay'        => 1,
				'delay_unit'   => 'hour',
				'min_total'    => '',
				'coupon'       => 0,
				'coupon_type'  => 'percent',
				'coupon_value' => 10,
				'coupon_days'  => 2,
				'design'       => 'woo',
				'blocks'       => array(),
				'style'        => array(),
				'preheader'    => '',
			)
		);
		$style  = SLCF_Email_Builder::sanitize_style( (array) $t['style'] );
		$tokens = array( '{{customer.firstname}}', '{{customer.lastname}}', '{{customer.fullname}}', '{{customer.email}}', '{{cart.product.table}}', '{{cart.product.names}}', '{{cart.total}}', '{{cart.checkout_url}}', '{{cart.unsubscribe}}', '{{coupon.code}}', '{{coupon.amount}}', '{{coupon.expiry}}', '{{site.title}}', '{{site.url}}' );
		$types  = array();
		foreach ( SLCF_Email_Builder::block_types() as $k => $bt ) {
			$types[ $k ] = $bt;
		}
		?>
		<p><a href="<?php echo esc_url( self::url( 'emails' ) ); ?>">&larr; <?php esc_html_e( 'All emails', 'sl-cart-funnel' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-email-editor" id="slf-email-form">
			<?php wp_nonce_field( 'slcf_save_email' ); ?>
			<input type="hidden" name="action" value="slcf_save_email" />
			<input type="hidden" name="id" value="<?php echo esc_attr( $t['id'] ); ?>" />
			<input type="hidden" name="blocks" id="slf-eb-blocks" value="<?php echo esc_attr( wp_json_encode( SLCF_Email_Builder::sanitize_blocks( $t['blocks'] ) ) ); ?>" />
					<div class="slf-card">
						<?php
						SLCF_Admin_Settings::row( __( 'Name (internal)', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="name" required value="' . esc_attr( $t['name'] ) . '" />' );
						SLCF_Admin_Settings::row( __( 'Subject', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="subject" required value="' . esc_attr( $t['subject'] ) . '" />' );
						SLCF_Admin_Settings::row( __( 'Preview text', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="preheader" value="' . esc_attr( $t['preheader'] ) . '" placeholder="' . esc_attr__( 'Shown next to the subject in the inbox (optional)', 'sl-cart-funnel' ) . '" />' );
						?>
						<div class="slf-row"><div class="slf-row-label"><?php esc_html_e( 'Design', 'sl-cart-funnel' ); ?></div><div class="slf-row-field">
							<div class="slf-seg" role="radiogroup">
								<label><input type="radio" name="design" value="builder" <?php checked( $t['design'], 'builder' ); ?> /> <span><?php esc_html_e( 'Drag and drop', 'sl-cart-funnel' ); ?></span></label>
								<label><input type="radio" name="design" value="plain" <?php checked( $t['design'], 'plain' ); ?> /> <span><?php esc_html_e( 'Plain, no template', 'sl-cart-funnel' ); ?></span></label>
								<label><input type="radio" name="design" value="woo" <?php checked( $t['design'], 'woo' ); ?> /> <span><?php esc_html_e( 'Store email style', 'sl-cart-funnel' ); ?></span></label>
							</div>
						</div></div>
						<div class="slf-design-pane" data-pane="woo">
							<?php SLCF_Admin_Settings::row( __( 'Email heading', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="heading" value="' . esc_attr( $t['heading'] ) . '" />' ); ?>
						</div>
						<div class="slf-design-pane" data-pane="plain woo">
							<div class="slf-row"><div class="slf-row-label"><?php esc_html_e( 'Message', 'sl-cart-funnel' ); ?></div><div class="slf-row-field">
							<?php
							wp_editor(
								$t['body'],
								'slcf_email_body',
								array(
									'textarea_name' => 'body',
									'textarea_rows' => 14,
									'media_buttons' => true,
									'teeny'         => false,
									'quicktags'     => true,
									'tinymce'       => array( 'toolbar1' => 'formatselect,bold,italic,underline,bullist,numlist,link,unlink,alignleft,aligncenter,alignright,undo,redo' ),
								)
							);
							?>
							</div></div>
						</div>
					</div>

					<div class="slf-card slf-eb-preview-card slf-design-pane" data-pane="plain woo">
						<div class="slf-eb-preview-head">
							<h3><?php esc_html_e( 'Live preview', 'sl-cart-funnel' ); ?></h3>
							<div class="slf-seg slf-seg-sm">
								<label><input type="radio" name="_pv" value="desktop" checked /> <span><?php esc_html_e( 'Desktop', 'sl-cart-funnel' ); ?></span></label>
								<label><input type="radio" name="_pv" value="mobile" /> <span><?php esc_html_e( 'Mobile', 'sl-cart-funnel' ); ?></span></label>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'Uses your latest cart (or sample products). A demo coupon code is shown when the coupon is on.', 'sl-cart-funnel' ); ?></p>
						<div class="slf-eb-frame"><iframe id="slf-eb-preview" title="<?php esc_attr_e( 'Email preview', 'sl-cart-funnel' ); ?>"></iframe></div>
					</div>
			<?php SLCF_Email_Builder::editor_ui( $style, $types ); ?>
			<div class="slf-grid slf-grid-4 slf-ve-settings">
					<div class="slf-card">
						<h3><?php esc_html_e( 'When to send', 'sl-cart-funnel' ); ?></h3>
						<p><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $t['enabled'] ) ); ?> /> <?php esc_html_e( 'Email is active', 'sl-cart-funnel' ); ?></label></p>
						<p><?php esc_html_e( 'Send', 'sl-cart-funnel' ); ?> <input type="number" min="0" class="small-text" name="delay" value="<?php echo esc_attr( $t['delay'] ); ?>" />
							<select name="delay_unit">
								<option value="minute" <?php selected( $t['delay_unit'], 'minute' ); ?>><?php esc_html_e( 'minutes', 'sl-cart-funnel' ); ?></option>
								<option value="hour" <?php selected( $t['delay_unit'], 'hour' ); ?>><?php esc_html_e( 'hours', 'sl-cart-funnel' ); ?></option>
								<option value="day" <?php selected( $t['delay_unit'], 'day' ); ?>><?php esc_html_e( 'days', 'sl-cart-funnel' ); ?></option>
							</select> <?php esc_html_e( 'after the cart is abandoned', 'sl-cart-funnel' ); ?></p>
						<p><?php esc_html_e( 'Only if the cart total is at least', 'sl-cart-funnel' ); ?> <input type="number" step="0.01" min="0" class="small-text" name="min_total" value="<?php echo esc_attr( $t['min_total'] ); ?>" /></p>
					</div>
					<div class="slf-card">
						<h3><?php esc_html_e( 'Discount coupon', 'sl-cart-funnel' ); ?></h3>
						<p><label><input type="checkbox" name="coupon" value="1" <?php checked( ! empty( $t['coupon'] ) ); ?> /> <?php esc_html_e( 'Create a unique single-use coupon for this customer', 'sl-cart-funnel' ); ?></label></p>
						<p><input type="number" step="0.01" min="0" class="small-text" name="coupon_value" value="<?php echo esc_attr( $t['coupon_value'] ); ?>" />
							<select name="coupon_type">
								<option value="percent" <?php selected( $t['coupon_type'], 'percent' ); ?>><?php esc_html_e( '% off', 'sl-cart-funnel' ); ?></option>
								<option value="fixed_cart" <?php selected( $t['coupon_type'], 'fixed_cart' ); ?>><?php esc_html_e( 'amount off', 'sl-cart-funnel' ); ?></option>
							</select></p>
						<p><?php esc_html_e( 'Expires after', 'sl-cart-funnel' ); ?> <input type="number" min="1" class="small-text" name="coupon_days" value="<?php echo esc_attr( $t['coupon_days'] ); ?>" /> <?php esc_html_e( 'days', 'sl-cart-funnel' ); ?></p>
						<p class="description"><?php esc_html_e( 'The coupon is applied automatically when the customer clicks the link in the email. Use {{coupon.code}} or the Coupon box block to show it.', 'sl-cart-funnel' ); ?></p>
					</div>
					<div class="slf-card">
						<h3><?php esc_html_e( 'Send a test', 'sl-cart-funnel' ); ?></h3>
						<p><input type="email" class="regular-text" name="test_to" value="<?php echo esc_attr( self::test_address() ); ?>" style="width:100%" /></p>
						<p><button class="button" name="send_test" value="1"><?php esc_html_e( 'Save and send test', 'sl-cart-funnel' ); ?></button></p>
					</div>
					<div class="slf-card">
						<h3><?php esc_html_e( 'Personalisation tags', 'sl-cart-funnel' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Click a tag to copy it. They work in the subject, text and buttons.', 'sl-cart-funnel' ); ?></p>
						<?php foreach ( $tokens as $tok ) : ?>
							<code class="slf-code"><?php echo esc_html( $tok ); ?></code>
						<?php endforeach; ?>
					</div>
			</div>
			<p class="slf-save-bar"><button class="button button-primary button-large"><?php esc_html_e( 'Save email', 'sl-cart-funnel' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Product search for the Products block (AJAX).
	 */
	public static function ajax_products() {
		check_ajax_referer( 'slcf_admin', 'nonce' );
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_send_json_error();
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) ) : array();
		// phpcs:enable
		$args = array(
			'status' => 'publish',
			'limit'  => 12,
		);
		if ( $ids ) {
			$args['include'] = $ids;
			$args['limit']   = count( $ids );
			$args['orderby'] = 'include';
		} elseif ( '' !== $term ) {
			$args['s'] = $term;
		} else {
			$args['orderby']  = 'meta_value_num';
			$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['order']    = 'DESC';
		}
		$out = array();
		foreach ( wc_get_products( $args ) as $p ) {
			$out[] = array(
				'id'    => $p->get_id(),
				'name'  => $p->get_name(),
				'price' => html_entity_decode( wp_strip_all_tags( wc_price( $p->get_price() ) ), ENT_QUOTES, 'UTF-8' ),
				'img'   => (string) wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ),
			);
		}
		wp_send_json_success( $out );
	}

	/**
	 * Live preview (AJAX).
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'slcf_admin', 'nonce' );
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_send_json_error();
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the builder.
		$tpl = array(
			'design'    => isset( $_POST['design'] ) ? sanitize_key( $_POST['design'] ) : 'woo',
			'blocks'    => SLCF_Email_Builder::sanitize_blocks( isset( $_POST['blocks'] ) ? wp_unslash( $_POST['blocks'] ) : '[]' ),
			'style'     => SLCF_Email_Builder::sanitize_style( isset( $_POST['style'] ) ? (array) wp_unslash( $_POST['style'] ) : array() ),
			'body'      => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
			'heading'   => isset( $_POST['heading'] ) ? sanitize_text_field( wp_unslash( $_POST['heading'] ) ) : '',
			'preheader' => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
		);
		$editor = ! empty( $_POST['editor'] ) && 'builder' === $tpl['design'];
		if ( isset( $_POST['context'] ) && 'campaign' === $_POST['context'] ) {
			$fake = (object) array(
				'cart_contents' => '[]',
				'cart_total'    => 0,
				'currency'      => get_woocommerce_currency(),
			);
			wp_send_json_success( array( 'html' => SLCF_Email_Builder::render( $tpl, SLCF_Mail::tokens( null ), $fake, '', $editor ) ) );
		}
		$coupon = ! empty( $_POST['coupon'] );
		$c_type = isset( $_POST['coupon_type'] ) && 'fixed_cart' === $_POST['coupon_type'] ? 'fixed_cart' : 'percent';
		$c_val  = isset( $_POST['coupon_value'] ) ? (float) $_POST['coupon_value'] : 10;
		$c_days = isset( $_POST['coupon_days'] ) ? max( 1, absint( $_POST['coupon_days'] ) ) : 2;
		// phpcs:enable
		$row    = self::sample_row();
		$tokens = SLCF_Cart_Recovery::tokens( $row, null );
		if ( $coupon ) {
			$tokens['coupon.code']   = 'SLF-DEMO10';
			$tokens['coupon.amount'] = 'percent' === $c_type ? wc_format_localized_decimal( $c_val ) . '%' : html_entity_decode( wp_strip_all_tags( wc_price( $c_val ) ), ENT_QUOTES, 'UTF-8' );
			$tokens['coupon.expiry'] = wc_format_datetime( new WC_DateTime( '@' . ( time() + $c_days * DAY_IN_SECONDS ) ) );
		}
		$tokens['cart.checkout_url'] = '#';
		if ( $editor ) {
			wp_send_json_success( array( 'html' => SLCF_Email_Builder::render( $tpl, $tokens, $row, '', true ) ) );
		}
		wp_send_json_success( array( 'html' => SLCF_Cart_Recovery::build_message( $tpl, $tokens, $row ) ) );
	}

	/**
	 * Save an email template.
	 */
	public static function save_email() {
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_save_email' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$id   = isset( $_POST['id'] ) ? sanitize_key( $_POST['id'] ) : 'new';
		$data = array(
			'id'           => 'new' === $id || '' === $id ? 'e' . strtolower( wp_generate_password( 6, false ) ) : $id,
			'enabled'      => empty( $_POST['enabled'] ) ? 0 : 1,
			'name'         => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'subject'      => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
			'heading'      => isset( $_POST['heading'] ) ? sanitize_text_field( wp_unslash( $_POST['heading'] ) ) : '',
			'body'         => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
			'delay'        => isset( $_POST['delay'] ) ? absint( $_POST['delay'] ) : 1,
			'delay_unit'   => isset( $_POST['delay_unit'] ) && in_array( $_POST['delay_unit'], array( 'minute', 'hour', 'day' ), true ) ? sanitize_key( $_POST['delay_unit'] ) : 'hour',
			'min_total'    => isset( $_POST['min_total'] ) && '' !== $_POST['min_total'] ? (float) $_POST['min_total'] : '',
			'coupon'       => empty( $_POST['coupon'] ) ? 0 : 1,
			'coupon_type'  => isset( $_POST['coupon_type'] ) && 'fixed_cart' === $_POST['coupon_type'] ? 'fixed_cart' : 'percent',
			'coupon_value' => isset( $_POST['coupon_value'] ) ? (float) $_POST['coupon_value'] : 10,
			'coupon_days'  => isset( $_POST['coupon_days'] ) ? max( 1, absint( $_POST['coupon_days'] ) ) : 2,
			'design'       => isset( $_POST['design'] ) && in_array( $_POST['design'], array( 'builder', 'plain', 'woo' ), true ) ? sanitize_key( $_POST['design'] ) : 'woo',
			'blocks'       => SLCF_Email_Builder::sanitize_blocks( isset( $_POST['blocks'] ) ? wp_unslash( $_POST['blocks'] ) : '[]' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the builder.
			'style'        => SLCF_Email_Builder::sanitize_style( isset( $_POST['style'] ) ? (array) wp_unslash( $_POST['style'] ) : array() ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the builder.
			'preheader'    => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
		);
		$test_to = ! empty( $_POST['send_test'] ) && isset( $_POST['test_to'] ) ? sanitize_email( wp_unslash( $_POST['test_to'] ) ) : '';
		// phpcs:enable
		$all   = (array) get_option( 'slcf_cart_emails', array() );
		$found = false;
		foreach ( $all as $i => $t ) {
			if ( isset( $t['id'] ) && $t['id'] === $data['id'] ) {
				$all[ $i ] = $data;
				$found     = true;
			}
		}
		if ( ! $found ) {
			$all[] = $data;
		}
		update_option( 'slcf_cart_emails', array_values( $all ), false );
		if ( $test_to && is_email( $test_to ) ) {
			update_user_meta( get_current_user_id(), 'slcf_test_email', $test_to );
			$ok = SLCF_Cart_Recovery::send_email( self::sample_row(), $data, $test_to );
			SLCF_Admin::redirect( add_query_arg( 'email', $data['id'], self::url( 'emails' ) ), $ok ? 'sent' : 'notsent' );
		}
		SLCF_Admin::redirect( self::url( 'emails' ) );
	}

	/**
	 * Email actions.
	 */
	public static function email_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified next.
		$id = isset( $_GET['email'] ) ? sanitize_key( $_GET['email'] ) : '';
		$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		// phpcs:enable
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_email_action_' . $id );
		if ( 'restore' === $do && 'all' === $id ) {
			update_option( 'slcf_cart_emails', SLCF_Email_Builder::default_sequence(), false );
			SLCF_Admin::redirect( self::url( 'emails' ), 'saved' );
		}
		$all = (array) get_option( 'slcf_cart_emails', array() );
		$msg = 'saved';
		foreach ( $all as $i => $t ) {
			if ( ! isset( $t['id'] ) || $t['id'] !== $id ) {
				continue;
			}
			if ( 'toggle' === $do ) {
				$all[ $i ]['enabled'] = empty( $t['enabled'] ) ? 1 : 0;
			} elseif ( 'delete' === $do ) {
				unset( $all[ $i ] );
				$msg = 'deleted';
			} elseif ( 'duplicate' === $do ) {
				$copy         = $t;
				$copy['id']   = 'e' . strtolower( wp_generate_password( 6, false ) );
				$copy['name'] = $t['name'] . ' ' . __( '(copy)', 'sl-cart-funnel' );
				$all[]        = $copy;
				$msg          = 'duplicated';
			} elseif ( 'test' === $do ) {
				$msg = SLCF_Cart_Recovery::send_email( self::sample_row(), $t, self::test_address() ) ? 'sent' : 'notsent';
			}
			break;
		}
		update_option( 'slcf_cart_emails', array_values( $all ), false );
		SLCF_Admin::redirect( self::url( 'emails' ), $msg );
	}

	/**
	 * Latest cart, or sample data, for test emails.
	 *
	 * @return object
	 */
	private static function sample_row() {
		global $wpdb;
		$table = SLCF_Cart_Recovery::table();
		$row   = $wpdb->get_row( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $row ) {
			$row->id          = 0; // Do not change the real cart.
			$row->coupon_code = '';
			return $row;
		}
		$items    = array();
		$products = wc_get_products(
			array(
				'limit'  => 2,
				'status' => 'publish',
			)
		);
		$total    = 0;
		foreach ( $products as $p ) {
			$items[] = array(
				'product_id'   => $p->get_id(),
				'variation_id' => 0,
				'quantity'     => 1,
				'variation'    => array(),
				'line_total'   => (float) $p->get_price(),
			);
			$total  += (float) $p->get_price();
		}
		$user = wp_get_current_user();
		return (object) array(
			'id'            => 0,
			'token'         => 'sample',
			'email'         => get_option( 'admin_email' ),
			'phone'         => '',
			'first_name'    => $user->first_name ? $user->first_name : $user->display_name,
			'last_name'     => $user->last_name,
			'cart_contents' => wp_json_encode( $items ),
			'cart_total'    => $total,
			'currency'      => get_woocommerce_currency(),
			'coupon_code'   => '',
			'sent_emails'   => '[]',
		);
	}

	/**
	 * Cart row actions.
	 */
	public static function cart_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified next.
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		// phpcs:enable
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_cart_action_' . $id );
		$row  = SLCF_Cart_Recovery::get( $id );
		$back = wp_get_referer() ? wp_get_referer() : self::url( 'carts' );
		if ( ! $row ) {
			SLCF_Admin::redirect( $back, 'error' );
		}
		$msg = 'saved';
		if ( 'delete' === $do ) {
			SLCF_Cart_Recovery::delete( $id );
			$msg  = 'deleted';
			$back = self::url( 'carts' );
		} elseif ( 'unsubscribe' === $do ) {
			SLCF_Cart_Recovery::update( $id, array( 'unsubscribed' => 1 ) );
		} elseif ( 'send_next' === $do ) {
			$sent = (array) json_decode( (string) $row->sent_emails, true );
			$msg  = 'error';
			foreach ( SLCF_Cart_Recovery::templates( true ) as $t ) {
				if ( ! in_array( $t['id'], $sent, true ) ) {
					$msg = SLCF_Cart_Recovery::send_email( $row, $t ) ? 'sent' : 'notsent';
					break;
				}
			}
		}
		SLCF_Admin::redirect( remove_query_arg( 'slcf_msg', $back ), $msg );
	}

	/**
	 * Settings tab.
	 */
	private static function tab_settings() {
		echo '<div class="slf-card">';
		SLCF_Admin_Settings::form_open( 'cart' );
		$roles = '';
		foreach ( wp_roles()->get_names() as $k => $name ) {
			$roles .= '<label class="slf-check"><input type="checkbox" name="slf[cart_exclude_roles][]" value="' . esc_attr( $k ) . '" ' . checked( in_array( $k, (array) SLCF_Helper::setting( 'cart_exclude_roles', array() ), true ), true, false ) . ' /> ' . esc_html( translate_user_role( $name ) ) . '</label> ';
		}
		SLCF_Admin_Settings::row( __( 'Mark as abandoned after', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'cart_cutoff', 'number', '15', 'small-text' ) . ' ' . esc_html__( 'minutes', 'sl-cart-funnel' ), __( 'Minimum 5 minutes. Checked every 15 minutes by WP-Cron.', 'sl-cart-funnel' ) );
		SLCF_Admin_Settings::row( __( 'Do not track these roles', 'sl-cart-funnel' ), $roles );
		SLCF_Admin_Settings::row( __( 'GDPR notice', 'sl-cart-funnel' ), SLCF_Admin_Settings::toggle( 'cart_gdpr' ) . '<br>' . SLCF_Admin_Settings::text( 'cart_gdpr_text', 'text', '', 'large-text' ), __( 'Shows a short note under the email field with a "No thanks" link.', 'sl-cart-funnel' ) );
		echo '<h3>' . esc_html__( 'Sender (all emails)', 'sl-cart-funnel' ) . '</h3>';
		SLCF_Admin_Settings::row( __( '"From" name', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'cart_from_name', 'text', get_bloginfo( 'name' ) ) );
		SLCF_Admin_Settings::row( __( '"From" email', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'cart_from_email', 'email', get_option( 'woocommerce_email_from_address' ) ) );
		SLCF_Admin_Settings::row( __( 'Reply-to email', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'cart_reply_to', 'email', get_option( 'admin_email' ) ) );
		echo '<h3>' . esc_html__( 'Campaigns', 'sl-cart-funnel' ) . '</h3>';
		SLCF_Admin_Settings::row( __( 'Checkout checkbox', 'sl-cart-funnel' ), SLCF_Admin_Settings::toggle( 'mail_optin' ) . '<br>' . SLCF_Admin_Settings::text( 'mail_optin_text', 'text', '', 'large-text' ), __( 'Adds an unticked "Email me news and offers" box to the checkout. Use "Only people who agreed" on a campaign to mail just them.', 'sl-cart-funnel' ) );
		SLCF_Admin_Settings::row( __( 'Emails per minute', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'mail_batch', 'number', '40', 'small-text' ), __( 'Campaigns go out in small batches so your mail server is not overloaded. Most hosts allow 40 to 100.', 'sl-cart-funnel' ) );
		echo '<h3>' . esc_html__( 'Cart recovery', 'sl-cart-funnel' ) . '</h3>';
		SLCF_Admin_Settings::row( __( 'Notify me on recovery', 'sl-cart-funnel' ), SLCF_Admin_Settings::toggle( 'cart_notify_admin' ), __( 'Email the site admin when a cart is recovered.', 'sl-cart-funnel' ) );
		SLCF_Admin_Settings::row( __( 'Stop emails after', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'cart_lost_days', 'number', '7', 'small-text' ) . ' ' . esc_html__( 'days (cart becomes "Lost")', 'sl-cart-funnel' ) );
		SLCF_Admin_Settings::row( __( 'Delete old carts after', 'sl-cart-funnel' ), SLCF_Admin_Settings::text( 'cart_delete_days', 'number', '60', 'small-text' ) . ' ' . esc_html__( 'days (0 = never)', 'sl-cart-funnel' ), __( 'Recovered carts are kept for your reports.', 'sl-cart-funnel' ) );
		SLCF_Admin_Settings::row( __( 'WhatsApp message', 'sl-cart-funnel' ), '<textarea class="large-text" rows="3" name="slf[cart_whatsapp_text]">' . esc_textarea( SLCF_Helper::setting( 'cart_whatsapp_text' ) ) . '</textarea>', __( 'Used by the WhatsApp button in the carts list. Supports the same tags as emails.', 'sl-cart-funnel' ) );
		SLCF_Admin_Settings::form_close();
		echo '</div>';
		self::deliverability();
	}

	/**
	 * TXT records for a host (empty when DNS lookups are not available).
	 *
	 * @param string $host Host.
	 * @return array
	 */
	private static function txt( $host ) {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array();
		}
		$recs = @dns_get_record( $host, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$out  = array();
		foreach ( (array) $recs as $r ) {
			if ( ! empty( $r['txt'] ) ) {
				$out[] = $r['txt'];
			} elseif ( ! empty( $r['entries'] ) ) {
				$out[] = implode( '', $r['entries'] );
			}
		}
		return $out;
	}

	/**
	 * Inbox checklist: sender, mail plugin, SPF, DKIM, DMARC.
	 */
	private static function deliverability() {
		$from = SLCF_Helper::setting( 'cart_from_email' );
		$from = is_email( $from ) ? $from : (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) );
		$smtp = get_option( 'wp_mail_smtp', array() );
		$mail = isset( $smtp['mail'] ) && is_array( $smtp['mail'] ) ? $smtp['mail'] : array();
		$mlr  = isset( $mail['mailer'] ) ? (string) $mail['mailer'] : '';
		$real = $from;
		$rows = array();
		if ( ! empty( $mail['from_email_force'] ) && is_email( isset( $mail['from_email'] ) ? $mail['from_email'] : '' ) ) {
			$real = $mail['from_email'];
		}
		if ( in_array( $mlr, array( 'gmail', 'outlook', 'zoho' ), true ) && ! empty( $mail['from_email'] ) ) {
			$real = $mail['from_email'];
		}
		$rows[] = array(
			strtolower( $real ) === strtolower( $from ),
			__( 'Sender address', 'sl-cart-funnel' ),
			strtolower( $real ) === strtolower( $from )
				/* translators: %s: email */
				? sprintf( __( 'Emails go out from %s.', 'sl-cart-funnel' ), $from )
				/* translators: 1: wanted address, 2: real address */
				: sprintf( __( 'You set %1$s, but your mail plugin replaces it with %2$s. In WP Mail SMTP choose "Other SMTP" and use the %1$s mailbox from your host, or add %1$s as a "Send mail as" alias in that account.', 'sl-cart-funnel' ), $from, $real ),
		);
		$rows[] = array(
			'' !== $mlr && 'mail' !== $mlr,
			__( 'Mail service', 'sl-cart-funnel' ),
			'' !== $mlr && 'mail' !== $mlr
				/* translators: %s: mailer */
				? sprintf( __( 'Sending through %s (good).', 'sl-cart-funnel' ), $mlr )
				: __( 'Emails use the server\'s PHP mail, which often lands in spam. Install an SMTP plugin and connect your mailbox or an email service.', 'sl-cart-funnel' ),
		);
		$domain = strtolower( substr( strrchr( $from, '@' ), 1 ) );
		$key    = 'slcf_dns_' . md5( $domain );
		$dns    = get_transient( $key );
		if ( isset( $_GET['recheck'] ) || ! is_array( $dns ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only refresh.
			$spf  = '';
			$dkim = '';
			foreach ( self::txt( $domain ) as $t ) {
				if ( 0 === stripos( $t, 'v=spf1' ) ) {
					$spf = $t;
				}
			}
			$sels = array( 'hostingermail-a', 'hostingermail1', 'google', 'default', 'selector1', 'selector2', 'k1', 's1', 'mail', 'dkim', 'zoho', 'mandrill', 'smtp', 'pm', 'brevo1' );
			if ( 'gmail' === $mlr ) {
				array_unshift( $sels, 'google' );
			}
			foreach ( array_unique( $sels ) as $sel ) {
				foreach ( self::txt( $sel . '._domainkey.' . $domain ) as $t ) {
					if ( false !== stripos( $t, 'p=' ) ) {
						$dkim = $sel;
						break 2;
					}
				}
			}
			$dmarc = '';
			foreach ( self::txt( '_dmarc.' . $domain ) as $t ) {
				if ( 0 === stripos( $t, 'v=DMARC1' ) ) {
					$dmarc = $t;
				}
			}
			$dns = array(
				'spf'   => $spf,
				'dkim'  => $dkim,
				'dmarc' => $dmarc,
			);
			set_transient( $key, $dns, HOUR_IN_SECONDS );
		}
		$need = array(
			'gmail'    => '_spf.google.com',
			'outlook'  => 'spf.protection.outlook.com',
			'zoho'     => 'zoho',
			'sendgrid' => 'sendgrid.net',
			'mailgun'  => 'mailgun.org',
			'sendinblue' => 'sendinblue.com',
			'brevo'    => 'brevo.com',
			'amazonses' => 'amazonses.com',
		);
		if ( '' !== $dns['spf'] && isset( $need[ $mlr ] ) && false === stripos( $dns['spf'], $need[ $mlr ] ) ) {
			/* translators: 1: SPF record, 2: include needed */
			$rows[] = array( false, 'SPF', sprintf( __( '%1$s does not allow your mail service. Add include:%2$s to this record (DNS changes can take a few hours to show).', 'sl-cart-funnel' ), $dns['spf'], $need[ $mlr ] ) );
		} else {
			$rows[] = array( '' !== $dns['spf'], 'SPF', '' !== $dns['spf'] ? $dns['spf'] : __( 'No SPF record. Add the TXT record your email host gives you (for example v=spf1 include:_spf.mail.hostinger.com ~all).', 'sl-cart-funnel' ) );
		}
		/* translators: %s: selector */
		$rows[] = array( '' !== $dns['dkim'], 'DKIM', '' !== $dns['dkim'] ? sprintf( __( 'Signed (selector "%s").', 'sl-cart-funnel' ), $dns['dkim'] ) : __( 'No DKIM key found on common selectors. Turn on DKIM in your email host and add its DNS record. (If your host uses a custom selector this check may miss it.)', 'sl-cart-funnel' ) );
		$rows[] = array( '' !== $dns['dmarc'], 'DMARC', '' !== $dns['dmarc'] ? $dns['dmarc'] : __( 'No DMARC record. Add a TXT record at _dmarc with: v=DMARC1; p=none; rua=mailto:you@yourdomain', 'sl-cart-funnel' ) );
		$rows[] = array( true, __( 'Unsubscribe', 'sl-cart-funnel' ), __( 'One-click unsubscribe header (Gmail and Yahoo rule) and a visible link are added to every marketing and reminder email.', 'sl-cart-funnel' ) );
		$rows[] = array( true, __( 'Text version', 'sl-cart-funnel' ), __( 'Every email also carries a plain-text part, and campaigns go out in small batches.', 'sl-cart-funnel' ) );
		echo '<div class="slf-card slf-deliv"><h3>' . esc_html__( 'Inbox check', 'sl-cart-funnel' ) . ' <span class="description">' . esc_html( $domain ) . '</span></h3>';
		echo '<p class="description">' . esc_html__( 'What decides inbox or spam. Green means done.', 'sl-cart-funnel' ) . '</p><ul class="slf-deliv-list">';
		foreach ( $rows as $r ) {
			echo '<li class="' . ( $r[0] ? 'is-ok' : 'is-bad' ) . '"><span class="slf-deliv-dot" aria-hidden="true"></span><strong>' . esc_html( $r[1] ) . '</strong><span>' . esc_html( $r[2] ) . '</span></li>';
		}
		echo '</ul><p><a class="button" href="' . esc_url( add_query_arg( 'recheck', 1 ) ) . '">' . esc_html__( 'Check again', 'sl-cart-funnel' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Tips: send from your own domain, keep a real reply-to address, mail only people who bought or agreed, and avoid image-only emails.', 'sl-cart-funnel' ) . '</p></div>';
	}

	/**
	 * Export carts CSV.
	 */
	public static function export() {
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_export_carts' );
		global $wpdb;
		$table = SLCF_Cart_Recovery::table();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		SLCF_Admin::send_csv(
			'carts-' . gmdate( 'Y-m-d' ) . '.csv',
			array( 'first_name', 'last_name', 'email', 'phone', 'total', 'currency', 'status', 'order_id', 'created', 'recovery_link' ),
			array_map(
				function ( $r ) {
					return array( $r->first_name, $r->last_name, $r->email, $r->phone, $r->cart_total, $r->currency, $r->status, $r->order_id, $r->created_at, SLCF_Cart_Recovery::recovery_url( $r ) );
				},
				(array) $rows
			)
		);
	}
}
