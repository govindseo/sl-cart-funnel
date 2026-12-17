<?php
/**
 * Analytics: Explore (pick dimensions, metrics and filters, like GA4) and
 * the funnel orders list.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Explore and orders.
 */
class SLCF_Admin_Explore {

	/**
	 * Dimensions: key => [label, SQL column(s)].
	 *
	 * @return array
	 */
	public static function dimensions() {
		return array(
			'source_medium' => array( __( 'Source / medium', 'sl-cart-funnel' ), array( 'source', 'medium' ) ),
			'source'        => array( __( 'Traffic source', 'sl-cart-funnel' ), array( 'source' ) ),
			'medium'        => array( __( 'Medium', 'sl-cart-funnel' ), array( 'medium' ) ),
			'campaign'      => array( __( 'Campaign', 'sl-cart-funnel' ), array( 'campaign' ) ),
			'referrer'      => array( __( 'Referring site', 'sl-cart-funnel' ), array( 'referrer' ) ),
			'device'        => array( __( 'Device', 'sl-cart-funnel' ), array( 'device' ) ),
			'funnel'        => array( __( 'Funnel', 'sl-cart-funnel' ), array( 'funnel_id' ) ),
			'step'          => array( __( 'Page (step)', 'sl-cart-funnel' ), array( 'step_id' ) ),
			'date'          => array( __( 'Date', 'sl-cart-funnel' ), array( 'd' ) ),
			'event'         => array( __( 'Event name', 'sl-cart-funnel' ), array( 'event' ) ),
		);
	}

	/**
	 * Metrics: key => [label, type, SQL].
	 *
	 * @return array
	 */
	public static function metrics() {
		return array(
			'users'          => array( __( 'Users', 'sl-cart-funnel' ), 'count', 'COUNT(DISTINCT visitor)' ),
			'sessions'       => array( __( 'Sessions', 'sl-cart-funnel' ), 'count', "COUNT(DISTINCT CASE WHEN session <> '' THEN session ELSE visitor END)" ),
			'views'          => array( __( 'Page views', 'sl-cart-funnel' ), 'count', "SUM(CASE WHEN event = 'view' THEN 1 ELSE 0 END)" ),
			'key_events'     => array( __( 'Key events', 'sl-cart-funnel' ), 'count', "SUM(CASE WHEN event IN ('conversion','optin','offer_accept','bump') THEN 1 ELSE 0 END)" ),
			'orders'         => array( __( 'Orders', 'sl-cart-funnel' ), 'count', "SUM(CASE WHEN event = 'conversion' AND order_id > 0 THEN 1 ELSE 0 END)" ),
			'leads'          => array( __( 'Leads', 'sl-cart-funnel' ), 'count', "SUM(CASE WHEN event = 'optin' THEN 1 ELSE 0 END)" ),
			'revenue'        => array( __( 'Revenue', 'sl-cart-funnel' ), 'money', "SUM(CASE WHEN event IN ('conversion','offer_accept') THEN revenue ELSE 0 END)" ),
			'bump_revenue'   => array( __( 'Order bump revenue', 'sl-cart-funnel' ), 'money', "SUM(CASE WHEN event = 'bump' THEN revenue ELSE 0 END)" ),
			'upsell_revenue' => array( __( 'Upsell revenue', 'sl-cart-funnel' ), 'money', "SUM(CASE WHEN event = 'offer_accept' THEN revenue ELSE 0 END)" ),
			'offers'         => array( __( 'Upsells accepted', 'sl-cart-funnel' ), 'count', "SUM(CASE WHEN event = 'offer_accept' THEN 1 ELSE 0 END)" ),
			'conv_rate'      => array( __( 'Conversion rate', 'sl-cart-funnel' ), 'percent', '' ),
		);
	}

