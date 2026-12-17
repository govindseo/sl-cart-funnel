<?php
/**
 * Mail Marketing admin: campaigns (list, editor, report) and templates.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mail marketing screens.
 */
class SLCF_Admin_Mail {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_slcf_campaign', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_slcf_mail_count', array( __CLASS__, 'ajax_count' ) );
	}

	/**
	 * Tab URL.
	 *
	 * @param array $args Extra args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'slcf-carts', 'tab' => 'campaigns' ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'draft'     => __( 'Draft', 'sl-cart-funnel' ),
			'scheduled' => __( 'Scheduled', 'sl-cart-funnel' ),
			'sending'   => __( 'Sending', 'sl-cart-funnel' ),
			'sent'      => __( 'Sent', 'sl-cart-funnel' ),
			'cancelled' => __( 'Cancelled', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Campaigns tab router.
	 */
	public static function tab_campaigns() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		$one  = isset( $_GET['campaign'] ) ? absint( $_GET['campaign'] ) : 0;
		// phpcs:enable
		if ( '' !== $edit ) {
			self::editor( $edit );
			return;
		}
		if ( $one ) {
			self::report( $one );
			return;
		}
		self::overview();
	}

	/**
	 * Overview numbers and the campaigns list.
	 */
	private static function overview() {
		list( $from, $to ) = SLCF_Analytics::request_range();
		$st                = SLCF_Mail::stats( 0, $from, $to );
		$auto              = SLCF_Admin_Carts::stats( $from, $to );
		?>
		<div class="slf-page-head">
			<p class="slf-intro"><?php esc_html_e( 'Send newsletters, sales and product emails to your customers and leads. Every email is tracked: opens, clicks, orders and sales.', 'sl-cart-funnel' ); ?></p>
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'tab', 'templates', self::url() ) ); ?>"><?php esc_html_e( '+ New campaign', 'sl-cart-funnel' ); ?></a>
		</div>
		<?php SLCF_Admin::range_form( 'slcf-carts', array( 'tab' => 'campaigns' ) ); ?>
		<div class="slf-grid slf-grid-5">
			<?php
			SLCF_Admin::card( __( 'Emails sent', 'sl-cart-funnel' ), number_format_i18n( $st['sent'] ), sprintf( /* translators: %s: number */ __( '+ %s automation emails', 'sl-cart-funnel' ), number_format_i18n( $auto['emails'] ) ) );
			SLCF_Admin::card( __( 'Open rate', 'sl-cart-funnel' ), number_format_i18n( $st['open_rate'], 1 ) . '%', sprintf( /* translators: %s: number */ __( '%s opened', 'sl-cart-funnel' ), number_format_i18n( $st['opened'] ) ) );
			SLCF_Admin::card( __( 'Click rate', 'sl-cart-funnel' ), number_format_i18n( $st['click_rate'], 1 ) . '%', sprintf( /* translators: %s: number */ __( '%s clicked', 'sl-cart-funnel' ), number_format_i18n( $st['clicked'] ) ) );
			SLCF_Admin::card( __( 'Orders', 'sl-cart-funnel' ), number_format_i18n( $st['orders'] ), number_format_i18n( $st['conv_rate'], 1 ) . '% ' . __( 'conversion rate', 'sl-cart-funnel' ) );
			SLCF_Admin::card( __( 'Sales', 'sl-cart-funnel' ), wc_price( $st['revenue'] ), sprintf( /* translators: %s: price */ __( 'Cart recovery: %s', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( $auto['recovered_value'] ) ), ENT_QUOTES, 'UTF-8' ) ) );
			?>
		</div>
		<?php
		$per   = SLCF_Admin::per_page( 'campaigns', 10 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$q     = new WP_Query(
			array(
				'post_type'      => SLCF_Mail::CPT,
				'post_status'    => 'any',
				'posts_per_page' => $per,
				'paged'          => $paged,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$labels = self::statuses();
		?>
		<div class="slf-card slf-card-flush">
			<table class="slf-table widefat">
				<thead><tr>
					<th><?php esc_html_e( 'Campaign', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Status', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Sent', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Opened', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Clicked', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Orders', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Sales', 'sl-cart-funnel' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $q->posts ) : ?>
					<tr><td colspan="7" class="slf-empty"><?php esc_html_e( 'No campaigns yet. Start with a ready template.', 'sl-cart-funnel' ); ?> <a href="<?php echo esc_url( add_query_arg( 'tab', 'templates', self::url() ) ); ?>"><?php esc_html_e( 'Choose a template', 'sl-cart-funnel' ); ?></a></td></tr>
				<?php endif; ?>
				<?php foreach ( $q->posts as $post ) : ?>
					<?php
					$c    = SLCF_Mail::get( $post->ID );
					$s    = SLCF_Mail::stats( $post->ID );
					$link = in_array( $c['status'], array( 'draft', 'cancelled' ), true ) ? self::url( array( 'edit' => $post->ID ) ) : self::url( array( 'campaign' => $post->ID ) );
					$when = $c['sent_at'] ? $c['sent_at'] : ( $c['send_at'] ? $c['send_at'] : 0 );
					?>
					<tr class="slf-click-row" data-href="<?php echo esc_url( $link ); ?>">
						<td><a href="<?php echo esc_url( $link ); ?>"><strong><?php echo esc_html( $post->post_title ); ?></strong></a><br><span class="slf-muted"><?php echo esc_html( $when ? wp_date( 'M j, Y g:i a', $when ) : __( 'Not sent', 'sl-cart-funnel' ) ); ?></span></td>
						<td><span class="slf-badge slf-camp-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( isset( $labels[ $c['status'] ] ) ? $labels[ $c['status'] ] : $c['status'] ); ?></span></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $s['sent'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $s['sent'] ? number_format_i18n( $s['open_rate'], 1 ) . '%' : '-' ); ?></td>
						<td class="num"><?php echo esc_html( $s['sent'] ? number_format_i18n( $s['click_rate'], 1 ) . '%' : '-' ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $s['orders'] ) ); ?></td>
						<td class="num"><?php echo wp_kses_post( wc_price( $s['revenue'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<div class="slf-table-foot"><?php SLCF_Admin::per_page_picker( (int) $q->found_posts, $per, $paged ); ?><?php SLCF_Admin::pagination( (int) $q->found_posts, $per, $paged ); ?></div>
		</div>
		<p class="description"><?php esc_html_e( 'Opens are counted when the email images load (some apps block them), so the real open rate is usually a bit higher. Orders count when someone clicks a link in the email and buys within 7 days.', 'sl-cart-funnel' ); ?></p>
		<?php
	}

	/**
	 * Templates tab: ready designs and saved ones.
	 */
	public static function tab_templates() {
		$new = function ( $key ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=slcf_campaign&do=new&from=' . rawurlencode( $key ) ), 'slcf_campaign' );
		};
		?>
		<p class="slf-intro"><?php esc_html_e( 'Pick a design to start a new campaign. Everything can be changed with drag and drop: text, colours, images, buttons and which products are shown.', 'sl-cart-funnel' ); ?></p>
		<h2 class="slf-h2"><?php esc_html_e( 'Ready designs', 'sl-cart-funnel' ); ?></h2>
		<div class="slf-starters">
			<?php foreach ( SLCF_Mail::starters() as $key => $st ) : ?>
				<a class="slf-starter" href="<?php echo esc_url( $new( 'starter:' . $key ) ); ?>">
					<strong><?php echo esc_html( $st['name'] ); ?></strong>
					<span><?php echo esc_html( $st['desc'] ); ?></span>
					<em><?php esc_html_e( 'Use this design', 'sl-cart-funnel' ); ?></em>
				</a>
			<?php endforeach; ?>
			<a class="slf-starter is-empty" href="<?php echo esc_url( $new( 'blank' ) ); ?>">
				<strong><?php esc_html_e( 'Start empty', 'sl-cart-funnel' ); ?></strong>
				<span><?php esc_html_e( 'Only your logo and footer. Build the rest with blocks.', 'sl-cart-funnel' ); ?></span>
			</a>
		</div>
		<h2 class="slf-h2"><?php esc_html_e( 'My templates', 'sl-cart-funnel' ); ?></h2>
		<?php $saved = SLCF_Mail::saved_templates(); ?>
		<?php if ( ! $saved ) : ?>
			<p class="slf-muted"><?php esc_html_e( 'Open any campaign and use "Save as template" to reuse its design here.', 'sl-cart-funnel' ); ?></p>
		<?php else : ?>
			<div class="slf-starters">
				<?php foreach ( $saved as $key => $st ) : ?>
					<div class="slf-starter">
						<strong><?php echo esc_html( $st['name'] ); ?></strong>
						<span><?php echo esc_html( $st['subject'] ); ?></span>
						<em>
							<a href="<?php echo esc_url( $new( 'saved:' . $key ) ); ?>"><?php esc_html_e( 'Use', 'sl-cart-funnel' ); ?></a> &middot;
							<a class="slf-danger" data-confirm href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_campaign&do=del_tpl&from=' . rawurlencode( $key ) ), 'slcf_campaign' ) ); ?>"><?php esc_html_e( 'Delete', 'sl-cart-funnel' ); ?></a>
						</em>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Campaign editor.
	 *
	 * @param string $id Campaign id.
	 */
	private static function editor( $id ) {
		$id   = absint( $id );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || SLCF_Mail::CPT !== $post->post_type ) {
			echo '<div class="slf-card">' . esc_html__( 'Campaign not found.', 'sl-cart-funnel' ) . '</div>';
			return;
		}
		$c      = SLCF_Mail::get( $id );
		$style  = SLCF_Email_Builder::sanitize_style( (array) $c['style'] );
		$types  = SLCF_Email_Builder::block_types();
		unset( $types['products'], $types['coupon'] );
		$types['footer']['props']['text'] = SLCF_Mail::footer_text();
		$locked = in_array( $c['status'], array( 'sending', 'sent' ), true );
		?>
		<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All campaigns', 'sl-cart-funnel' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-email-editor" id="slf-email-form" data-context="campaign">
			<?php wp_nonce_field( 'slcf_campaign' ); ?>
			<input type="hidden" name="action" value="slcf_campaign" />
			<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>" />
			<input type="radio" name="design" value="builder" checked style="display:none" aria-hidden="true" tabindex="-1" />
			<input type="hidden" name="blocks" id="slf-eb-blocks" value="<?php echo esc_attr( wp_json_encode( SLCF_Email_Builder::sanitize_blocks( $c['blocks'] ) ) ); ?>" />
					<div class="slf-card">
						<?php
						SLCF_Admin_Settings::row( __( 'Campaign name', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="name" required value="' . esc_attr( $post->post_title ) . '" placeholder="' . esc_attr__( 'e.g. Black Friday sale', 'sl-cart-funnel' ) . '" />', __( 'Only you see this.', 'sl-cart-funnel' ) );
						SLCF_Admin_Settings::row( __( 'Subject', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="subject" required value="' . esc_attr( $c['subject'] ) . '" />' );
						SLCF_Admin_Settings::row( __( 'Preview text', 'sl-cart-funnel' ), '<input type="text" class="large-text" name="preheader" value="' . esc_attr( $c['preheader'] ) . '" placeholder="' . esc_attr__( 'Shown next to the subject in the inbox (optional)', 'sl-cart-funnel' ) . '" />' );
						?>
					</div>
			<?php SLCF_Email_Builder::editor_ui( $style, $types ); ?>
			<div class="slf-grid slf-grid-3">
				<div>
					<div class="slf-card">
						<h3><?php esc_html_e( 'Send to', 'sl-cart-funnel' ); ?></h3>
						<p><select name="audience" id="slf-aud" style="width:100%">
							<?php foreach ( SLCF_Mail::audiences() as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['audience'], $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></p>
						<p class="slf-aud-opt" data-for="product"><label><?php esc_html_e( 'Product ID', 'sl-cart-funnel' ); ?> <input type="number" min="1" class="small-text" name="product" value="<?php echo esc_attr( $c['product'] ? $c['product'] : '' ); ?>" /></label></p>
						<p class="slf-aud-opt" data-for="inactive recent"><label>N = <input type="number" min="1" class="small-text" name="days" value="<?php echo esc_attr( $c['days'] ); ?>" /> <?php esc_html_e( 'days', 'sl-cart-funnel' ); ?></label></p>
						<p><label><input type="checkbox" name="optin" value="1" <?php checked( ! empty( $c['optin'] ) ); ?> /> <?php esc_html_e( 'Only people who agreed to marketing emails', 'sl-cart-funnel' ); ?></label></p>
						<p class="slf-aud-count"><strong id="slf-aud-n">...</strong> <?php esc_html_e( 'people will get this email', 'sl-cart-funnel' ); ?></p>
						<p class="description"><?php esc_html_e( 'People who unsubscribed are always left out. Every email has an unsubscribe link.', 'sl-cart-funnel' ); ?></p>
					</div>
				</div>
				<div>
					<div class="slf-card">
						<h3><?php esc_html_e( 'Send a test', 'sl-cart-funnel' ); ?></h3>
						<p><input type="email" name="test_to" value="<?php echo esc_attr( SLCF_Admin_Carts::test_address() ); ?>" style="width:100%" /></p>
						<p><button class="button" name="do" value="test"><?php esc_html_e( 'Save and send test', 'sl-cart-funnel' ); ?></button></p>
					</div>
				</div>
				<div>
					<div class="slf-card">
						<h3><?php esc_html_e( 'When', 'sl-cart-funnel' ); ?></h3>
						<?php if ( $locked ) : ?>
							<p><?php esc_html_e( 'This campaign is already sending or sent.', 'sl-cart-funnel' ); ?></p>
						<?php else : ?>
							<p><label><input type="radio" name="when" value="now" <?php checked( 'scheduled' !== $c['status'] ); ?> /> <?php esc_html_e( 'Send now', 'sl-cart-funnel' ); ?></label><br>
							<label><input type="radio" name="when" value="later" <?php checked( 'scheduled' === $c['status'] ); ?> /> <?php esc_html_e( 'Schedule', 'sl-cart-funnel' ); ?></label>
							<input type="datetime-local" name="send_at" value="<?php echo esc_attr( $c['send_at'] ? wp_date( 'Y-m-d\TH:i', $c['send_at'] ) : wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS ) ); ?>" /></p>
							<p class="description"><?php echo esc_html( sprintf( /* translators: %s: timezone */ __( 'Time zone: %s', 'sl-cart-funnel' ), wp_timezone_string() ) ); ?></p>
							<p><button class="button button-primary" name="do" value="send" data-confirm><?php esc_html_e( 'Send or schedule', 'sl-cart-funnel' ); ?></button></p>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<p class="slf-save-bar">
				<button class="button button-primary button-large" name="do" value="save"><?php esc_html_e( 'Save draft', 'sl-cart-funnel' ); ?></button>
				<button class="button" name="do" value="save_tpl"><?php esc_html_e( 'Save as template', 'sl-cart-funnel' ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * Report for one campaign.
	 *
	 * @param int $id Campaign.
	 */
	private static function report( $id ) {
		global $wpdb;
		$post = get_post( $id );
		if ( ! $post || SLCF_Mail::CPT !== $post->post_type ) {
			echo '<div class="slf-card">' . esc_html__( 'Campaign not found.', 'sl-cart-funnel' ) . '</div>';
			return;
		}
		$c      = SLCF_Mail::get( $id );
		$s      = SLCF_Mail::stats( $id );
		$labels = self::statuses();
		$act    = function ( $do ) use ( $id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=slcf_campaign&do=' . $do . '&id=' . $id ), 'slcf_campaign' );
		};
		$log    = SLCF_Mail::tables()['log'];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filter = isset( $_GET['who'] ) ? sanitize_key( $_GET['who'] ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$per    = SLCF_Admin::per_page( 'recipients', 20 );
		$where  = $wpdb->prepare( 'campaign_id = %d', $id );
		$conds  = array(
			'opened'  => ' AND opened_at IS NOT NULL',
			'clicked' => ' AND clicked_at IS NOT NULL',
			'ordered' => ' AND orders > 0',
			'unsub'   => ' AND unsubscribed = 1',
			'failed'  => " AND status = 'failed'",
			'unopened' => " AND status = 'sent' AND opened_at IS NULL",
		);
		if ( isset( $conds[ $filter ] ) ) {
			$where .= $conds[ $filter ];
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$log} WHERE {$where}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$log} WHERE {$where} ORDER BY revenue DESC, clicked_at DESC, opened_at DESC, id ASC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) );
		$hours = $wpdb->get_results( $wpdb->prepare( "SELECT opened_at FROM {$log} WHERE campaign_id = %d AND opened_at IS NOT NULL", $id ) );
		// phpcs:enable
		?>
		<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All campaigns', 'sl-cart-funnel' ); ?></a></p>
		<div class="slf-order-head">
			<h2><?php echo esc_html( $post->post_title ); ?> <span class="slf-badge slf-camp-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( $labels[ $c['status'] ] ); ?></span></h2>
			<span class="slf-muted">
				<?php
				if ( 'scheduled' === $c['status'] ) {
					echo esc_html( sprintf( /* translators: %s: date */ __( 'Goes out %s', 'sl-cart-funnel' ), wp_date( 'M j, Y g:i a', $c['send_at'] ) ) );
				} elseif ( $c['sent_at'] || $c['send_at'] ) {
					echo esc_html( sprintf( /* translators: %s: date */ __( 'Sent %s', 'sl-cart-funnel' ), wp_date( 'M j, Y g:i a', $c['sent_at'] ? $c['sent_at'] : $c['send_at'] ) ) );
				}
				?>
				&middot; <?php echo esc_html( sprintf( /* translators: %s: subject */ __( 'Subject: %s', 'sl-cart-funnel' ), $c['subject'] ) ); ?>
			</span>
			<span class="slf-head-actions">
				<?php if ( in_array( $c['status'], array( 'scheduled', 'sending' ), true ) ) : ?>
					<a class="button" data-confirm href="<?php echo esc_url( $act( 'cancel' ) ); ?>"><?php echo 'scheduled' === $c['status'] ? esc_html__( 'Cancel schedule', 'sl-cart-funnel' ) : esc_html__( 'Stop sending', 'sl-cart-funnel' ); ?></a>
				<?php endif; ?>
				<?php if ( 'scheduled' === $c['status'] ) : ?>
					<a class="button" href="<?php echo esc_url( self::url( array( 'edit' => $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'sl-cart-funnel' ); ?></a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( $act( 'duplicate' ) ); ?>"><?php esc_html_e( 'Duplicate', 'sl-cart-funnel' ); ?></a>
			</span>
		</div>
		<div class="slf-grid slf-grid-5">
			<?php
			SLCF_Admin::card( __( 'Delivered', 'sl-cart-funnel' ), number_format_i18n( $s['sent'] ), sprintf( /* translators: 1: recipients 2: queued */ __( '%1$s recipients, %2$s waiting', 'sl-cart-funnel' ), number_format_i18n( $s['total'] ), number_format_i18n( $s['queued'] ) ) );
			SLCF_Admin::card( __( 'Opened', 'sl-cart-funnel' ), number_format_i18n( $s['open_rate'], 1 ) . '%', sprintf( /* translators: %s: number */ __( '%s people', 'sl-cart-funnel' ), number_format_i18n( $s['opened'] ) ) );
			SLCF_Admin::card( __( 'Clicked', 'sl-cart-funnel' ), number_format_i18n( $s['click_rate'], 1 ) . '%', sprintf( /* translators: %s: number */ __( '%s people', 'sl-cart-funnel' ), number_format_i18n( $s['clicked'] ) ) );
			SLCF_Admin::card( __( 'Orders', 'sl-cart-funnel' ), number_format_i18n( $s['orders'] ), wp_strip_all_tags( wc_price( $s['revenue'] ) ) . ' ' . __( 'in sales', 'sl-cart-funnel' ) );
			SLCF_Admin::card( __( 'Unsubscribed', 'sl-cart-funnel' ), number_format_i18n( $s['unsubs'] ), $s['failed'] ? sprintf( /* translators: %s: number */ __( '%s failed to send', 'sl-cart-funnel' ), number_format_i18n( $s['failed'] ) ) : '' );
			?>
		</div>
		<?php
		if ( $hours ) {
			$start  = (int) ( $c['sent_at'] ? min( $c['sent_at'], $c['send_at'] ? $c['send_at'] : $c['sent_at'] ) : $c['send_at'] );
			$bucket = array_fill( 0, 48, 0 );
			foreach ( $hours as $h ) {
				$i = (int) floor( ( strtotime( $h->opened_at . ' UTC' ) - $start ) / HOUR_IN_SECONDS );
				if ( $i >= 0 && $i < 48 ) {
					++$bucket[ $i ];
				}
			}
			$max = max( 1, max( $bucket ) );
			echo '<div class="slf-card"><h3>' . esc_html__( 'Opens in the first 48 hours', 'sl-cart-funnel' ) . '</h3><div class="slf-hours" role="img" aria-label="' . esc_attr__( 'Opens per hour after sending', 'sl-cart-funnel' ) . '">';
			foreach ( $bucket as $i => $n ) {
				echo '<span title="' . esc_attr( wp_date( 'M j, g a', $start + $i * HOUR_IN_SECONDS ) . ': ' . $n ) . '" style="height:' . esc_attr( max( 2, round( 100 * $n / $max ) ) ) . '%"></span>';
			}
			echo '</div><div class="slf-hours-axis"><span>' . esc_html( wp_date( 'M j, g a', $start ) ) . '</span><span>+24h</span><span>+48h</span></div></div>';
		}
		$tabs = array(
			''         => __( 'Everyone', 'sl-cart-funnel' ),
			'opened'   => __( 'Opened', 'sl-cart-funnel' ),
			'unopened' => __( 'Not opened', 'sl-cart-funnel' ),
			'clicked'  => __( 'Clicked', 'sl-cart-funnel' ),
			'ordered'  => __( 'Ordered', 'sl-cart-funnel' ),
			'unsub'    => __( 'Unsubscribed', 'sl-cart-funnel' ),
			'failed'   => __( 'Failed', 'sl-cart-funnel' ),
		);
		?>
		<div class="slf-card slf-card-flush">
			<div class="slf-table-tools">
				<span class="slf-filters">
					<?php foreach ( $tabs as $k => $label ) : ?>
						<a class="<?php echo $k === $filter ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'who' => $k, 'paged' => 1 ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</span>
			</div>
			<div class="slf-table-scroll">
			<table class="slf-table widefat">
				<thead><tr>
					<th><?php esc_html_e( 'Recipient', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Status', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Opened', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Clicked', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Order', 'sl-cart-funnel' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="5" class="slf-empty"><?php esc_html_e( 'Nobody here yet.', 'sl-cart-funnel' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $rows as $r ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $r->first_name ? $r->first_name : '-' ); ?></strong><br><span class="slf-muted"><?php echo esc_html( $r->email ); ?></span></td>
						<td><span class="slf-badge"><?php echo esc_html( $r->unsubscribed ? __( 'Unsubscribed', 'sl-cart-funnel' ) : ucfirst( $r->status ) ); ?></span></td>
						<td><?php echo $r->opened_at ? esc_html( get_date_from_gmt( $r->opened_at, 'M j, g:i a' ) . ( $r->opens > 1 ? ' (' . (int) $r->opens . 'x)' : '' ) ) : '-'; ?></td>
						<td><?php echo $r->clicked_at ? esc_html( get_date_from_gmt( $r->clicked_at, 'M j, g:i a' ) . ( $r->clicks > 1 ? ' (' . (int) $r->clicks . 'x)' : '' ) ) : '-'; ?></td>
						<td class="num"><?php echo $r->order_id ? '<a href="' . esc_url( admin_url( 'admin.php?page=slcf-analytics&tab=orders&order=' . (int) $r->order_id ) ) . '">#' . esc_html( $r->order_id ) . '</a> ' . wp_kses_post( wc_price( $r->revenue ) ) : '-'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<div class="slf-table-foot"><?php SLCF_Admin::per_page_picker( $total, $per, $paged ); ?><?php SLCF_Admin::pagination( $total, $per, $paged ); ?></div>
		</div>
		<details class="slf-card">
			<summary><strong><?php esc_html_e( 'View the email', 'sl-cart-funnel' ); ?></strong></summary>
			<div class="slf-eb-frame"><iframe title="<?php esc_attr_e( 'Email', 'sl-cart-funnel' ); ?>" srcdoc="<?php echo esc_attr( SLCF_Mail::render( $c ) ); ?>"></iframe></div>
		</details>
		<?php
	}

	/**
	 * Estimated audience size (AJAX).
	 */
	public static function ajax_count() {
		check_ajax_referer( 'slcf_admin', 'nonce' );
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_send_json_error();
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$c = array(
			'audience' => isset( $_POST['audience'] ) ? sanitize_key( $_POST['audience'] ) : 'customers',
			'product'  => isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0,
			'days'     => isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 90,
			'optin'    => ! empty( $_POST['optin'] ),
		);
		// phpcs:enable
		wp_send_json_success( array( 'n' => count( SLCF_Mail::recipients( $c ) ) ) );
	}

	/**
	 * Form and action handler.
	 */
	public static function handle() {
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_campaign' );
		// phpcs:disable WordPress.Security.NonceVerification -- verified above.
		$do   = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : 'save';
		$id   = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		$from = isset( $_REQUEST['from'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['from'] ) ) : '';

		if ( 'new' === $do ) {
			$data  = array(
				'subject' => '',
				'blocks'  => array(),
				'style'   => SLCF_Email_Builder::default_style(),
			);
			$title = __( 'New campaign', 'sl-cart-funnel' );
			if ( 0 === strpos( $from, 'starter:' ) ) {
				$st = SLCF_Mail::starters();
				$k  = substr( $from, 8 );
				if ( isset( $st[ $k ] ) ) {
					$data['subject'] = $st[ $k ]['subject'];
					$data['blocks']  = $st[ $k ]['blocks'];
					$title           = $st[ $k ]['name'];
				}
			} elseif ( 0 === strpos( $from, 'saved:' ) ) {
				$sv = SLCF_Mail::saved_templates();
				$k  = substr( $from, 6 );
				if ( isset( $sv[ $k ] ) ) {
					$data  = array_merge( $data, array_intersect_key( $sv[ $k ], $data ) );
					$title = $sv[ $k ]['name'];
				}
			} else {
				$types          = SLCF_Email_Builder::block_types();
				$data['blocks'] = array(
					array( 'type' => 'logo', 'props' => $types['logo']['props'] ),
					array( 'type' => 'footer', 'props' => array_merge( $types['footer']['props'], array( 'text' => SLCF_Mail::footer_text() ) ) ),
				);
			}
			$new = wp_insert_post(
				array(
					'post_type'   => SLCF_Mail::CPT,
					'post_status' => 'publish',
					'post_title'  => $title,
				)
			);
			SLCF_Mail::put( $new, $data );
			SLCF_Admin::redirect( self::url( array( 'edit' => $new ) ) );
		}
		if ( 'del_tpl' === $do ) {
			$sv = SLCF_Mail::saved_templates();
			unset( $sv[ $from ] );
			update_option( 'slcf_mail_templates', $sv, false );
			SLCF_Admin::redirect( add_query_arg( 'tab', 'templates', self::url() ), 'deleted' );
		}
		if ( ! $id || SLCF_Mail::CPT !== get_post_type( $id ) ) {
			SLCF_Admin::redirect( self::url(), 'error' );
		}
		$c = SLCF_Mail::get( $id );
		if ( 'cancel' === $do ) {
			SLCF_Mail::unschedule( $id );
			SLCF_Mail::put( $id, array( 'status' => 'scheduled' === $c['status'] ? 'draft' : 'cancelled' ) );
			SLCF_Admin::redirect( self::url( array( 'campaign' => $id ) ), 'saved' );
		}
		if ( 'duplicate' === $do ) {
			$copy = wp_insert_post(
				array(
					'post_type'   => SLCF_Mail::CPT,
					'post_status' => 'publish',
					'post_title'  => get_the_title( $id ) . ' ' . __( '(copy)', 'sl-cart-funnel' ),
				)
			);
			SLCF_Mail::put( $copy, array_merge( $c, array( 'status' => 'draft', 'send_at' => 0, 'sent_at' => 0 ) ) );
			SLCF_Admin::redirect( self::url( array( 'edit' => $copy ) ), 'duplicated' );
		}

		// Save the editor form.
		if ( in_array( $c['status'], array( 'sending', 'sent' ), true ) ) {
			SLCF_Admin::redirect( self::url( array( 'campaign' => $id ) ), 'error' );
		}
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => '' !== $name ? $name : __( 'Untitled campaign', 'sl-cart-funnel' ),
			)
		);
		$aud  = isset( $_POST['audience'] ) ? sanitize_key( $_POST['audience'] ) : 'customers';
		$data = array(
			'subject'   => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
			'preheader' => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
			'blocks'    => SLCF_Email_Builder::sanitize_blocks( isset( $_POST['blocks'] ) ? wp_unslash( $_POST['blocks'] ) : '[]' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the builder.
			'style'     => SLCF_Email_Builder::sanitize_style( isset( $_POST['style'] ) ? (array) wp_unslash( $_POST['style'] ) : array() ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by the builder.
			'audience'  => isset( SLCF_Mail::audiences()[ $aud ] ) ? $aud : 'customers',
			'product'   => isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0,
			'days'      => isset( $_POST['days'] ) ? max( 1, absint( $_POST['days'] ) ) : 90,
			'optin'     => empty( $_POST['optin'] ) ? 0 : 1,
		);
		SLCF_Mail::put( $id, $data );
		$c = SLCF_Mail::get( $id );

		if ( 'test' === $do ) {
			$to = isset( $_POST['test_to'] ) ? sanitize_email( wp_unslash( $_POST['test_to'] ) ) : '';
			if ( ! is_email( $to ) ) {
				SLCF_Admin::redirect( self::url( array( 'edit' => $id ) ), 'error' );
			}
			update_user_meta( get_current_user_id(), 'slcf_test_email', $to );
			$fake = (object) array(
				'email'      => $to,
				'first_name' => wp_get_current_user()->first_name,
				'token'      => '',
			);
			$ok   = SLCF_Mail::send( $id, $c, $fake, $to );
			SLCF_Admin::redirect( self::url( array( 'edit' => $id ) ), $ok ? 'sent' : 'notsent' );
		}
		if ( 'save_tpl' === $do ) {
			$sv                                   = SLCF_Mail::saved_templates();
			$sv[ 't' . strtolower( wp_generate_password( 6, false ) ) ] = array(
				'name'    => get_the_title( $id ),
				'subject' => $c['subject'],
				'blocks'  => $c['blocks'],
				'style'   => $c['style'],
			);
			update_option( 'slcf_mail_templates', $sv, false );
			SLCF_Admin::redirect( self::url( array( 'edit' => $id ) ), 'saved' );
		}
		if ( 'send' === $do ) {
			if ( '' === $c['subject'] || ! $c['blocks'] ) {
				SLCF_Admin::redirect( self::url( array( 'edit' => $id ) ), 'error' );
			}
			$when = 0;
			if ( isset( $_POST['when'] ) && 'later' === $_POST['when'] && ! empty( $_POST['send_at'] ) ) {
				$dt   = date_create_immutable( sanitize_text_field( wp_unslash( $_POST['send_at'] ) ), wp_timezone() );
				$when = $dt ? $dt->getTimestamp() : 0;
			}
			SLCF_Mail::queue( $id, $when );
			SLCF_Admin::redirect( self::url( array( 'campaign' => $id ) ), 'saved' );
		}
		// phpcs:enable
		SLCF_Admin::redirect( self::url( array( 'edit' => $id ) ), 'saved' );
	}
}
