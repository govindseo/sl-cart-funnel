<?php
/**
 * PDF invoices, packing slips and shipping labels.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Documents.
 */
class SLCF_Documents {

	const OPT = 'slcf_docs';
	const SEQ = 'slcf_invoice_seq';

	/**
	 * Settings cache.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach' ), 20, 4 );
		add_action( 'wp_ajax_slcf_doc', array( __CLASS__, 'endpoint' ) );
		add_action( 'wp_ajax_nopriv_slcf_doc', array( __CLASS__, 'endpoint' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'account_actions' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_links' ), 20 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'assign_number' ), 5 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'assign_number' ), 5 );
		add_action( 'slcf_docs_cleanup', array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_filter( 'woocommerce_mail_content', array( __CLASS__, 'plain_dashes' ), 99 );
		add_filter( 'wp_mail', array( __CLASS__, 'plain_dashes_mail' ), 99 );
	}

	/**
	 * Replace long dashes with a plain hyphen in WooCommerce email HTML.
	 *
	 * @param string $content Email HTML.
	 * @return string
	 */
	public static function plain_dashes( $content ) {
		return str_replace( array( "\xE2\x80\x94", "\xE2\x80\x93" ), '-', (string) $content );
	}

	/**
	 * Replace long dashes in the subject of every outgoing mail.
	 *
	 * @param array $args wp_mail args.
	 * @return array
	 */
	public static function plain_dashes_mail( $args ) {
		if ( isset( $args['subject'] ) ) {
			$args['subject'] = str_replace( array( "\xE2\x80\x94", "\xE2\x80\x93" ), '-', (string) $args['subject'] );
		}
		return $args;
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'     => 1,
			'name'        => get_bloginfo( 'name' ),
			'address'     => '',
			'phone'       => '',
			'email'       => get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ),
			'gstin'       => '',
			'website'     => home_url( '/' ),
			'logo_id'     => 0,
			'color'       => '#111111',
			'prefix'      => 'INV-',
			'suffix'      => '',
			'padding'     => 4,
			'attach'      => array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' ),
			'my_account'  => 1,
			'show_sku'    => 1,
			'notes'       => '',
			'footer'      => '',
			'label_size'  => '4x6',
			'slip_prices' => 0,
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$saved          = get_option( self::OPT, array() );
			self::$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : '';
	}

	/**
	 * Save settings.
	 *
	 * @param array $values Values.
	 */
	public static function save( $values ) {
		update_option( self::OPT, $values, false );
		self::$settings = null;
	}

	/**
	 * Logo URL.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$id = self::logo_id();
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	/**
	 * Logo attachment for documents: the one chosen in the Invoices settings,
	 * otherwise the site's own logo (Customizer logo, Site logo, then Site icon),
	 * so a fresh install shows the site's branding without any setup.
	 *
	 * @return int
	 */
	public static function logo_id() {
		$ids = array(
			absint( self::setting( 'logo_id' ) ),
			absint( get_theme_mod( 'custom_logo' ) ),
			absint( get_option( 'site_logo' ) ),
			absint( get_option( 'site_icon' ) ),
		);
		foreach ( $ids as $id ) {
			if ( $id && self::logo_file( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Is the logo chosen in settings (true) or taken from the site (false)?
	 *
	 * @return bool
	 */
	public static function logo_is_custom() {
		$id = absint( self::setting( 'logo_id' ) );
		return $id && self::logo_file( $id );
	}

	/**
	 * Local file of a usable logo image (PNG, JPG, GIF or WebP), or ''.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private static function logo_file( $id ) {
		$file = get_attached_file( $id );
		if ( ! $file || ! file_exists( $file ) ) {
			return '';
		}
		$type = wp_check_filetype( $file );
		return ( ! empty( $type['type'] ) && in_array( $type['type'], array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) ? $file : '';
	}

	/**
	 * Load the PDF engine (Dompdf).
	 *
	 * @return bool
	 */
	public static function load_pdf() {
		if ( class_exists( 'WPO\\IPS\\Vendor\\Dompdf\\Dompdf' ) ) {
			return true;
		}
		$files = array(
			SLCF_DIR . 'vendor/pdf/autoload.php',
		);
		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
				if ( class_exists( 'WPO\\IPS\\Vendor\\Dompdf\\Dompdf' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Our private folder in uploads.
	 *
	 * @param string $sub Sub folder.
	 * @return string Path with trailing slash.
	 */
	public static function dir( $sub = '' ) {
		$up   = wp_upload_dir( null, false );
		$base = trailingslashit( $up['basedir'] ) . 'slf-docs/';
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		if ( ! file_exists( $base . '.htaccess' ) ) {
			@file_put_contents( $base . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
			@file_put_contents( $base . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		$dir = $base . ( $sub ? trailingslashit( $sub ) : '' );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	/* -----------------------------------------------------------------
	 * Invoice numbers
	 * -------------------------------------------------------------- */

	/**
	 * Next sequence number (atomic).
	 *
	 * @return int
	 */
	private static function next_seq() {
		global $wpdb;
		if ( false === get_option( self::SEQ ) ) {
			add_option( self::SEQ, 0, '', false );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( CAST( option_value AS UNSIGNED ) + 1 ) WHERE option_name = %s", self::SEQ ) );
		$n = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::SEQ, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return max( 1, $n );
	}

	/**
	 * Number the next invoice will get.
	 *
	 * @return int
	 */
	public static function next_number() {
		return (int) get_option( self::SEQ, 0 ) + 1;
	}

	/**
	 * Set the next invoice number.
	 *
	 * @param int $next Next number.
	 */
	public static function set_next_number( $next ) {
		$next = max( 1, absint( $next ) );
		if ( false === get_option( self::SEQ ) ) {
			add_option( self::SEQ, $next - 1, '', false );
		} else {
			update_option( self::SEQ, $next - 1, false );
		}
	}

	/**
	 * Format a number.
	 *
	 * @param int $seq Sequence.
	 * @return string
	 */
	public static function format_number( $seq ) {
		$s    = self::settings();
		$repl = array(
			'{year}'  => gmdate( 'Y' ),
			'{yy}'    => gmdate( 'y' ),
			'{month}' => gmdate( 'm' ),
		);
		$pad  = max( 0, min( 10, absint( $s['padding'] ) ) );
		return strtr( (string) $s['prefix'], $repl ) . str_pad( (string) $seq, $pad, '0', STR_PAD_LEFT ) . strtr( (string) $s['suffix'], $repl );
	}

	/**
	 * Invoice number for an order.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $create Create when missing.
	 * @return string
	 */
	public static function invoice_number( $order, $create = true ) {
		$num = (string) $order->get_meta( '_slcf_invoice_number' );
		if ( $num ) {
			return $num;
		}
		// Keep numbers made earlier by "PDF Invoices & Packing Slips".
		$old = $order->get_meta( '_wcpdf_invoice_number_data' );
		$old = is_array( $old ) && ! empty( $old['formatted_number'] ) ? $old['formatted_number'] : (string) $order->get_meta( '_wcpdf_invoice_number' );
		if ( $old ) {
			$date = (int) $order->get_meta( '_wcpdf_invoice_date' );
			$order->update_meta_data( '_slcf_invoice_number', $old );
			$order->update_meta_data( '_slcf_invoice_date', $date ? $date : time() );
			$order->save();
			return $old;
		}
		if ( ! $create ) {
			return '';
		}
		// Lock per order so two near-simultaneous requests (checkout, email, thank-you)
		// cannot each mint a number and leave the order with two invoice numbers.
		$id   = $order->get_id();
		$lock = 'slcf_invlock_' . $id;
		$got  = false;
		for ( $i = 0; $i < 30; $i++ ) {
			if ( add_option( $lock, time(), '', 'no' ) ) {
				$got = true;
				break;
			}
			usleep( 100000 );
		}
		// Re-read straight from the database in case another request just set it.
		$fresh = wc_get_order( $id );
		if ( $fresh ) {
			$fresh->read_meta_data( true );
			$num = (string) $fresh->get_meta( '_slcf_invoice_number' );
			if ( $num ) {
				if ( $got ) {
					delete_option( $lock );
				}
				return $num;
			}
			$order = $fresh;
		}
		$seq = self::next_seq();
		$num = self::format_number( $seq );
		$order->update_meta_data( '_slcf_invoice_number', $num );
		$order->update_meta_data( '_slcf_invoice_seq', $seq );
		$order->update_meta_data( '_slcf_invoice_date', time() );
		$order->save();
		if ( $got ) {
			delete_option( $lock );
		}
		$order->add_order_note( sprintf( /* translators: %s: invoice number */ __( 'Invoice %s created.', 'sl-cart-funnel' ), $num ) );
		return $num;
	}

	/**
	 * Give confirmed orders an invoice number.
	 *
	 * @param int $order_id Order id.
	 */
	public static function assign_number( $order_id ) {
		if ( ! self::setting( 'enabled' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order && ! $order->get_parent_id() ) {
			self::invoice_number( $order );
		}
	}

	/**
	 * Invoice date.
	 *
	 * @param WC_Order $order Order.
	 * @return int Timestamp.
	 */
	public static function invoice_date( $order ) {
		$ts = (int) $order->get_meta( '_slcf_invoice_date' );
		if ( ! $ts && $order->get_date_created() ) {
			$ts = $order->get_date_created()->getTimestamp();
		}
		return $ts ? $ts : time();
	}

	/* -----------------------------------------------------------------
	 * Access, links and email attachments
	 * -------------------------------------------------------------- */

	/**
	 * Document URL.
	 *
	 * @param string    $type      invoice|slip.
	 * @param array|int $order_ids Order ids.
	 * @param bool      $customer  Customer link (uses the order key).
	 * @param bool      $download  Force download.
	 * @return string
	 */
	public static function url( $type, $order_ids, $customer = false, $download = false ) {
		$ids  = array_map( 'absint', (array) $order_ids );
		$args = array(
			'action' => 'slcf_doc',
			'type'   => $type,
			'order'  => implode( ',', $ids ),
		);
		if ( $customer && 1 === count( $ids ) ) {
			$order       = wc_get_order( $ids[0] );
			$args['key'] = $order ? $order->get_order_key() : '';
		} else {
			$args['_wpnonce'] = wp_create_nonce( 'slcf_doc' );
		}
		if ( $download ) {
			$args['dl'] = 1;
		}
		return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Serve a PDF.
	 */
	public static function endpoint() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- admin links use a nonce, customer links the order key.
		$type = isset( $_GET['type'] ) && 'slip' === $_GET['type'] ? 'slip' : 'invoice';
		$ids  = isset( $_GET['order'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) ) ) : array();
		$key  = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$dl   = ! empty( $_GET['dl'] );
		$non  = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable
		if ( ! $ids ) {
			wp_die( esc_html__( 'No order selected.', 'sl-cart-funnel' ) );
		}
		$staff = current_user_can( 'edit_shop_orders' ) && wp_verify_nonce( $non, 'slcf_doc' );
		$ids   = array_slice( $ids, 0, 200 );
		if ( ! $staff ) {
			$order = wc_get_order( $ids[0] );
			$owner = $order && ( ( $key && hash_equals( $order->get_order_key(), $key ) ) || ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) );
			if ( 'invoice' !== $type || count( $ids ) > 1 || ! $owner || ! self::setting( 'my_account' ) ) {
				wp_die( esc_html__( 'You are not allowed to view this document.', 'sl-cart-funnel' ), '', array( 'response' => 403 ) );
			}
		}
		$orders = array_filter( array_map( 'wc_get_order', $ids ) );
		$pdf    = self::pdf( $type, $orders );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ) );
		}
		$first = reset( $orders );
		$name  = 'invoice' === $type ? 'Invoice-' . ( 1 === count( $orders ) ? self::invoice_number( $first ) : 'bulk-' . gmdate( 'Ymd-His' ) ) : ( 1 === count( $orders ) ? 'Label-' . $first->get_order_number() : 'Labels-' . gmdate( 'Ymd-His' ) );
		$name  = sanitize_file_name( $name ) . '.pdf';
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $dl ? 'attachment' : 'inline' ) . '; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF bytes.
		exit;
	}

	/**
	 * Attach the invoice to customer emails.
	 *
	 * @param array    $attachments Attachments.
	 * @param string   $email_id    Email id.
	 * @param mixed    $order       Order.
	 * @param WC_Email $email       Email.
	 * @return array
	 */
	public static function attach( $attachments, $email_id, $order = null, $email = null ) {
		if ( ! $order instanceof WC_Order || ! self::setting( 'enabled' ) ) {
			return $attachments;
		}
		$ids = (array) self::setting( 'attach' );
		if ( ! in_array( $email_id, $ids, true ) || $order->has_status( array( 'failed', 'cancelled', 'pending' ) ) ) {
			return $attachments;
		}
		$file = self::file( 'invoice', $order );
		if ( is_wp_error( $file ) ) {
			$order->add_order_note( sprintf( /* translators: %s: error */ __( 'The invoice PDF could not be attached: %s', 'sl-cart-funnel' ), $file->get_error_message() ) );
			return $attachments;
		}
		$attachments[] = $file;
		return $attachments;
	}

	/**
	 * Write a document to a temporary file.
	 *
	 * @param string   $type  Type.
	 * @param WC_Order $order Order.
	 * @return string|WP_Error Path.
	 */
	public static function file( $type, $order ) {
		$pdf = self::pdf( $type, array( $order ) );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		$name = 'invoice' === $type ? 'Invoice-' . self::invoice_number( $order ) : 'Label-' . $order->get_order_number();
		$dir  = self::dir( 'tmp/' . wp_generate_password( 12, false ) );
		$path = $dir . sanitize_file_name( $name ) . '.pdf';
		if ( false === file_put_contents( $path, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'slcf_doc', __( 'Could not write the PDF file.', 'sl-cart-funnel' ) );
		}
		return $path;
	}

	/**
	 * Daily cleanup of temporary files.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'slcf_docs_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'slcf_docs_cleanup' );
		}
	}

	/**
	 * Remove temporary PDFs older than a day.
	 */
	public static function cleanup() {
		$tmp = self::dir( 'tmp' );
		foreach ( (array) glob( $tmp . '*', GLOB_ONLYDIR ) as $dir ) {
			if ( filemtime( $dir ) > time() - DAY_IN_SECONDS ) {
				continue;
			}
			foreach ( (array) glob( trailingslashit( $dir ) . '*' ) as $f ) {
				wp_delete_file( $f );
			}
			@rmdir( $dir ); // phpcs:ignore
		}
	}

	/**
	 * Invoice action in My Account > Orders.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function account_actions( $actions, $order ) {
		if ( self::customer_can_see( $order ) ) {
			$actions['slf-invoice'] = array(
				'url'  => self::url( 'invoice', $order->get_id(), true ),
				'name' => __( 'Invoice', 'sl-cart-funnel' ),
			);
		}
		return $actions;
	}

	/**
	 * Can the customer download the invoice yet?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function customer_can_see( $order ) {
		return $order instanceof WC_Order && self::setting( 'enabled' ) && self::setting( 'my_account' ) && ! $order->get_parent_id()
			&& ( $order->is_paid() || $order->has_status( array( 'processing', 'completed' ) ) );
	}

	/**
	 * Invoice link on the thank you page and the order view.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_links( $order ) {
		if ( ! self::customer_can_see( $order ) ) {
			return;
		}
		echo '<p class="slf-doc-links"><a class="button" href="' . esc_url( self::url( 'invoice', $order->get_id(), true ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Download invoice (PDF)', 'sl-cart-funnel' ) . '</a></p>';
	}

	/* -----------------------------------------------------------------
	 * PDF building
	 * -------------------------------------------------------------- */

	/**
	 * Build a PDF.
	 *
	 * @param string     $type   invoice|slip.
	 * @param WC_Order[] $orders Orders.
	 * @return string|WP_Error PDF bytes.
	 */
	public static function pdf( $type, $orders ) {
		if ( ! self::load_pdf() ) {
			return new WP_Error( 'slcf_doc', __( 'The PDF engine is missing.', 'sl-cart-funnel' ) );
		}
		$orders = array_values( array_filter( (array) $orders ) );
		if ( ! $orders ) {
			return new WP_Error( 'slcf_doc', __( 'No order found.', 'sl-cart-funnel' ) );
		}
		$label = 'slip' === $type && '4x6' === self::setting( 'label_size' );
		$html  = 'invoice' === $type ? self::invoice_html( $orders ) : self::slip_html( $orders, $label );
		try {
			$opt_class = 'WPO\\IPS\\Vendor\\Dompdf\\Options';
			$pdf_class = 'WPO\\IPS\\Vendor\\Dompdf\\Dompdf';
			$options   = new $opt_class();
			$options->set( 'isRemoteEnabled', false );
			$options->set( 'isHtml5ParserEnabled', true );
			$options->set( 'isFontSubsettingEnabled', true );
			$options->set( 'defaultFont', 'DejaVu Sans' );
			// 1 CSS px = 1 pt on A4 so invoices and slips print at a readable size.
			// The 4x6 label is laid out for 96 dpi so everything fits on one label.
			$options->set( 'dpi', $label ? 96 : 72 );
			$options->set( 'tempDir', untrailingslashit( self::dir( 'tmp' ) ) );
			$options->set( 'fontCache', untrailingslashit( self::dir( 'fonts' ) ) );
			$options->set( 'chroot', array( wp_normalize_path( WP_CONTENT_DIR ), wp_normalize_path( ABSPATH ) ) );
			$dompdf = new $pdf_class( $options );
			$dompdf->loadHtml( $html, 'UTF-8' );
			$dompdf->setPaper( $label ? array( 0, 0, 288, 432 ) : 'A4', 'portrait' );
			$dompdf->render();
			return $dompdf->output();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'slcf_doc', $e->getMessage() );
		}
	}

	/**
	 * Money as text.
	 *
	 * @param float    $amount Amount.
	 * @param WC_Order $order  Order.
	 * @return string
	 */
	public static function money( $amount, $order ) {
		$sym = html_entity_decode( get_woocommerce_currency_symbol( $order->get_currency() ), ENT_QUOTES, 'UTF-8' );
		$neg = $amount < 0 ? '-' : '';
		return $neg . $sym . number_format( abs( (float) $amount ), wc_get_price_decimals(), '.', ',' );
	}

	/**
	 * Plain text from a WooCommerce price/HTML string.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function plain( $html ) {
		$t = wp_strip_all_tags( (string) $html );
		$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $t ) );
	}

	/**
	 * Escape for the PDF HTML.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function e( $s ) {
		return esc_html( (string) $s );
	}

	/**
	 * Logo as a data URI (no remote calls in the PDF engine).
	 *
	 * @return string
	 */
	private static function logo_data() {
		$id   = self::logo_id();
		$file = $id ? self::logo_file( $id ) : '';
		if ( ! $file ) {
			return '';
		}
		$type = wp_check_filetype( $file );
		if ( 'image/webp' === $type['type'] ) {
			// The PDF engine cannot draw WebP: convert to PNG in memory.
			if ( ! function_exists( 'imagecreatefromwebp' ) ) {
				return '';
			}
			$im = @imagecreatefromwebp( $file ); // phpcs:ignore
			if ( ! $im ) {
				return '';
			}
			imagesavealpha( $im, true );
			ob_start();
			imagepng( $im );
			$png = (string) ob_get_clean();
			imagedestroy( $im );
			return 'data:image/png;base64,' . base64_encode( $png ); // phpcs:ignore
		}
		return 'data:' . $type['type'] . ';base64,' . base64_encode( (string) file_get_contents( $file ) ); // phpcs:ignore
	}

	/**
	 * Seller block lines.
	 *
	 * @return array
	 */
	private static function seller_lines() {
		$s     = self::settings();
		$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['address'] ) ) );
		if ( $s['phone'] ) {
			$lines[] = __( 'Phone:', 'sl-cart-funnel' ) . ' ' . $s['phone'];
		}
		if ( $s['email'] ) {
			$lines[] = __( 'Email:', 'sl-cart-funnel' ) . ' ' . $s['email'];
		}
		if ( $s['gstin'] ) {
			$lines[] = __( 'GSTIN:', 'sl-cart-funnel' ) . ' ' . $s['gstin'];
		}
		return $lines;
	}

	/**
	 * Address lines.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  billing|shipping.
	 * @return array
	 */
	private static function address_lines( $order, $type ) {
		$a = 'shipping' === $type ? $order->get_address( 'shipping' ) : $order->get_address( 'billing' );
		if ( 'shipping' === $type && empty( $a['address_1'] ) ) {
			$a = $order->get_address( 'billing' );
		}
		$states = WC()->countries->get_states( isset( $a['country'] ) ? $a['country'] : '' );
		$state  = isset( $a['state'] ) && is_array( $states ) && isset( $states[ $a['state'] ] ) ? $states[ $a['state'] ] : ( isset( $a['state'] ) ? $a['state'] : '' );
		$lines  = array(
			trim( $a['first_name'] . ' ' . $a['last_name'] ),
			isset( $a['company'] ) ? $a['company'] : '',
			$a['address_1'],
			isset( $a['address_2'] ) ? $a['address_2'] : '',
			trim( implode( ', ', array_filter( array( trim( (string) $a['city'] ), $state ) ) ) . ( $a['postcode'] ? ' - ' . $a['postcode'] : '' ), ' -' ),
		);
		$phone = 'shipping' === $type && $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();
		if ( $phone ) {
			$lines[] = __( 'Phone:', 'sl-cart-funnel' ) . ' ' . $phone;
		}
		if ( 'billing' === $type && $order->get_billing_email() ) {
			$lines[] = $order->get_billing_email();
		}
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	/**
	 * Amount in words (Indian system for INR).
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function in_words( $amount, $currency ) {
		$whole = (int) floor( $amount + 0.0001 );
		$paise = (int) round( ( $amount - $whole ) * 100 );
		$words = self::words( $whole );
		if ( 'INR' === $currency ) {
			$out = 'Rupees ' . $words . ( $paise ? ' and ' . self::words( $paise ) . ' Paise' : '' ) . ' Only';
		} else {
			$out = $words . ( $paise ? ' and ' . $paise . '/100' : '' ) . ' ' . $currency . ' Only';
		}
		return $out;
	}

	/**
	 * Number to words.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function words( $n ) {
		$ones = array( '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen' );
		$tens = array( '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety' );
		$two  = function ( $x ) use ( $ones, $tens ) {
			if ( $x < 20 ) {
				return $ones[ $x ];
			}
			return trim( $tens[ (int) ( $x / 10 ) ] . ' ' . $ones[ $x % 10 ] );
		};
		$three = function ( $x ) use ( $two, $ones ) {
			$h = (int) ( $x / 100 );
			$r = $x % 100;
			return trim( ( $h ? $ones[ $h ] . ' Hundred' : '' ) . ( $r ? ( $h ? ' ' : '' ) . $two( $r ) : '' ) );
		};
		if ( 0 === $n ) {
			return 'Zero';
		}
		$parts = array();
		$crore = (int) ( $n / 10000000 );
		$n    %= 10000000;
		$lakh  = (int) ( $n / 100000 );
		$n    %= 100000;
		$thou  = (int) ( $n / 1000 );
		$n    %= 1000;
		if ( $crore ) {
			$parts[] = self::words( $crore ) . ' Crore';
		}
		if ( $lakh ) {
			$parts[] = $two( $lakh ) . ' Lakh';
		}
		if ( $thou ) {
			$parts[] = $two( $thou ) . ' Thousand';
		}
		if ( $n ) {
			$parts[] = $three( $n );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Shared CSS.
	 *
	 * @param bool $label 4x6 label.
	 * @return string
	 */
	private static function css( $label = false ) {
		$c = sanitize_hex_color( self::setting( 'color' ) );
		$c = $c ? $c : '#111827';
		$base = '*{box-sizing:border-box}body{font-family:"DejaVu Sans",sans-serif;color:#111;margin:0}table{border-collapse:collapse;width:100%}td,th{vertical-align:top}'
			. '.pb{page-break-after:always}.muted{color:#6b7280}.b{font-weight:bold}.r{text-align:right}.c{text-align:center}.accent{color:' . $c . '}'
			. '.lbl{font-size:7.5px;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;font-weight:bold;margin:0 0 3px}';
		if ( $label ) {
			return $base . '@page{margin:10px}body{font-size:8.5px}.box{border:1.4px solid #111;padding:6px 7px;margin-bottom:6px}.big{font-size:12px;font-weight:bold}.huge{font-size:17px;font-weight:bold}'
				. '.pay{border:2px solid #111;padding:6px;text-align:center;margin-bottom:6px}.pay.cod{background:#111;color:#fff}.items td{padding:2px 0;border-bottom:.5px dashed #999}';
		}
		return $base . '@page{margin:34px 36px 54px}body{font-size:9.5px;line-height:1.45}'
			. '.top td{padding:0}.brand{font-size:19px;font-weight:bold;color:' . $c . '}.title{font-size:20px;font-weight:bold;letter-spacing:1.5px;color:#111827;text-align:right}'
			. '.meta td{padding:1.5px 0;font-size:9px}.meta td.k{color:#6b7280;text-align:right;padding-right:8px;white-space:nowrap}.meta td.v{text-align:right;font-weight:bold}'
			. '.rule{height:1px;background:#111;margin:14px 0 12px}.parties td{width:33.3%;padding-right:14px}'
			. '.items{margin-top:16px}.items th{background:none;color:#111;border-top:1px solid #111;border-bottom:1px solid #111;font-size:8px;text-transform:uppercase;letter-spacing:.6px;padding:6px 7px;text-align:left}.items th.r{text-align:right}'
			. '.items td{padding:7px;border-bottom:1px solid #e5e7eb}.items tr.alt td{background:none}.sku{font-size:8px;color:#6b7280}'
			. '.sum{width:52%;margin-left:48%;margin-top:8px}.sum td{padding:4px 7px}.sum tr.grand td{font-size:12px;font-weight:bold;border-top:1px solid #111;padding-top:7px}.sum tr.hl td{font-weight:bold}'
			. '.badge{display:inline-block;padding:3px 8px;border-radius:3px;font-size:8.5px;font-weight:bold}.paid,.due{background:none;color:#111;border:1px solid #111}'
			. '.words{margin-top:10px;font-size:9px;color:#111}.notes{margin-top:14px;font-size:8.5px;color:#374151}'
			. '.foot{position:fixed;bottom:-36px;left:0;right:0;border-top:1px solid #e5e7eb;padding-top:6px;font-size:7.5px;color:#6b7280;text-align:center}';
	}

	/**
	 * Invoice HTML.
	 *
	 * @param WC_Order[] $orders Orders.
	 * @return string
	 */
	public static function invoice_html( $orders ) {
		$s     = self::settings();
		$logo  = self::logo_data();
		$title = $s['gstin'] ? __( 'TAX INVOICE', 'sl-cart-funnel' ) : __( 'INVOICE', 'sl-cart-funnel' );
		$foot  = $s['footer'] ? $s['footer'] : sprintf( /* translators: %s: shop name */ __( '%s · This is a computer-generated invoice and does not need a signature.', 'sl-cart-funnel' ), $s['name'] );
		$out   = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' . self::css() . '</style></head><body>';
		$out  .= '<div class="foot">' . self::e( $foot ) . '</div>';
		$count = count( $orders );
		foreach ( $orders as $i => $order ) {
			$out .= self::invoice_body( $order, $s, $logo, $title );
			if ( $i < $count - 1 ) {
				$out .= '<div class="pb"></div>';
			}
		}
		return $out . '</body></html>';
	}

	/**
	 * One invoice.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $s     Settings.
	 * @param string   $logo  Logo data URI.
	 * @param string   $title Title.
	 * @return string
	 */
	private static function invoice_body( $order, $s, $logo, $title ) {
		$num      = self::invoice_number( $order );
		$fmt      = get_option( 'date_format' );
		$cod      = class_exists( 'SLCF_COD_Advance' ) ? SLCF_COD_Advance::amounts( $order ) : false;
		$tax      = (float) $order->get_total_tax() > 0;
		$is_paid  = 'cod' !== $order->get_payment_method() && $order->is_paid();
		$h        = '<table class="top"><tr><td style="width:55%">';
		$h       .= $logo ? '<img src="' . esc_attr( $logo ) . '" style="max-height:54px;max-width:210px"><br>' : '<div class="brand">' . self::e( $s['name'] ) . '</div>';
		if ( $logo ) {
			$h .= '<div class="b" style="font-size:11px;margin-top:6px">' . self::e( $s['name'] ) . '</div>';
		}
		foreach ( self::seller_lines() as $line ) {
			$h .= '<div class="muted">' . self::e( $line ) . '</div>';
		}
		$h .= '</td><td style="width:45%"><div class="title">' . self::e( $title ) . '</div><table class="meta" style="margin-top:6px">';
		$meta = array(
			__( 'Invoice No.', 'sl-cart-funnel' )   => $num,
			__( 'Invoice date', 'sl-cart-funnel' )  => date_i18n( $fmt, self::invoice_date( $order ) ),
			__( 'Order No.', 'sl-cart-funnel' )     => '#' . $order->get_order_number(),
			__( 'Order date', 'sl-cart-funnel' )    => $order->get_date_created() ? wc_format_datetime( $order->get_date_created(), $fmt ) : '',
			__( 'Payment', 'sl-cart-funnel' )       => 'cod' === $order->get_payment_method() ? __( 'Cash on Delivery', 'sl-cart-funnel' ) : $order->get_payment_method_title(),
		);
		if ( $order->get_transaction_id() && 'cod' !== $order->get_payment_method() ) {
			$meta[ __( 'Transaction ID', 'sl-cart-funnel' ) ] = $order->get_transaction_id();
		}
		foreach ( $meta as $k => $v ) {
			if ( '' !== (string) $v ) {
				$h .= '<tr><td class="k">' . self::e( $k ) . '</td><td class="v">' . self::e( $v ) . '</td></tr>';
			}
		}
		if ( $cod && $cod['balance'] > 0 && ! $cod['collected'] ) {
			$status = '<span class="badge due">' . self::e( sprintf( /* translators: %s: amount */ __( 'COD · %s due on delivery', 'sl-cart-funnel' ), self::money( $cod['balance'], $order ) ) ) . '</span>';
		} elseif ( $is_paid || ( $cod && $cod['collected'] ) || $order->has_status( 'completed' ) ) {
			$status = '<span class="badge paid">' . self::e( __( 'PAID', 'sl-cart-funnel' ) ) . '</span>';
		} else {
			$status = '<span class="badge due">' . self::e( wc_get_order_status_name( $order->get_status() ) ) . '</span>';
		}
		$h .= '<tr><td class="k">' . self::e( __( 'Status', 'sl-cart-funnel' ) ) . '</td><td class="v">' . $status . '</td></tr></table></td></tr></table>';
		$h .= '<div class="rule"></div>';

		// Parties.
		$h   .= '<table class="parties"><tr><td><div class="lbl">' . self::e( __( 'Bill to', 'sl-cart-funnel' ) ) . '</div>';
		$bill = self::address_lines( $order, 'billing' );
		foreach ( $bill as $j => $line ) {
			$h .= '<div' . ( 0 === $j ? ' class="b"' : '' ) . '>' . self::e( $line ) . '</div>';
		}
		$h .= '</td><td>';
		// Digital-only orders (nothing to ship) have no "Ship to" block.
		if ( $order->get_shipping_method() || $order->get_shipping_address_1() || $order->get_meta( '_slcf_ship_awb' ) ) {
			$h   .= '<div class="lbl">' . self::e( __( 'Ship to', 'sl-cart-funnel' ) ) . '</div>';
			$ship = self::address_lines( $order, 'shipping' );
			foreach ( $ship as $j => $line ) {
				$h .= '<div' . ( 0 === $j ? ' class="b"' : '' ) . '>' . self::e( $line ) . '</div>';
			}
		}
		$h  .= '</td><td>';
		$awb = (string) $order->get_meta( '_slcf_ship_awb' );
		if ( $awb ) {
			$h .= '<div class="lbl">' . self::e( __( 'Shipment', 'sl-cart-funnel' ) ) . '</div>';
			$courier = (string) $order->get_meta( '_slcf_ship_courier' );
			if ( $courier ) {
				$h .= '<div>' . self::e( $courier ) . '</div>';
			}
			$h .= '<div>' . self::e( __( 'Tracking ID:', 'sl-cart-funnel' ) . ' ' . $awb ) . '</div>';
		}
		if ( $order->get_shipping_method() ) {
			$h .= '<div class="lbl" style="margin-top:' . ( $awb ? '8' : '0' ) . 'px">' . self::e( __( 'Shipping method', 'sl-cart-funnel' ) ) . '</div><div>' . self::e( $order->get_shipping_method() ) . '</div>';
		}
		$h .= '</td></tr></table>';

		// Items.
		$h .= '<table class="items"><thead><tr><th style="width:4%">#</th><th>' . self::e( __( 'Item', 'sl-cart-funnel' ) ) . '</th><th class="r" style="width:8%">' . self::e( __( 'Qty', 'sl-cart-funnel' ) ) . '</th><th class="r" style="width:15%">' . self::e( __( 'Price', 'sl-cart-funnel' ) ) . '</th>';
		if ( $tax ) {
			$h .= '<th class="r" style="width:13%">' . self::e( __( 'Tax', 'sl-cart-funnel' ) ) . '</th>';
		}
		$h .= '<th class="r" style="width:16%">' . self::e( __( 'Amount', 'sl-cart-funnel' ) ) . '</th></tr></thead><tbody>';
		$n  = 0;
		foreach ( $order->get_items() as $item ) {
			++$n;
			$qty     = max( 1, (int) $item->get_quantity() );
			$product = $item->get_product();
			$sub     = (float) $item->get_subtotal();
			$name    = '<div class="b">' . self::e( $item->get_name() ) . '</div>';
			$meta    = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
				$meta[] = self::plain( $m->display_key ) . ': ' . self::plain( $m->display_value );
			}
			if ( $meta ) {
				$name .= '<div class="sku">' . self::e( implode( ' · ', $meta ) ) . '</div>';
			}
			if ( $s['show_sku'] && $product && $product->get_sku() ) {
				$name .= '<div class="sku">' . self::e( __( 'SKU:', 'sl-cart-funnel' ) . ' ' . $product->get_sku() ) . '</div>';
			}
			$h .= '<tr' . ( 0 === $n % 2 ? ' class="alt"' : '' ) . '><td>' . $n . '</td><td>' . $name . '</td><td class="r">' . $qty . '</td><td class="r">' . self::e( self::money( $sub / $qty, $order ) ) . '</td>';
			if ( $tax ) {
				$h .= '<td class="r">' . self::e( self::money( (float) $item->get_subtotal_tax(), $order ) ) . '</td>';
				$sub += (float) $item->get_subtotal_tax();
			}
			$h .= '<td class="r">' . self::e( self::money( $sub, $order ) ) . '</td></tr>';
		}
		$h .= '</tbody></table>';

		// Totals.
		$h .= '<table class="sum">';
		foreach ( $order->get_order_item_totals() as $key => $row ) {
			if ( 'payment_method' === $key ) {
				continue;
			}
			$class = 'order_total' === $key ? ' class="grand"' : ( in_array( $key, array( 'slcf_cod_balance', 'slcf_cod_due' ), true ) ? ' class="hl"' : '' );
			$h    .= '<tr' . $class . '><td>' . self::e( rtrim( self::plain( $row['label'] ), ':' ) ) . '</td><td class="r">' . self::e( self::plain( $row['value'] ) ) . '</td></tr>';
		}
		$h .= '</table>';
		$h .= '<div class="words"><span class="muted">' . self::e( __( 'Amount in words:', 'sl-cart-funnel' ) ) . '</span> <span class="b">' . self::e( self::in_words( (float) $order->get_total(), $order->get_currency() ) ) . '</span></div>';

		$note = $order->get_customer_note();
		if ( $note ) {
			$h .= '<div class="notes"><div class="lbl">' . self::e( __( 'Customer note', 'sl-cart-funnel' ) ) . '</div>' . nl2br( self::e( $note ) ) . '</div>';
		}
		if ( $s['notes'] ) {
			$h .= '<div class="notes"><div class="lbl">' . self::e( __( 'Terms & notes', 'sl-cart-funnel' ) ) . '</div>' . nl2br( self::e( $s['notes'] ) ) . '</div>';
		}
		$h .= '<div class="notes c" style="margin-top:22px"><span class="b accent">' . self::e( sprintf( /* translators: %s: shop name */ __( 'Thank you for shopping with %s!', 'sl-cart-funnel' ), $s['name'] ) ) . '</span></div>';
		return $h;
	}

	/**
	 * Packing slip / shipping label HTML.
	 *
	 * @param WC_Order[] $orders Orders.
	 * @param bool       $label  4x6 label.
	 * @return string
	 */
	public static function slip_html( $orders, $label ) {
		$s     = self::settings();
		$out   = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' . self::css( $label ) . '</style></head><body>';
		$count = count( $orders );
		foreach ( $orders as $i => $order ) {
			$out .= $label ? self::label_body( $order, $s ) : self::slip_body( $order, $s );
			if ( $i < $count - 1 ) {
				$out .= '<div class="pb"></div>';
			}
		}
		return $out . '</body></html>';
	}

	/**
	 * Payment info for labels.
	 *
	 * @param WC_Order $order Order.
	 * @return array [is_cod, collect, paid]
	 */
	private static function pay_info( $order ) {
		if ( 'cod' !== $order->get_payment_method() ) {
			return array( false, 0.0, (float) $order->get_total() );
		}
		$a = class_exists( 'SLCF_COD_Advance' ) ? SLCF_COD_Advance::amounts( $order ) : false;
		if ( $a ) {
			return array( true, $a['collected'] ? 0.0 : $a['balance'], $a['paid'] );
		}
		return array( true, (float) $order->get_total(), 0.0 );
	}

	/**
	 * 4x6 label.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $s     Settings.
	 * @return string
	 */
	private static function label_body( $order, $s ) {
		list( $is_cod, $collect, $paid ) = self::pay_info( $order );
		$ship = self::address_lines( $order, 'shipping' );
		$awb  = (string) $order->get_meta( '_slcf_ship_awb' );
		$cour = (string) $order->get_meta( '_slcf_ship_courier' );
		$h    = '<div class="box"><div class="lbl">' . self::e( __( 'Deliver to', 'sl-cart-funnel' ) ) . '</div>';
		foreach ( $ship as $j => $line ) {
			$h .= '<div' . ( 0 === $j ? ' class="big"' : '' ) . '>' . self::e( $line ) . '</div>';
		}
		$h .= '</div>';
		if ( $is_cod && $collect > 0 ) {
			$h .= '<div class="pay cod"><div class="b" style="font-size:9px;letter-spacing:1px">' . self::e( __( 'CASH ON DELIVERY · COLLECT', 'sl-cart-funnel' ) ) . '</div><div class="huge">' . self::e( self::money( $collect, $order ) ) . '</div>';
			if ( $paid > 0 ) {
				$h .= '<div style="font-size:8px">' . self::e( sprintf( /* translators: 1: paid, 2: total */ __( 'Advance paid online: %1$s · Order value: %2$s', 'sl-cart-funnel' ), self::money( $paid, $order ), self::money( (float) $order->get_total(), $order ) ) ) . '</div>';
			}
			$h .= '</div>';
		} else {
			$h .= '<div class="pay"><div class="huge">' . self::e( __( 'PREPAID', 'sl-cart-funnel' ) ) . '</div><div style="font-size:8px">' . self::e( __( 'Do not collect cash', 'sl-cart-funnel' ) ) . '</div></div>';
		}
		$h .= '<div class="box"><table><tr><td><div class="lbl">' . self::e( __( 'Order', 'sl-cart-funnel' ) ) . '</div><div class="big">#' . self::e( $order->get_order_number() ) . '</div><div>' . self::e( $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '' ) . '</div></td>';
		$h .= '<td class="r"><div class="lbl">' . self::e( __( 'Weight', 'sl-cart-funnel' ) ) . '</div><div class="b">' . self::e( self::weight( $order ) ) . '</div></td></tr></table>';
		$h .= '<div style="margin-top:4px">' . self::barcode( (string) $order->get_order_number(), 26, 1.1 ) . '</div></div>';
		if ( $awb ) {
			$h .= '<div class="box"><div class="lbl">' . self::e( $cour ? $cour : __( 'Tracking ID', 'sl-cart-funnel' ) ) . '</div><div class="big">' . self::e( $awb ) . '</div><div style="margin-top:3px">' . self::barcode( $awb, 30, 1.0 ) . '</div></div>';
		}
		$h .= '<div class="box"><div class="lbl">' . self::e( __( 'Items', 'sl-cart-funnel' ) ) . '</div><table class="items">';
		foreach ( $order->get_items() as $item ) {
			$p   = $item->get_product();
			$sku = $p && $p->get_sku() ? ' (' . $p->get_sku() . ')' : '';
			$h  .= '<tr><td>' . self::e( wp_html_excerpt( $item->get_name(), 60, '…' ) . $sku ) . '</td><td class="r b">× ' . (int) $item->get_quantity() . '</td></tr>';
		}
		$h .= '</table></div>';
		$h .= '<div class="box" style="font-size:7.5px"><div class="lbl">' . self::e( __( 'Return address', 'sl-cart-funnel' ) ) . '</div><div class="b">' . self::e( $s['name'] ) . '</div>';
		foreach ( self::seller_lines() as $line ) {
			$h .= '<div>' . self::e( $line ) . '</div>';
		}
		return $h . '</div>';
	}

	/**
	 * A4 packing slip.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $s     Settings.
	 * @return string
	 */
	private static function slip_body( $order, $s ) {
		list( $is_cod, $collect, $paid ) = self::pay_info( $order );
		$logo = self::logo_data();
		$h    = '<table class="top"><tr><td style="width:55%">' . ( $logo ? '<img src="' . esc_attr( $logo ) . '" style="max-height:48px;max-width:200px">' : '<div class="brand">' . self::e( $s['name'] ) . '</div>' ) . '</td>';
		$h   .= '<td><div class="title">' . self::e( __( 'PACKING SLIP', 'sl-cart-funnel' ) ) . '</div><table class="meta"><tr><td class="k">' . self::e( __( 'Order No.', 'sl-cart-funnel' ) ) . '</td><td class="v">#' . self::e( $order->get_order_number() ) . '</td></tr>';
		$h   .= '<tr><td class="k">' . self::e( __( 'Order date', 'sl-cart-funnel' ) ) . '</td><td class="v">' . self::e( $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '' ) . '</td></tr>';
		$h   .= '<tr><td class="k">' . self::e( __( 'Weight', 'sl-cart-funnel' ) ) . '</td><td class="v">' . self::e( self::weight( $order ) ) . '</td></tr></table></td></tr></table><div class="rule"></div>';
		$h   .= '<table class="parties"><tr><td><div class="lbl">' . self::e( __( 'Ship to', 'sl-cart-funnel' ) ) . '</div>';
		foreach ( self::address_lines( $order, 'shipping' ) as $j => $line ) {
			$h .= '<div' . ( 0 === $j ? ' class="b"' : '' ) . '>' . self::e( $line ) . '</div>';
		}
		$h .= '</td><td><div class="lbl">' . self::e( __( 'Payment', 'sl-cart-funnel' ) ) . '</div>';
		if ( $is_cod && $collect > 0 ) {
			$h .= '<div class="b" style="font-size:13px">' . self::e( sprintf( /* translators: %s: amount */ __( 'COD: collect %s', 'sl-cart-funnel' ), self::money( $collect, $order ) ) ) . '</div>';
			if ( $paid > 0 ) {
				$h .= '<div class="muted">' . self::e( sprintf( /* translators: %s: amount */ __( 'Advance paid online: %s', 'sl-cart-funnel' ), self::money( $paid, $order ) ) ) . '</div>';
			}
		} else {
			$h .= '<div class="b" style="font-size:13px">' . self::e( __( 'Prepaid', 'sl-cart-funnel' ) ) . '</div>';
		}
		$h  .= '<div class="muted">' . self::e( sprintf( /* translators: %s: amount */ __( 'Order value: %s', 'sl-cart-funnel' ), self::money( (float) $order->get_total(), $order ) ) ) . '</div></td><td>';
		$awb = (string) $order->get_meta( '_slcf_ship_awb' );
		if ( $awb ) {
			$h .= '<div class="lbl">' . self::e( __( 'Shipment', 'sl-cart-funnel' ) ) . '</div><div>' . self::e( (string) $order->get_meta( '_slcf_ship_courier' ) ) . '</div><div class="b">' . self::e( $awb ) . '</div>';
		}
		$h .= '<div style="margin-top:6px">' . self::barcode( (string) $order->get_order_number(), 28, 1.2 ) . '</div></td></tr></table>';
		$h .= '<table class="items"><thead><tr><th style="width:5%">#</th><th>' . self::e( __( 'Item', 'sl-cart-funnel' ) ) . '</th><th style="width:16%">' . self::e( __( 'SKU', 'sl-cart-funnel' ) ) . '</th><th class="r" style="width:10%">' . self::e( __( 'Qty', 'sl-cart-funnel' ) ) . '</th>' . ( $s['slip_prices'] ? '<th class="r" style="width:16%">' . self::e( __( 'Amount', 'sl-cart-funnel' ) ) . '</th>' : '' ) . '</tr></thead><tbody>';
		$n  = 0;
		foreach ( $order->get_items() as $item ) {
			++$n;
			$p    = $item->get_product();
			$meta = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
				$meta[] = self::plain( $m->display_key ) . ': ' . self::plain( $m->display_value );
			}
			$h .= '<tr' . ( 0 === $n % 2 ? ' class="alt"' : '' ) . '><td>' . $n . '</td><td><div class="b">' . self::e( $item->get_name() ) . '</div>' . ( $meta ? '<div class="sku">' . self::e( implode( ' · ', $meta ) ) . '</div>' : '' ) . '</td><td>' . self::e( $p ? $p->get_sku() : '' ) . '</td><td class="r b">' . (int) $item->get_quantity() . '</td>';
			if ( $s['slip_prices'] ) {
				$h .= '<td class="r">' . self::e( self::money( (float) $item->get_total() + (float) $item->get_total_tax(), $order ) ) . '</td>';
			}
			$h .= '</tr>';
		}
		$h .= '</tbody></table>';
		if ( $order->get_customer_note() ) {
			$h .= '<div class="notes"><div class="lbl">' . self::e( __( 'Customer note', 'sl-cart-funnel' ) ) . '</div>' . nl2br( self::e( $order->get_customer_note() ) ) . '</div>';
		}
		$h .= '<div class="notes" style="margin-top:18px"><div class="lbl">' . self::e( __( 'From', 'sl-cart-funnel' ) ) . '</div><div class="b">' . self::e( $s['name'] ) . '</div>';
		foreach ( self::seller_lines() as $line ) {
			$h .= '<div>' . self::e( $line ) . '</div>';
		}
		return $h . '</div>';
	}

	/**
	 * Order weight as text.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function weight( $order ) {
		$kg = self::weight_kg( $order );
		return $kg > 0 ? rtrim( rtrim( number_format( $kg, 3, '.', '' ), '0' ), '.' ) . ' kg' : ' - ';
	}

	/**
	 * Order weight in kg (product weights, else the shipping default).
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public static function weight_kg( $order ) {
		$w = 0.0;
		foreach ( $order->get_items() as $item ) {
			$p = $item->get_product();
			if ( $p && $p->get_weight() ) {
				$w += (float) wc_get_weight( (float) $p->get_weight(), 'kg' ) * (int) $item->get_quantity();
			}
		}
		if ( $w <= 0 && class_exists( 'SLCF_Shipping' ) ) {
			$w = (float) SLCF_Shipping::setting( 'weight' );
		}
		return round( $w, 3 );
	}

	/**
	 * Code 128 (set B) barcode as an HTML table.
	 *
	 * @param string $text   Text (ASCII 32-126).
	 * @param int    $height Height in px.
	 * @param float  $module Module width in px.
	 * @return string
	 */
	public static function barcode( $text, $height = 30, $module = 1.0 ) {
		$text = preg_replace( '/[^\x20-\x7E]/', '', (string) $text );
		if ( '' === $text ) {
			return '';
		}
		$p     = self::code128_patterns();
		$codes = array( 104 );
		$sum   = 104;
		$len   = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$v       = ord( $text[ $i ] ) - 32;
			$codes[] = $v;
			$sum    += $v * ( $i + 1 );
		}
		$codes[] = $sum % 103;
		$codes[] = 106;
		$hpx   = (int) $height . 'px';
		$quiet = '<td style="width:' . ( 10 * $module ) . 'px;height:' . $hpx . '"></td>';
		$cells = $quiet;
		$total = 20;
		foreach ( $codes as $code ) {
			$widths = str_split( $p[ $code ] );
			foreach ( $widths as $k => $w ) {
				$total += (int) $w;
				$cells .= '<td style="width:' . ( (int) $w * $module ) . 'px;height:' . $hpx . ';' . ( 0 === $k % 2 ? 'background:#000' : '' ) . '"></td>';
			}
		}
		$cells .= $quiet;
		return '<table style="width:' . round( $total * $module, 2 ) . 'px;border-collapse:collapse;table-layout:fixed"><tr>' . $cells . '</tr></table><div style="font-size:7.5px;letter-spacing:1px">' . self::e( $text ) . '</div>';
	}

	/**
	 * Code 128 bar/space widths.
	 *
	 * @return array
	 */
	private static function code128_patterns() {
		return array(
			'212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
			'221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
			'221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
			'212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
			'231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
			'231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
			'314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
			'112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
			'111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
			'214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
			'114131', '311141', '411131', '211412', '211214', '211232', '2331112',
		);
	}
}