	/**
	 * Event labels.
	 *
	 * @return array
	 */
	public static function events() {
		return array(
			'view'         => __( 'Page view', 'sl-cart-funnel' ),
			'conversion'   => __( 'Purchase / step done', 'sl-cart-funnel' ),
			'optin'        => __( 'Lead form sent', 'sl-cart-funnel' ),
			'bump'         => __( 'Order bump added', 'sl-cart-funnel' ),
			'offer_accept' => __( 'Upsell accepted', 'sl-cart-funnel' ),
			'offer_reject' => __( 'Upsell declined', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Read the explore request.
	 *
	 * @return array
	 */
	public static function request() {
		$dims = self::dimensions();
		$mets = self::metrics();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$dim  = isset( $_GET['dim'] ) ? sanitize_key( $_GET['dim'] ) : 'source_medium';
		$dim2 = isset( $_GET['dim2'] ) ? sanitize_key( $_GET['dim2'] ) : '';
		$m    = isset( $_GET['m'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_GET['m'] ) ) : array( 'users', 'sessions', 'views', 'key_events', 'orders', 'revenue', 'conv_rate' );
		$req  = array(
			'dim'     => isset( $dims[ $dim ] ) ? $dim : 'source_medium',
			'dim2'    => isset( $dims[ $dim2 ] ) && $dim2 !== $dim ? $dim2 : '',
			'm'       => array_values( array_intersect( array_keys( $mets ), $m ) ),
			'funnel'  => isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0,
			'device'  => isset( $_GET['device'] ) ? sanitize_key( $_GET['device'] ) : '',
			'medium'  => isset( $_GET['medium'] ) ? sanitize_text_field( wp_unslash( $_GET['medium'] ) ) : '',
			'q'       => isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '',
			'sort'    => isset( $_GET['sort'] ) ? sanitize_key( $_GET['sort'] ) : '',
			'order'   => isset( $_GET['order'] ) && 'asc' === $_GET['order'] ? 'asc' : 'desc',
			'compare' => ! empty( $_GET['compare'] ),
		);
		// phpcs:enable
		if ( ! $req['m'] ) {
			$req['m'] = array( 'users', 'sessions', 'orders', 'revenue' );
		}
		if ( ! isset( $mets[ $req['sort'] ] ) || ! in_array( $req['sort'], $req['m'], true ) ) {
			$req['sort'] = $req['m'][0];
		}
		return $req;
	}

	/**
	 * Run the query.
	 *
	 * @param array  $req  Request.
	 * @param string $from From (UTC).
	 * @param string $to   To (UTC).
	 * @return array Rows: dims (array of labels), keys, metric values.
	 */
	public static function query( $req, $from, $to ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'slcf_events';
		$dims   = self::dimensions();
		$mets   = self::metrics();
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$cols   = $dims[ $req['dim'] ][1];
		if ( $req['dim2'] ) {
			$cols = array_merge( $cols, $dims[ $req['dim2'] ][1] );
		}
		$cols   = array_values( array_unique( $cols ) );
		$select = array();
		foreach ( $cols as $c ) {
			$select[] = 'd' === $c ? $wpdb->prepare( 'DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d', $offset ) : $c;
		}
		$need = array_unique( array_merge( $req['m'], in_array( 'conv_rate', $req['m'], true ) ? array( 'sessions', 'orders', 'leads' ) : array() ) );
		foreach ( $need as $k ) {
			if ( $mets[ $k ][2] ) {
				$select[] = $mets[ $k ][2] . ' AS ' . $k;
			}
		}
		$where = $wpdb->prepare( 'created_at BETWEEN %s AND %s', $from, $to );
		if ( $req['funnel'] ) {
			$where .= $wpdb->prepare( ' AND funnel_id = %d', $req['funnel'] );
		}
		if ( $req['device'] ) {
			$where .= $wpdb->prepare( ' AND device = %s', $req['device'] );
		}
		if ( '' !== $req['medium'] ) {
			$where .= $wpdb->prepare( ' AND medium = %s', $req['medium'] );
		}
		if ( '' !== $req['q'] ) {
			$like   = '%' . $wpdb->esc_like( $req['q'] ) . '%';
			$where .= $wpdb->prepare( ' AND (source LIKE %s OR medium LIKE %s OR campaign LIKE %s OR referrer LIKE %s)', $like, $like, $like, $like );
		}
		$group = implode( ', ', $cols );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- columns come from a fixed list, the WHERE part is prepared above.
		$rows = $wpdb->get_results( 'SELECT ' . implode( ', ', $select ) . " FROM {$table} WHERE {$where} GROUP BY {$group} LIMIT 5000", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$row = array( 'labels' => array() );
			foreach ( array_filter( array( $req['dim'], $req['dim2'] ) ) as $dk ) {
				$row['labels'][] = self::label( $dk, $r );
			}
			foreach ( $need as $k ) {
				$row[ $k ] = isset( $r[ $k ] ) ? (float) $r[ $k ] : 0;
			}
			if ( in_array( 'conv_rate', $req['m'], true ) ) {
				$row['conv_rate'] = $row['sessions'] ? 100 * ( $row['orders'] + $row['leads'] ) / $row['sessions'] : 0;
			}
			$out[] = $row;
		}
		$sort  = $req['sort'];
		$asc   = 'asc' === $req['order'];
		$by_dt = 'date' === $req['dim'] && ! isset( $_GET['sort'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		usort(
			$out,
			function ( $a, $b ) use ( $sort, $asc, $by_dt ) {
				if ( $by_dt ) {
					return strcmp( $a['labels'][0], $b['labels'][0] );
				}
				$x = $a[ $sort ] <=> $b[ $sort ];
				return $asc ? $x : -$x;
			}
		);
		return $out;
	}

	/**
	 * Human label for a dimension value.
	 *
	 * @param string $dk  Dimension.
	 * @param array  $row DB row.
	 * @return string
	 */
	private static function label( $dk, $row ) {
		switch ( $dk ) {
			case 'source_medium':
				$s = '' !== (string) $row['source'] ? $row['source'] : '(not set)';
				$m = '' !== (string) $row['medium'] ? $row['medium'] : '(not set)';
				return $s . ' / ' . $m;
			case 'funnel':
				$t = $row['funnel_id'] ? get_the_title( (int) $row['funnel_id'] ) : '';
				return $t ? $t : __( '(no funnel)', 'sl-cart-funnel' );
			case 'step':
				$t = $row['step_id'] ? get_the_title( (int) $row['step_id'] ) : '';
				$f = $row['step_id'] ? get_the_title( SLCF_Helper::funnel_id( (int) $row['step_id'] ) ) : '';
				return $t ? ( $f ? $f . ': ' : '' ) . $t : __( '(unknown page)', 'sl-cart-funnel' );
			case 'date':
				return (string) $row['d'];
			case 'event':
				$e = self::events();
				return isset( $e[ $row['event'] ] ) ? $e[ $row['event'] ] : (string) $row['event'];
			case 'device':
				$d = (string) $row['device'];
				return '' !== $d ? ucfirst( $d ) : '(not set)';
			default:
				$col = self::dimensions()[ $dk ][1][0];
				$v   = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
				return '' !== $v ? $v : '(not set)';
		}
	}

	/**
	 * Format a metric.
	 *
	 * @param string $k Metric.
	 * @param float  $v Value.
	 * @return string HTML.
	 */
	public static function fmt( $k, $v ) {
		$type = self::metrics()[ $k ][1];
		if ( 'money' === $type ) {
			return wc_price( $v );
		}
		if ( 'percent' === $type ) {
			return esc_html( number_format_i18n( $v, 1 ) . '%' );
		}
		return esc_html( number_format_i18n( $v ) );
	}

	/**
	 * Explore tab.
	 */
	public static function render() {
		list( $from, $to, $f, $t ) = SLCF_Analytics::request_range();
		$req     = self::request();
		$dims    = self::dimensions();
		$mets    = self::metrics();
		$rows    = self::query( $req, $from, $to );
		$funnels = SLCF_Helper::funnel_choices();
		$per     = SLCF_Admin::per_page( 'explore', 20 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$total   = count( $rows );
		$totals  = array();
		foreach ( $req['m'] as $k ) {
			$totals[ $k ] = 'conv_rate' === $k ? 0 : array_sum( wp_list_pluck( $rows, $k ) );
		}
		if ( in_array( 'conv_rate', $req['m'], true ) ) {
			// Sessions are counted once overall, not summed across rows.
			$all = self::query( array_merge( $req, array( 'dim' => 'device', 'dim2' => '', 'm' => array( 'sessions', 'orders', 'leads', 'conv_rate' ), 'sort' => 'sessions' ) ), $from, $to );
			$s   = array_sum( wp_list_pluck( $all, 'sessions' ) );
			$totals['conv_rate'] = $s ? 100 * ( array_sum( wp_list_pluck( $all, 'orders' ) ) + array_sum( wp_list_pluck( $all, 'leads' ) ) ) / $s : 0;
		}
		$max  = $rows ? max( 1, max( wp_list_pluck( $rows, $req['sort'] ) ) ) : 1;
		$page = array_slice( $rows, ( $paged - 1 ) * $per, $per );
		$keep = array( 'tab' => 'explore' );
		foreach ( array( 'dim', 'dim2', 'funnel', 'device', 'medium', 'q' ) as $k ) {
			if ( $req[ $k ] ) {
				$keep[ $k ] = $req[ $k ];
			}
		}
		$keep['m'] = $req['m'];
		?>
		<?php SLCF_Admin::range_form( 'slcf-analytics', $keep ); ?>
		<form method="get" class="slf-card slf-explore-form">
			<input type="hidden" name="page" value="slcf-analytics" />
			<input type="hidden" name="tab" value="explore" />
			<?php
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			foreach ( array( 'range', 'from', 'to' ) as $k ) {
				if ( isset( $_GET[ $k ] ) ) {
					echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) ) . '" />';
				}
			}
			// phpcs:enable
			?>
			<div class="slf-explore-row">
				<label><span><?php esc_html_e( 'Break down by', 'sl-cart-funnel' ); ?></span>
					<select name="dim">
						<?php foreach ( $dims as $k => $d ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $req['dim'], $k ); ?>><?php echo esc_html( $d[0] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Then by (optional)', 'sl-cart-funnel' ); ?></span>
					<select name="dim2">
						<option value=""><?php esc_html_e( 'None', 'sl-cart-funnel' ); ?></option>
						<?php foreach ( $dims as $k => $d ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $req['dim2'], $k ); ?>><?php echo esc_html( $d[0] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Funnel', 'sl-cart-funnel' ); ?></span>
					<select name="funnel">
						<option value="0"><?php esc_html_e( 'All funnels', 'sl-cart-funnel' ); ?></option>
						<?php foreach ( $funnels as $id => $name ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $req['funnel'], $id ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Device', 'sl-cart-funnel' ); ?></span>
					<select name="device">
						<option value=""><?php esc_html_e( 'All devices', 'sl-cart-funnel' ); ?></option>
						<?php foreach ( array( 'mobile' => __( 'Mobile', 'sl-cart-funnel' ), 'desktop' => __( 'Desktop', 'sl-cart-funnel' ), 'tablet' => __( 'Tablet', 'sl-cart-funnel' ) ) as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $req['device'], $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Medium', 'sl-cart-funnel' ); ?></span>
					<select name="medium">
						<option value=""><?php esc_html_e( 'All', 'sl-cart-funnel' ); ?></option>
						<?php foreach ( array( 'cpc', 'paid', 'social', 'organic', 'referral', 'email', 'ai', '(none)' ) as $m ) : ?>
							<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $req['medium'], $m ); ?>><?php echo esc_html( $m ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Source, campaign or site contains', 'sl-cart-funnel' ); ?></span>
					<input type="search" name="q" value="<?php echo esc_attr( $req['q'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. facebook', 'sl-cart-funnel' ); ?>" />
				</label>
			</div>
			<fieldset class="slf-explore-metrics">
				<legend><?php esc_html_e( 'Show these numbers', 'sl-cart-funnel' ); ?></legend>
				<?php foreach ( $mets as $k => $m ) : ?>
					<label><input type="checkbox" name="m[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $req['m'], true ) ); ?> /> <?php echo esc_html( $m[0] ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<p><button class="button button-primary"><?php esc_html_e( 'Apply', 'sl-cart-funnel' ); ?></button> <a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-analytics&tab=explore' ) ); ?>"><?php esc_html_e( 'Reset', 'sl-cart-funnel' ); ?></a></p>
		</form>

		<?php
		// Trend of the chosen numbers over time (tick boxes to show or hide).
		$series = array();
		if ( 'date' !== $req['dim'] ) {
			$daily = self::query( array_merge( $req, array( 'dim' => 'date', 'dim2' => '' ) ), $from, $to );
			foreach ( array_diff( $req['m'], array( 'conv_rate' ) ) as $k ) {
				$series[ $k ] = array(
					'label' => $mets[ $k ][0],
					'type'  => 'money' === $mets[ $k ][1] ? 'money' : 'count',
					'data'  => array(),
				);
				foreach ( $daily as $dr ) {
					$series[ $k ]['data'][ $dr['labels'][0] ] = $dr[ $k ];
				}
			}
		}
		?>
		<?php if ( $series ) : ?>
			<div class="slf-card">
				<h2><?php esc_html_e( 'Over time', 'sl-cart-funnel' ); ?></h2>
				<?php SLCF_Admin::report_chart( $series, $f, $t, array_slice( array_keys( $series ), 0, 3 ) ); ?>
			</div>
		<?php endif; ?>

		<div class="slf-card slf-card-flush">
			<div class="slf-table-tools">
				<strong><?php echo esc_html( $dims[ $req['dim'] ][0] . ( $req['dim2'] ? ' + ' . $dims[ $req['dim2'] ][0] : '' ) ); ?></strong>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'export', 'csv' ), 'slcf_explore_csv' ) ); ?>"><?php esc_html_e( 'Export CSV', 'sl-cart-funnel' ); ?></a>
			</div>
			<div class="slf-table-scroll">
			<table class="slf-table widefat slf-explore-table">
				<thead>
					<tr>
						<th><?php echo esc_html( $dims[ $req['dim'] ][0] ); ?></th>
						<?php if ( $req['dim2'] ) : ?>
							<th><?php echo esc_html( $dims[ $req['dim2'] ][0] ); ?></th>
						<?php endif; ?>
						<?php foreach ( $req['m'] as $k ) : ?>
							<?php $is = $req['sort'] === $k; ?>
							<th class="num"><a href="<?php echo esc_url( add_query_arg( array( 'sort' => $k, 'order' => $is && 'desc' === $req['order'] ? 'asc' : 'desc', 'paged' => 1 ) ) ); ?>"><?php echo esc_html( $mets[ $k ][0] ); ?><?php echo $is ? ( 'desc' === $req['order'] ? ' &darr;' : ' &uarr;' ) : ''; ?></a></th>
						<?php endforeach; ?>
					</tr>
					<tr class="slf-explore-total">
						<td colspan="<?php echo $req['dim2'] ? 2 : 1; ?>"><?php esc_html_e( 'Total', 'sl-cart-funnel' ); ?></td>
						<?php foreach ( $req['m'] as $k ) : ?>
							<td class="num"><?php echo wp_kses_post( self::fmt( $k, $totals[ $k ] ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="<?php echo esc_attr( count( $req['m'] ) + 2 ); ?>" class="slf-empty"><?php esc_html_e( 'No data for these filters yet. Traffic sources are recorded from version 1.3 onward.', 'sl-cart-funnel' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $page as $r ) : ?>
						<tr>
							<?php foreach ( $r['labels'] as $i => $lab ) : ?>
								<td>
									<?php echo esc_html( $lab ); ?>
									<?php if ( 0 === $i ) : ?>
										<span class="slf-explore-bar" style="width:<?php echo esc_attr( round( 100 * $r[ $req['sort'] ] / $max, 1 ) ); ?>%"></span>
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
							<?php foreach ( $req['m'] as $k ) : ?>
								<td class="num"><?php echo wp_kses_post( self::fmt( $k, $r[ $k ] ) ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<div class="slf-table-foot"><?php SLCF_Admin::per_page_picker( $total, $per, $paged ); ?><?php SLCF_Admin::pagination( $total, $per, $paged ); ?></div>
		</div>
		<p class="description"><?php esc_html_e( 'Sessions end after 30 minutes without activity. Source and medium come from UTM tags (utm_source, utm_medium, utm_campaign), ad click ids (gclid, fbclid, msclkid, ttclid) or the site that sent the visitor. Tag your ad links with UTM so every ad shows up here by name.', 'sl-cart-funnel' ); ?></p>
		<?php
	}

	/**
	 * CSV of the current explore view.
	 */
	public static function maybe_export() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'], $_GET['export'] ) || 'slcf-analytics' !== $_GET['page'] || 'csv' !== $_GET['export'] ) {
			return;
		}
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			return;
		}
		check_admin_referer( 'slcf_explore_csv' );
		list( $from, $to ) = SLCF_Analytics::request_range();
		$req  = self::request();
		$rows = self::query( $req, $from, $to );
		$dims = self::dimensions();
		$mets = self::metrics();
		$head = array( $dims[ $req['dim'] ][0] );
		if ( $req['dim2'] ) {
			$head[] = $dims[ $req['dim2'] ][0];
		}
		foreach ( $req['m'] as $k ) {
			$head[] = $mets[ $k ][0];
		}
		SLCF_Admin::send_csv(
			'explore-' . gmdate( 'Y-m-d' ) . '.csv',
			$head,
			array_map(
				function ( $r ) use ( $req ) {
					$line = $r['labels'];
					foreach ( $req['m'] as $k ) {
						$line[] = round( $r[ $k ], 2 );
					}
					return $line;
				},
				$rows
			)
		);
	}

	/**
	 * Orders tab: every order that went through a funnel.
	 */
	public static function render_orders() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$one = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		if ( $one ) {
			self::render_order( $one );
			return;
		}
		list( $from, $to ) = SLCF_Analytics::request_range();
		$per   = SLCF_Admin::per_page( 'orders', 10 );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$funnel = isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0;
		$scope  = isset( $_GET['scope'] ) ? sanitize_key( $_GET['scope'] ) : 'all';
		// phpcs:enable
		if ( ! in_array( $scope, array( 'all', 'funnel', 'store' ), true ) ) {
			$scope = 'all';
		}
		if ( $funnel ) {
			$scope = 'funnel';
		}
		// All orders (funnel and normal store), like a store report. Drafts and trash are left out by WooCommerce.
		$meta = array();
		if ( 'funnel' === $scope ) {
			$meta = array(
				array(
					'key'     => '_slcf_funnel_id',
					'compare' => 'EXISTS',
				),
			);
		} elseif ( 'store' === $scope ) {
			$meta = array(
				array(
					'key'     => '_slcf_funnel_id',
					'compare' => 'NOT EXISTS',
				),
			);
		}
		if ( $funnel ) {
			$meta = array(
				array(
					'key'   => '_slcf_funnel_id',
					'value' => $funnel,
				),
			);
		}
		$args    = array(
			'limit'        => $per,
			'paged'        => $paged,
			'paginate'     => true,
			'orderby'      => 'date',
			'order'        => 'DESC',
			'type'         => 'shop_order',
			'date_created' => strtotime( $from . ' UTC' ) . '...' . strtotime( $to . ' UTC' ),
		);
		// COD advance payments belong to their COD order, so they are not listed separately.
		$meta[]             = array(
			'key'     => '_slcf_cod_advance_for',
			'compare' => 'NOT EXISTS',
		);
		$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery
		$res     = wc_get_orders( $args );
		$orders  = $res->orders;
		$total   = (int) $res->total;
		$funnels = SLCF_Helper::funnel_choices();
		$keep    = array( 'tab' => 'orders' );
		if ( $funnel ) {
			$keep['funnel'] = $funnel;
		}
		if ( 'all' !== $scope ) {
			$keep['scope'] = $scope;
		}
		SLCF_Admin::range_form( 'slcf-analytics', $keep );
		$sum = SLCF_Analytics::store_summary( $from, $to, $scope, $funnel );
		?>
		<div class="slf-grid slf-grid-4">
			<?php
			SLCF_Admin::card( __( 'Orders', 'sl-cart-funnel' ), number_format_i18n( $sum['orders'] ), __( 'Paid, processing, on hold and completed', 'sl-cart-funnel' ) );
			SLCF_Admin::card( __( 'Net sales', 'sl-cart-funnel' ), wc_price( $sum['revenue'] ), $sum['refunds'] > 0 ? sprintf( /* translators: %s: price */ __( 'Refunds: %s', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( $sum['refunds'] ) ), ENT_QUOTES, 'UTF-8' ) ) : '' );
			SLCF_Admin::card( __( 'Average order value', 'sl-cart-funnel' ), wc_price( $sum['aov'] ) );
			SLCF_Admin::card( __( 'From funnels', 'sl-cart-funnel' ), number_format_i18n( $sum['funnel_orders'] ), sprintf( /* translators: %s: count */ __( 'Store orders: %s', 'sl-cart-funnel' ), number_format_i18n( $sum['store_orders'] ) ) );
			?>
		</div>
		<div class="slf-card slf-card-flush">
			<div class="slf-table-tools">
				<form method="get" class="slf-inline">
					<input type="hidden" name="page" value="slcf-analytics" />
					<input type="hidden" name="tab" value="orders" />
					<select name="scope" onchange="if(this.form.funnel){this.form.funnel.value='0';}this.form.submit()">
						<option value="all" <?php selected( $scope, 'all' ); ?>><?php esc_html_e( 'All orders', 'sl-cart-funnel' ); ?></option>
						<option value="funnel" <?php selected( $scope, 'funnel' ); ?>><?php esc_html_e( 'Funnel orders', 'sl-cart-funnel' ); ?></option>
						<option value="store" <?php selected( $scope, 'store' ); ?>><?php esc_html_e( 'Store orders (no funnel)', 'sl-cart-funnel' ); ?></option>
					</select>
					<select name="funnel" onchange="this.form.scope.value='funnel';this.form.submit()">
						<option value="0"><?php esc_html_e( 'All funnels', 'sl-cart-funnel' ); ?></option>
						<?php foreach ( $funnels as $id => $name ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $funnel, $id ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</form>
				<span class="slf-muted"><?php echo esc_html( sprintf( /* translators: %s: count */ _n( '%s order', '%s orders', $total, 'sl-cart-funnel' ), number_format_i18n( $total ) ) ); ?></span>
			</div>
			<div class="slf-table-scroll">
			<table class="slf-table widefat slf-orders-table">
				<thead><tr>
					<th><?php esc_html_e( 'Order', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Date', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Items', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Channel', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Source', 'sl-cart-funnel' ); ?></th>
					<th><?php esc_html_e( 'Status', 'sl-cart-funnel' ); ?></th>
					<th class="num"><?php esc_html_e( 'Total', 'sl-cart-funnel' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $orders ) : ?>
					<tr><td colspan="8" class="slf-empty"><?php esc_html_e( 'No orders in this period.', 'sl-cart-funnel' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $orders as $o ) : ?>
					<?php $view = add_query_arg( array( 'page' => 'slcf-analytics', 'tab' => 'orders', 'order' => $o->get_id() ), admin_url( 'admin.php' ) ); ?>
					<tr class="slf-click-row" data-href="<?php echo esc_url( $view ); ?>">
						<td><a href="<?php echo esc_url( $view ); ?>"><strong>#<?php echo esc_html( $o->get_order_number() ); ?></strong></a></td>
						<td><?php echo esc_html( $o->get_date_created() ? $o->get_date_created()->date_i18n( 'M j, g:i a' ) : '' ); ?></td>
						<td><?php echo esc_html( trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ? trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) : $o->get_billing_email() ); ?></td>
						<td><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d item', '%d items', $o->get_item_count(), 'sl-cart-funnel' ), $o->get_item_count() ) ); ?></td>
						<?php $ofid = SLCF_Analytics::order_funnel( $o ); ?>
						<td><?php echo $ofid ? '<span class="slf-badge">' . esc_html( get_the_title( $ofid ) ) . '</span>' : esc_html__( 'Store', 'sl-cart-funnel' ); ?></td>
						<td><?php echo esc_html( SLCF_Analytics::order_source( $o ) ); ?></td>
						<td><span class="slf-badge slf-st-<?php echo esc_attr( $o->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></span></td>
						<td class="num"><?php echo wp_kses_post( $o->get_formatted_order_total() ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<div class="slf-table-foot"><?php SLCF_Admin::per_page_picker( $total, $per, $paged ); ?><?php SLCF_Admin::pagination( $total, $per, $paged ); ?></div>
		</div>
		<?php
	}

	/**
	 * One order: customer, where they came from, the funnel journey and
	 * how the sale happened.
	 *
	 * @param int $id Order.
	 */
	public static function render_order( $id ) {
		global $wpdb;
		$o = wc_get_order( $id );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=slcf-analytics&tab=orders' ) ) . '">&larr; ' . esc_html__( 'All orders', 'sl-cart-funnel' ) . '</a></p>';
		if ( ! $o ) {
			echo '<div class="slf-card">' . esc_html__( 'Order not found.', 'sl-cart-funnel' ) . '</div>';
			return;
		}
		$parent = absint( $o->get_meta( '_slcf_parent_order' ) );
		$main   = $parent ? wc_get_order( $parent ) : $o;
		$main   = $main ? $main : $o;
		$fid    = absint( $main->get_meta( '_slcf_funnel_id' ) );
		$src    = (string) $main->get_meta( '_slcf_source' );
		$med    = (string) $main->get_meta( '_slcf_medium' );
		if ( '' === $src ) {
			$src = (string) $main->get_meta( '_wc_order_attribution_utm_source' );
			$med = (string) $main->get_meta( '_wc_order_attribution_utm_medium' );
		}
		if ( '' === $src && $main->get_meta( '_wc_order_attribution_source_type' ) ) {
			$src = 'typein' === $main->get_meta( '_wc_order_attribution_source_type' ) ? '(direct)' : (string) $main->get_meta( '_wc_order_attribution_source_type' );
		}
		$table  = $wpdb->prefix . 'slcf_events';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$conv    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_id = %d AND event = 'conversion' ORDER BY id ASC LIMIT 1", $main->get_id() ) );
		$journey = array();
		if ( $conv ) {
			$journey = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE visitor = %s AND created_at BETWEEN %s AND %s ORDER BY created_at ASC, id ASC LIMIT 60", $conv->visitor, gmdate( 'Y-m-d H:i:s', strtotime( $conv->created_at . ' UTC' ) - 30 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', strtotime( $conv->created_at . ' UTC' ) + 2 * HOUR_IN_SECONDS ) ) );
		}
		$related = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM {$table} WHERE order_id > 0 AND visitor = %s AND order_id <> %d", $conv ? $conv->visitor : '-', $o->get_id() ) );
		// phpcs:enable
		$camp    = (string) $main->get_meta( '_slcf_campaign' );
		$device  = (string) $main->get_meta( '_slcf_device' );
		$ref     = (string) $main->get_meta( '_slcf_referrer' );
		$by      = (string) $main->get_meta( '_slcf_recovered_by_email' );
		$mailc   = absint( $main->get_meta( '_slcf_mail_campaign' ) );
		$names   = array();
		foreach ( SLCF_Cart_Recovery::templates() as $t ) {
			$names[ $t['id'] ] = $t['name'];
		}
		$events  = self::events();
		$first   = $journey ? $journey[0] : null;
		?>
		<div class="slf-order-head">
			<h2>#<?php echo esc_html( $o->get_order_number() ); ?> <span class="slf-badge slf-st-<?php echo esc_attr( $o->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></span></h2>
			<span class="slf-muted"><?php echo esc_html( $o->get_date_created() ? $o->get_date_created()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?></span>
			<a class="button" href="<?php echo esc_url( $o->get_edit_order_url() ); ?>"><?php esc_html_e( 'Open in WooCommerce', 'sl-cart-funnel' ); ?></a>
		</div>
		<div class="slf-grid slf-grid-main">
			<div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Items', 'sl-cart-funnel' ); ?></h3>
					<table class="slf-table widefat">
						<tbody>
						<?php foreach ( $o->get_items() as $it ) : ?>
							<tr>
								<td><?php echo esc_html( $it->get_name() ); ?>
									<?php if ( $it->get_meta( '_slcf_bump' ) ) : ?><span class="slf-badge"><?php esc_html_e( 'Order bump', 'sl-cart-funnel' ); ?></span><?php endif; ?>
								</td>
								<td class="num">x <?php echo esc_html( $it->get_quantity() ); ?></td>
								<td class="num"><?php echo wp_kses_post( wc_price( $it->get_total(), array( 'currency' => $o->get_currency() ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						<tr class="slf-explore-total"><td colspan="2"><?php esc_html_e( 'Total', 'sl-cart-funnel' ); ?></td><td class="num"><?php echo wp_kses_post( $o->get_formatted_order_total() ); ?></td></tr>
						</tbody>
					</table>
					<?php if ( $parent || $related ) : ?>
						<p class="slf-muted">
							<?php
							if ( $parent ) {
								echo esc_html__( 'Upsell order for', 'sl-cart-funnel' ) . ' <a href="' . esc_url( add_query_arg( 'order', $parent ) ) . '">#' . esc_html( $parent ) . '</a>. ';
							}
							foreach ( $related as $rid ) {
								echo '<a href="' . esc_url( add_query_arg( 'order', (int) $rid ) ) . '">#' . esc_html( $rid ) . '</a> ';
							}
							if ( $related ) {
								esc_html_e( '(other orders from the same visitor)', 'sl-cart-funnel' );
							}
							?>
						</p>
					<?php endif; ?>
				</div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Customer journey', 'sl-cart-funnel' ); ?></h3>
					<?php if ( ! $journey ) : ?>
						<p class="slf-muted"><?php esc_html_e( 'No visits recorded for this order (it was placed before tracking started, from the admin, or the visitor blocked cookies).', 'sl-cart-funnel' ); ?></p>
					<?php else : ?>
						<ol class="slf-journey">
							<?php foreach ( $journey as $j ) : ?>
								<li class="slf-journey-<?php echo esc_attr( $j->event ); ?>">
									<span class="slf-journey-time"><?php echo esc_html( get_date_from_gmt( $j->created_at, 'M j, g:i a' ) ); ?></span>
									<strong><?php echo esc_html( isset( $events[ $j->event ] ) ? $events[ $j->event ] : $j->event ); ?></strong>
									<span><?php echo esc_html( $j->step_id ? get_the_title( (int) $j->step_id ) : '' ); ?><?php echo $j->funnel_id ? ' &middot; ' . esc_html( get_the_title( (int) $j->funnel_id ) ) : ''; ?></span>
									<?php if ( (float) $j->revenue > 0 ) : ?><span class="slf-journey-amt"><?php echo wp_kses_post( wc_price( $j->revenue ) ); ?></span><?php endif; ?>
									<?php if ( '' !== (string) $j->source && ( ! isset( $prev_src ) || $prev_src !== $j->source . $j->medium ) ) : ?>
										<span class="slf-muted"><?php echo esc_html( sprintf( /* translators: %s: source */ __( 'from %s', 'sl-cart-funnel' ), $j->source . ' / ' . $j->medium ) ); ?></span>
									<?php endif; ?>
									<?php $prev_src = $j->source . $j->medium; ?>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</div>
			</div>
			<div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Customer', 'sl-cart-funnel' ); ?></h3>
					<p><strong><?php echo esc_html( trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ); ?></strong><br>
					<?php echo esc_html( $o->get_billing_email() ); ?><br><?php echo esc_html( $o->get_billing_phone() ); ?></p>
					<p class="slf-muted"><?php echo esc_html( implode( ', ', array_filter( array( $o->get_billing_city(), $o->get_billing_state(), $o->get_billing_country() ) ) ) ); ?></p>
				</div>
				<div class="slf-card">
					<h3><?php esc_html_e( 'Conversion summary', 'sl-cart-funnel' ); ?></h3>
					<dl class="slf-detail slf-detail-1">
						<div><dt><?php esc_html_e( 'Source / medium', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( '' !== $src ? $src . ( '' !== $med ? ' / ' . $med : '' ) : __( 'Unknown', 'sl-cart-funnel' ) ); ?></dd></div>
						<?php if ( '' !== $camp ) : ?><div><dt><?php esc_html_e( 'Campaign', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( $camp ); ?></dd></div><?php endif; ?>
						<?php if ( '' !== $ref ) : ?><div><dt><?php esc_html_e( 'Referring site', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( $ref ); ?></dd></div><?php endif; ?>
						<?php if ( '' !== $device ) : ?><div><dt><?php esc_html_e( 'Device', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( ucfirst( $device ) ); ?></dd></div><?php endif; ?>
						<div><dt><?php esc_html_e( 'Funnel', 'sl-cart-funnel' ); ?></dt><dd><?php echo $fid ? '<a href="' . esc_url( admin_url( 'admin.php?page=slcf-analytics&funnel=' . $fid ) ) . '">' . esc_html( get_the_title( $fid ) ) . '</a>' : '-'; ?></dd></div>
						<?php if ( $first ) : ?><div><dt><?php esc_html_e( 'First visit', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( get_date_from_gmt( $first->created_at, 'M j, g:i a' ) . ( $first->step_id ? ', ' . get_the_title( (int) $first->step_id ) : '' ) ); ?></dd></div><?php endif; ?>
						<?php if ( $first && $conv ) : ?><div><dt><?php esc_html_e( 'Time to order', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( human_time_diff( strtotime( $first->created_at . ' UTC' ), strtotime( $conv->created_at . ' UTC' ) ) ); ?></dd></div><?php endif; ?>
						<?php if ( $journey ) : ?><div><dt><?php esc_html_e( 'Pages viewed', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( number_format_i18n( count( array_filter( $journey, function ( $j ) { return 'view' === $j->event; } ) ) ) ); ?></dd></div><?php endif; ?>
						<?php if ( '' !== $by ) : ?><div><dt><?php esc_html_e( 'Recovered by email', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( isset( $names[ $by ] ) ? $names[ $by ] : $by ); ?></dd></div><?php endif; ?>
						<?php if ( $mailc ) : ?><div><dt><?php esc_html_e( 'Email campaign', 'sl-cart-funnel' ); ?></dt><dd><a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-carts&tab=campaigns&campaign=' . $mailc ) ); ?>"><?php echo esc_html( get_the_title( $mailc ) ); ?></a></dd></div><?php endif; ?>
						<div><dt><?php esc_html_e( 'Payment', 'sl-cart-funnel' ); ?></dt><dd><?php echo esc_html( $o->get_payment_method_title() ? $o->get_payment_method_title() : '-' ); ?></dd></div>
					</dl>
				</div>
			</div>
		</div>
		<?php
	}
}
