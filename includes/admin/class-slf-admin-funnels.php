<?php
/**
 * Funnels list, funnel builder and step management.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin funnels.
 */
class SLCF_Admin_Funnels {

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'create_funnel', 'save_funnel', 'add_step', 'step_action', 'funnel_action', 'import_funnel', 'delete_template' ) as $a ) {
			add_action( 'admin_post_slcf_' . $a, array( __CLASS__, $a ) );
		}
		add_action( 'wp_ajax_slcf_reorder_steps', array( __CLASS__, 'ajax_reorder' ) );
	}

	/**
	 * Capability + nonce check.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Funnel templates.
	 *
	 * @return array
	 */
	public static function templates() {
		$designed = array();
		foreach ( SLCF_Templates::library() as $key => $t ) {
			$designed[ $key ] = array(
				'name'     => $t['name'],
				'desc'     => $t['desc'],
				'cat'      => $t['cat'],
				'color'    => isset( $t['color'] ) ? $t['color'] : '',
				'designed' => $t['steps'],
				'steps'    => wp_list_pluck( $t['steps'], 0 ),
			);
		}
		$basic = self::basic_templates();
		unset( $basic['store'] ); // The designed store checkout replaces it.
		return $designed + self::saved_templates() + $basic;
	}

	/**
	 * Plain starter templates.
	 *
	 * @return array
	 */
	public static function basic_templates() {
		return array(
			'sales'    => array(
				'name'  => __( 'Simple sales funnel', 'sl-cart-funnel' ),
				'desc'  => __( 'Landing page, checkout with order bump, upsell, downsell and thank you page.', 'sl-cart-funnel' ),
				'steps' => array( 'landing', 'checkout', 'upsell', 'downsell', 'thankyou' ),
			),
			'checkout' => array(
				'name'  => __( 'Checkout funnel', 'sl-cart-funnel' ),
				'desc'  => __( 'A focused checkout, a one-click upsell and a thank you page.', 'sl-cart-funnel' ),
				'steps' => array( 'checkout', 'upsell', 'thankyou' ),
			),
			'store'    => array(
				'name'  => __( 'Store checkout', 'sl-cart-funnel' ),
				'desc'  => __( 'Replace the default WooCommerce checkout for the whole store.', 'sl-cart-funnel' ),
				'steps' => array( 'checkout', 'thankyou' ),
			),
			'lead'     => array(
				'name'  => __( 'Lead funnel', 'sl-cart-funnel' ),
				'desc'  => __( 'Collect emails and phone numbers with an optin page.', 'sl-cart-funnel' ),
				'steps' => array( 'optin', 'thankyou' ),
			),
			'blank'    => array(
				'name'  => __( 'Start from scratch', 'sl-cart-funnel' ),
				'desc'  => __( 'An empty funnel. Add the steps you need.', 'sl-cart-funnel' ),
				'steps' => array(),
			),
		);
	}

	/**
	 * Templates saved by the user (from a funnel, Elementor / block editor pages or an imported JSON file).
	 *
	 * @return array
	 */
	public static function saved_templates() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'slcf_template', 'post_status' => 'private', 'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			$data = json_decode( (string) $p->post_content, true );
			if ( ! is_array( $data ) || empty( $data['steps'] ) ) {
				continue;
			}
			$out[ 'saved-' . $p->ID ] = array(
				'name'  => $p->post_title,
				'desc'  => __( 'Your saved template.', 'sl-cart-funnel' ),
				'cat'   => 'saved',
				'saved' => $p->ID,
				'steps' => array_map( 'sanitize_key', wp_list_pluck( $data['steps'], 'type' ) ),
			);
		}
		return $out;
	}

	/**
	 * Delete a saved template.
	 */
	public static function delete_template() {
		$id = isset( $_GET['tpl'] ) ? absint( $_GET['tpl'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next.
		self::guard( 'slcf_delete_template_' . $id );
		if ( 'slcf_template' === get_post_type( $id ) ) {
			wp_delete_post( $id, true );
		}
		SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels&new=1' ), 'deleted' );
	}

	/**
	 * Save a funnel as a reusable template.
	 *
	 * @param int    $funnel_id Funnel.
	 * @param string $name      Template name.
	 * @return int
	 */
	public static function save_as_template( $funnel_id, $name = '' ) {
		$data = self::export_array( $funnel_id );
		return (int) wp_insert_post(
			array(
				'post_type'    => 'slcf_template',
				'post_status'  => 'private',
				'post_title'   => $name ? $name : get_the_title( $funnel_id ),
				'post_content' => wp_slash( wp_json_encode( $data ) ),
			)
		);
	}

	/**
	 * Default step title.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function default_title( $type ) {
		$t = SLCF_Helper::step_types();
		return isset( $t[ $type ] ) ? $t[ $type ] : __( 'Step', 'sl-cart-funnel' );
	}

	/**
	 * Starter content (block markup) for a step type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function step_content( $type ) {
		$h = function ( $text, $level = 2 ) {
			return '<!-- wp:heading {"textAlign":"center","level":' . $level . '} --><h' . $level . ' class="wp-block-heading has-text-align-center">' . esc_html( $text ) . '</h' . $level . '><!-- /wp:heading -->';
		};
		$p = function ( $text ) {
			return '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';
		};
		$sc = function ( $code ) {
			return '<!-- wp:shortcode -->' . $code . '<!-- /wp:shortcode -->';
		};
		switch ( $type ) {
			case 'landing':
				return $h( __( 'Your headline goes here', 'sl-cart-funnel' ), 1 ) . $p( __( 'Explain the main benefit of your offer in one or two sentences.', 'sl-cart-funnel' ) ) . $sc( '[slcf_next_step text="' . esc_attr__( 'Yes, I want this!', 'sl-cart-funnel' ) . '"]' );
			case 'checkout':
				return $sc( '[slcf_checkout]' );
			case 'upsell':
				return $h( __( 'Wait! Your order is not complete yet...', 'sl-cart-funnel' ), 1 ) . $p( __( 'Add this special one-time offer to your order with one click.', 'sl-cart-funnel' ) ) . $sc( '[slcf_offer_layout]' );
			case 'downsell':
				return $h( __( 'How about this instead?', 'sl-cart-funnel' ), 1 ) . $p( __( 'A lighter version at a lower price, only on this page.', 'sl-cart-funnel' ) ) . $sc( '[slcf_offer_layout]' );
			case 'thankyou':
				return $sc( '[slcf_order_details]' );
			case 'optin':
				return $h( __( 'Get your free guide', 'sl-cart-funnel' ), 1 ) . $p( __( 'Enter your details and we will send it right away.', 'sl-cart-funnel' ) ) . $sc( '[slcf_optin]' );
		}
		return '';
	}

	/**
	 * Create a step.
	 *
	 * @param int    $funnel_id Funnel.
	 * @param string $type      Type.
	 * @param string $title     Title.
	 * @param array  $settings  Settings.
	 * @param string $content   Content (null for starter).
	 * @return int
	 */
	public static function create_step( $funnel_id, $type, $title = '', $settings = array(), $content = null ) {
		if ( ! isset( SLCF_Helper::step_types()[ $type ] ) ) {
			$type = 'landing';
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'slcf_step',
				'post_status'  => 'publish',
				'post_title'   => $title ? $title : self::default_title( $type ),
				'post_name'    => sanitize_title( get_the_title( $funnel_id ) . '-' . ( $title ? $title : self::default_title( $type ) ) ),
				'post_content' => null === $content ? self::step_content( $type ) : $content,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, '_slcf_funnel_id', $funnel_id );
		update_post_meta( $id, '_slcf_step_type', $type );
		update_post_meta( $id, '_slcf_settings', wp_parse_args( $settings, SLCF_Helper::default_step_settings( $type ) ) );
		return $id;
	}

	/**
	 * Append a step to a funnel.
	 *
	 * @param int $funnel_id Funnel.
	 * @param int $step_id   Step.
	 */
	public static function append_step( $funnel_id, $step_id ) {
		$steps   = SLCF_Helper::funnel_steps( $funnel_id );
		$steps[] = $step_id;
		update_post_meta( $funnel_id, '_slcf_steps', $steps );
	}

	/**
	 * Put an existing (shared) checkout into a funnel. The funnel's own checkout step,
	 * if the template made one, is replaced in place; a new one is added at the end otherwise.
	 *
	 * @param int $funnel_id Funnel.
	 * @param int $checkout  Existing checkout step.
	 * @return bool
	 */
	public static function use_existing_checkout( $funnel_id, $checkout ) {
		$checkout = SLCF_Helper::control_step( absint( $checkout ) );
		if ( 'slcf_step' !== get_post_type( $checkout ) || 'checkout' !== SLCF_Helper::step_type( $checkout ) || 'trash' === get_post_status( $checkout ) ) {
			return false;
		}
		$steps = SLCF_Helper::funnel_steps( $funnel_id );
		if ( in_array( $checkout, $steps, true ) ) {
			return true;
		}
		foreach ( $steps as $i => $sid ) {
			if ( 'checkout' === SLCF_Helper::step_type( $sid ) && SLCF_Helper::funnel_id( $sid ) === (int) $funnel_id ) {
				$steps[ $i ] = $checkout;
				update_post_meta( $funnel_id, '_slcf_steps', $steps );
				if ( ! SLCF_Helper::funnels_using_step( $sid ) ) {
					wp_delete_post( $sid, true ); // The template's own checkout is not needed any more.
				}
				return true;
			}
		}
		self::append_step( $funnel_id, $checkout );
		return true;
	}

	/**
	 * Before a funnel is deleted: shared checkouts it owns move to another funnel that uses them.
	 *
	 * @param int $funnel_id Funnel being deleted.
	 * @return int[] Steps that were kept.
	 */
	public static function release_shared_steps( $funnel_id ) {
		$kept = array();
		foreach ( SLCF_Helper::funnel_steps( $funnel_id ) as $sid ) {
			if ( SLCF_Helper::funnel_id( $sid ) !== (int) $funnel_id ) {
				$kept[] = $sid; // Another funnel's checkout: never ours to delete.
				continue;
			}
			$others = array_diff( SLCF_Helper::funnels_using_step( $sid ), array( (int) $funnel_id ) );
			if ( $others ) {
				$new_owner = (int) reset( $others );
				update_post_meta( $sid, '_slcf_funnel_id', $new_owner );
				foreach ( (array) SLCF_Helper::step_settings( $sid )['ab_variants'] as $v ) {
					if ( ! empty( $v['id'] ) ) {
						update_post_meta( absint( $v['id'] ), '_slcf_funnel_id', $new_owner );
					}
				}
				$kept[] = $sid;
			}
		}
		return $kept;
	}

	/**
	 * Funnel edit URL.
	 *
	 * @param int $id Funnel.
	 * @return string
	 */
	public static function edit_url( $id ) {
		return admin_url( 'admin.php?page=slcf-funnels&funnel=' . absint( $id ) );
	}

	/**
	 * Router.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$funnel = isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0;
		$new    = isset( $_GET['new'] );
		// phpcs:enable
		echo '<div class="wrap slf-wrap">';
		SLCF_Admin::header( 'slcf-funnels' );
		if ( $funnel && 'slcf_funnel' === get_post_type( $funnel ) ) {
			self::page_edit( $funnel );
		} elseif ( $new ) {
			self::page_new();
		} else {
			self::page_list();
		}
		echo '</div>';
	}

	/**
	 * Funnels list.
	 */
	private static function page_list() {
		$funnels = get_posts(
			array(
				'post_type'      => 'slcf_funnel',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		list( $from, $to ) = SLCF_Analytics::request_range();
		$stats             = SLCF_Analytics::funnel_stats( $from, $to );
		$store             = absint( SLCF_Helper::setting( 'store_checkout' ) );
		?>
		<div class="slf-page-head">
			<h1 class="slf-h1"><?php esc_html_e( 'Funnels', 'sl-cart-funnel' ); ?></h1>
			<div>
				<button type="button" class="button" data-slf-toggle="#slf-import"><?php esc_html_e( 'Import', 'sl-cart-funnel' ); ?></button>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels&new=1' ) ); ?>"><?php esc_html_e( '+ Create funnel', 'sl-cart-funnel' ); ?></a>
			</div>
		</div>
		<div id="slf-import" class="slf-card" hidden>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="slf-inline">
				<?php wp_nonce_field( 'slcf_import_funnel' ); ?>
				<input type="hidden" name="action" value="slcf_import_funnel" />
				<label><?php esc_html_e( 'Funnel file (.json)', 'sl-cart-funnel' ); ?> <input type="file" name="slcf_file" accept=".json,application/json" required /></label>
				<label><input type="checkbox" name="as_template" value="1" /> <?php esc_html_e( 'Add to my templates instead', 'sl-cart-funnel' ); ?></label>
				<button class="button button-primary"><?php esc_html_e( 'Import', 'sl-cart-funnel' ); ?></button>
			</form>
		</div>
		<div class="slf-card slf-card-flush">
			<table class="slf-table widefat slf-funnels-table">
				<thead><tr><th><?php esc_html_e( 'Funnel', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Steps', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Visits (30d)', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Revenue (30d)', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Status', 'sl-cart-funnel' ); ?></th><th class="num"><?php esc_html_e( 'Actions', 'sl-cart-funnel' ); ?></th></tr></thead>
				<tbody>
				<?php if ( ! $funnels ) : ?>
					<tr><td colspan="6" class="slf-empty">
						<p><?php esc_html_e( 'You have no funnels yet.', 'sl-cart-funnel' ); ?></p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels&new=1' ) ); ?>"><?php esc_html_e( 'Create your first funnel', 'sl-cart-funnel' ); ?></a>
					</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $funnels as $f ) :
					$steps = SLCF_Helper::funnel_steps( $f->ID );
					$r     = isset( $stats[ $f->ID ] ) ? $stats[ $f->ID ] : array();
					$nonce = wp_create_nonce( 'slcf_funnel_action_' . $f->ID );
					$act   = function ( $do ) use ( $f, $nonce ) {
						return admin_url( 'admin-post.php?action=slcf_funnel_action&do=' . $do . '&funnel=' . $f->ID . '&_wpnonce=' . $nonce );
					};
					?>
					<tr>
						<td>
							<a class="slf-funnel-name" href="<?php echo esc_url( self::edit_url( $f->ID ) ); ?>"><?php echo esc_html( $f->post_title ); ?></a>
							<?php if ( $store === $f->ID ) : ?>
								<span class="slf-badge slf-badge-blue"><?php esc_html_e( 'Store checkout', 'sl-cart-funnel' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<span class="slf-step-dots">
							<?php
							foreach ( $steps as $sid ) {
								$type = SLCF_Helper::step_type( $sid );
								echo '<span class="slf-type slf-type-' . esc_attr( $type ) . '" title="' . esc_attr( get_the_title( $sid ) ) . '">' . esc_html( SLCF_Helper::step_types()[ $type ] ) . '</span>';
							}
							?>
							</span>
						</td>
						<td class="num"><?php echo esc_html( number_format_i18n( isset( $r['visits'] ) ? (int) $r['visits'] : 0 ) ); ?></td>
						<td class="num"><?php echo wp_kses_post( wc_price( ( isset( $r['revenue'] ) ? (float) $r['revenue'] : 0 ) + ( isset( $r['offer_revenue'] ) ? (float) $r['offer_revenue'] : 0 ) ) ); ?></td>
						<td>
							<a href="<?php echo esc_url( $act( 'toggle' ) ); ?>" class="slf-switch <?php echo 'publish' === $f->post_status ? 'is-on' : ''; ?>" title="<?php esc_attr_e( 'Turn funnel on or off', 'sl-cart-funnel' ); ?>">
								<span></span><?php echo 'publish' === $f->post_status ? esc_html__( 'Live', 'sl-cart-funnel' ) : esc_html__( 'Off', 'sl-cart-funnel' ); ?>
							</a>
						</td>
						<td class="num slf-row-actions">
							<a href="<?php echo esc_url( self::edit_url( $f->ID ) ); ?>"><?php esc_html_e( 'Edit', 'sl-cart-funnel' ); ?></a>
							<?php if ( $steps ) : ?>
								<a href="<?php echo esc_url( get_permalink( $steps[0] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'sl-cart-funnel' ); ?></a>
							<?php endif; ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-analytics&funnel=' . $f->ID ) ); ?>"><?php esc_html_e( 'Stats', 'sl-cart-funnel' ); ?></a>
							<a href="<?php echo esc_url( $act( 'duplicate' ) ); ?>"><?php esc_html_e( 'Duplicate', 'sl-cart-funnel' ); ?></a>
							<a href="<?php echo esc_url( $act( 'export' ) ); ?>"><?php esc_html_e( 'Export', 'sl-cart-funnel' ); ?></a>
							<a href="<?php echo esc_url( $act( 'save_template' ) ); ?>"><?php esc_html_e( 'Save as template', 'sl-cart-funnel' ); ?></a>
							<a class="slf-danger" data-confirm href="<?php echo esc_url( $act( 'delete' ) ); ?>"><?php esc_html_e( 'Delete', 'sl-cart-funnel' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * New funnel screen.
	 */
	private static function page_new() {
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels' ) ); ?>">&larr; <?php esc_html_e( 'All funnels', 'sl-cart-funnel' ); ?></a></p>
		<h1 class="slf-h1"><?php esc_html_e( 'Create a funnel', 'sl-cart-funnel' ); ?></h1>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-card slf-new-funnel">
			<?php wp_nonce_field( 'slcf_create_funnel' ); ?>
			<input type="hidden" name="action" value="slcf_create_funnel" />
			<p class="slf-field">
				<label for="slf-title"><strong><?php esc_html_e( 'Funnel name', 'sl-cart-funnel' ); ?></strong></label>
				<input type="text" id="slf-title" name="title" class="regular-text" required placeholder="<?php esc_attr_e( 'e.g. Summer sale funnel', 'sl-cart-funnel' ); ?>" />
			</p>
			<?php
			$cats   = array(
				'lead'    => __( 'Lead generation', 'sl-cart-funnel' ),
				'sales'   => __( 'Sales', 'sl-cart-funnel' ),
				'course'  => __( 'Courses', 'sl-cart-funnel' ),
				'digital' => __( 'Digital products', 'sl-cart-funnel' ),
				'store'   => __( 'Store checkout', 'sl-cart-funnel' ),
				'saved'   => __( 'My templates', 'sl-cart-funnel' ),
				'basic'   => __( 'Basic', 'sl-cart-funnel' ),
			);
			$groups = array();
			foreach ( self::templates() as $key => $t ) {
				$c                    = isset( $t['cat'] ) ? $t['cat'] : 'basic';
				$groups[ $c ][ $key ] = $t;
			}
			$el    = SLCF_Templates::elementor_active();
			$first = true;
			?>
			<div class="slf-field">
				<strong><?php esc_html_e( 'Build pages with', 'sl-cart-funnel' ); ?></strong>
				<div class="slf-builder-choice">
					<label class="slf-check"><input type="radio" name="builder" value="elementor" <?php checked( $el ); ?> <?php disabled( ! $el ); ?> /> <?php esc_html_e( 'Elementor', 'sl-cart-funnel' ); ?><?php echo $el ? '' : ' <span class="slf-muted">(' . esc_html__( 'not installed', 'sl-cart-funnel' ) . ')</span>'; ?></label>
					<label class="slf-check"><input type="radio" name="builder" value="blocks" <?php checked( ! $el ); ?> /> <?php esc_html_e( 'Block editor', 'sl-cart-funnel' ); ?></label>
				</div>
				<span class="description"><?php esc_html_e( 'Designed templates are built natively in the editor you pick, so every text, colour, image and section can be changed. You can also code your own pages and save any funnel as a template.', 'sl-cart-funnel' ); ?></span>
			</div>
			<p><strong><?php esc_html_e( 'Choose a template', 'sl-cart-funnel' ); ?></strong></p>
			<?php foreach ( $cats as $c => $label ) : ?>
				<?php
				if ( empty( $groups[ $c ] ) ) {
					if ( 'saved' === $c ) {
						echo '<h3 class="slf-tpl-cat">' . esc_html( $label ) . '</h3><p class="slf-muted">' . esc_html__( 'Use "Save as template" on any funnel (built in Elementor, the block editor or code), or import a template file from the Funnels screen.', 'sl-cart-funnel' ) . '</p>';
					}
					continue;
				}
				?>
				<h3 class="slf-tpl-cat"><?php echo esc_html( $label ); ?></h3>
				<div class="slf-templates">
					<?php foreach ( $groups[ $c ] as $key => $t ) : ?>
						<label class="slf-template">
							<input type="radio" name="template" value="<?php echo esc_attr( $key ); ?>" <?php checked( $first ); ?> />
							<span class="slf-template-box">
								<?php if ( ! empty( $t['color'] ) ) : ?><span class="slf-tpl-swatch" style="background:<?php echo esc_attr( $t['color'] ); ?>"></span><?php endif; ?>
								<strong><?php echo esc_html( $t['name'] ); ?></strong>
								<span><?php echo esc_html( $t['desc'] ); ?></span>
								<span class="slf-step-dots">
									<?php
									foreach ( $t['steps'] as $type ) {
										if ( isset( SLCF_Helper::step_types()[ $type ] ) ) {
											echo '<span class="slf-type slf-type-' . esc_attr( $type ) . '">' . esc_html( SLCF_Helper::step_types()[ $type ] ) . '</span>';
										}
									}
									?>
								</span>
								<?php if ( ! empty( $t['saved'] ) ) : ?>
									<a class="slf-danger slf-tpl-del" data-confirm href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_delete_template&tpl=' . $t['saved'] ), 'slcf_delete_template_' . $t['saved'] ) ); ?>"><?php esc_html_e( 'Delete', 'sl-cart-funnel' ); ?></a>
								<?php endif; ?>
							</span>
						</label>
						<?php $first = false; ?>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<?php $checkouts = SLCF_Helper::checkout_choices(); ?>
			<p class="slf-field">
				<label for="slf-checkout-source"><strong><?php esc_html_e( 'Checkout', 'sl-cart-funnel' ); ?></strong></label>
				<select id="slf-checkout-source" name="checkout_source" style="width:100%;max-width:420px">
					<option value="new"><?php esc_html_e( 'Create a new checkout (from the template)', 'sl-cart-funnel' ); ?></option>
					<?php if ( $checkouts ) : ?>
						<optgroup label="<?php esc_attr_e( 'Use one of your checkouts', 'sl-cart-funnel' ); ?>">
							<?php foreach ( $checkouts as $cid => $clabel ) : ?>
								<option value="<?php echo esc_attr( $cid ); ?>"><?php echo esc_html( $clabel ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
				</select>
				<span class="description"><?php esc_html_e( 'A checkout you pick is shared, not copied: change it once and every funnel that uses it gets the change. After payment, customers still go to the next step of the funnel they came from.', 'sl-cart-funnel' ); ?></span>
			</p>
			<p class="slf-field">
				<label><strong><?php esc_html_e( 'Product to sell on the checkout (optional)', 'sl-cart-funnel' ); ?></strong></label>
				<select class="wc-product-search" name="product" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'sl-cart-funnel' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true" style="width:100%;max-width:420px"></select>
				<span class="description"><?php esc_html_e( 'Leave empty for a store checkout that uses the customer\'s cart.', 'sl-cart-funnel' ); ?></span>
			</p>
			<p class="slf-field">
				<label><strong><?php esc_html_e( 'Upsell product (optional)', 'sl-cart-funnel' ); ?></strong></label>
				<select class="wc-product-search" name="upsell_product" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'sl-cart-funnel' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true" style="width:100%;max-width:420px"></select>
			</p>
			<p><button class="button button-primary button-hero"><?php esc_html_e( 'Create funnel', 'sl-cart-funnel' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Funnel builder.
	 *
	 * @param int $funnel_id Funnel.
	 */
	private static function page_edit( $funnel_id ) {
		$funnel = get_post( $funnel_id );
		$steps  = SLCF_Helper::funnel_steps( $funnel_id );
		list( $from, $to ) = SLCF_Analytics::request_range();
		$stats  = SLCF_Analytics::step_stats( $funnel_id, $from, $to );
		$fnonce = wp_create_nonce( 'slcf_funnel_action_' . $funnel_id );
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels' ) ); ?>">&larr; <?php esc_html_e( 'All funnels', 'sl-cart-funnel' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-page-head slf-funnel-head">
			<?php wp_nonce_field( 'slcf_save_funnel_' . $funnel_id ); ?>
			<input type="hidden" name="action" value="slcf_save_funnel" />
			<input type="hidden" name="funnel" value="<?php echo esc_attr( $funnel_id ); ?>" />
			<input type="text" name="title" class="slf-title-input" value="<?php echo esc_attr( $funnel->post_title ); ?>" aria-label="<?php esc_attr_e( 'Funnel name', 'sl-cart-funnel' ); ?>" />
			<div>
				<label class="slf-toggle-label"><input type="checkbox" name="live" value="1" <?php checked( 'publish', $funnel->post_status ); ?> /> <?php esc_html_e( 'Funnel is live', 'sl-cart-funnel' ); ?></label>
				<button class="button button-primary"><?php esc_html_e( 'Save', 'sl-cart-funnel' ); ?></button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-analytics&funnel=' . $funnel_id ) ); ?>"><?php esc_html_e( 'Analytics', 'sl-cart-funnel' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin-post.php?action=slcf_funnel_action&do=export&funnel=' . $funnel_id . '&_wpnonce=' . $fnonce ) ); ?>"><?php esc_html_e( 'Export', 'sl-cart-funnel' ); ?></a>
			</div>
		</form>
		<?php if ( 'publish' !== $funnel->post_status ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This funnel is off. Only logged-in admins can view its pages.', 'sl-cart-funnel' ); ?></p></div>
		<?php endif; ?>

		<div class="slf-builder">
			<ol class="slf-steps" data-funnel="<?php echo esc_attr( $funnel_id ); ?>">
				<?php if ( ! $steps ) : ?>
					<li class="slf-empty"><?php esc_html_e( 'No steps yet. Add your first step below.', 'sl-cart-funnel' ); ?></li>
				<?php endif; ?>
				<?php
				foreach ( $steps as $i => $sid ) {
					self::render_step_row( $sid, $i + 1, $stats, $funnel_id );
				}
				?>
			</ol>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="slf-card slf-add-step">
				<?php wp_nonce_field( 'slcf_add_step_' . $funnel_id ); ?>
				<input type="hidden" name="action" value="slcf_add_step" />
				<input type="hidden" name="funnel" value="<?php echo esc_attr( $funnel_id ); ?>" />
				<strong><?php esc_html_e( 'Add a step', 'sl-cart-funnel' ); ?></strong>
				<select name="type">
					<?php foreach ( SLCF_Helper::step_types() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="title" placeholder="<?php esc_attr_e( 'Step name (optional)', 'sl-cart-funnel' ); ?>" />
				<?php $checkouts = SLCF_Helper::checkout_choices( $funnel_id ); ?>
				<?php if ( $checkouts ) : ?>
					<select name="existing_checkout" aria-label="<?php esc_attr_e( 'Checkout', 'sl-cart-funnel' ); ?>" title="<?php esc_attr_e( 'For Checkout steps: create a new one or use a checkout you already made (shared, not copied).', 'sl-cart-funnel' ); ?>">
						<option value=""><?php esc_html_e( 'Checkout: create new', 'sl-cart-funnel' ); ?></option>
						<optgroup label="<?php esc_attr_e( 'Checkout: use existing', 'sl-cart-funnel' ); ?>">
							<?php foreach ( $checkouts as $cid => $clabel ) : ?>
								<option value="<?php echo esc_attr( $cid ); ?>"><?php echo esc_html( $clabel ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					</select>
				<?php endif; ?>
				<select name="design" aria-label="<?php esc_attr_e( 'Page design', 'sl-cart-funnel' ); ?>">
					<option value=""><?php esc_html_e( 'Blank page (design it yourself)', 'sl-cart-funnel' ); ?></option>
					<?php
					$types = SLCF_Helper::step_types();
					foreach ( SLCF_Templates::library() as $tkey => $tpl ) {
						echo '<optgroup label="' . esc_attr( $tpl['name'] ) . '">';
						foreach ( $tpl['steps'] as $n => $st ) {
							echo '<option value="' . esc_attr( $tkey . ':' . $n ) . '">' . esc_html( $st[1] . ' (' . ( isset( $types[ $st[0] ] ) ? $types[ $st[0] ] : $st[0] ) . ')' ) . '</option>';
						}
						echo '</optgroup>';
					}
					?>
				</select>
				<?php if ( SLCF_Templates::elementor_active() ) : ?>
					<select name="builder" aria-label="<?php esc_attr_e( 'Build with', 'sl-cart-funnel' ); ?>">
						<option value="elementor"><?php esc_html_e( 'Elementor', 'sl-cart-funnel' ); ?></option>
						<option value="block"><?php esc_html_e( 'Block editor', 'sl-cart-funnel' ); ?></option>
					</select>
				<?php endif; ?>
				<button class="button button-primary"><?php esc_html_e( '+ Add step', 'sl-cart-funnel' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'Pick a ready page design from any template (the step type comes with it), or a blank page to build in Elementor, the block editor or your own code. Each page can use a blank canvas, full width or your theme layout in its Settings.', 'sl-cart-funnel' ); ?></p>
			<p class="description"><?php esc_html_e( 'Drag steps to change their order. Visitors move from top to bottom. After an upsell is accepted, any downsell right after it is skipped automatically.', 'sl-cart-funnel' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render one step row.
	 *
	 * @param int   $sid   Step.
	 * @param int   $num   Position.
	 * @param array $stats Stats.
	 */
	private static function render_step_row( $sid, $num, $stats, $funnel_id = 0 ) {
		$type   = SLCF_Helper::step_type( $sid );
		$s      = SLCF_Helper::step_settings( $sid );
		$nonce  = wp_create_nonce( 'slcf_step_action_' . $sid );
		$act    = function ( $do, $extra = '' ) use ( $sid, $nonce, $funnel_id ) {
			return admin_url( 'admin-post.php?action=slcf_step_action&do=' . $do . '&step=' . $sid . ( $funnel_id ? '&funnel=' . absint( $funnel_id ) : '' ) . $extra . '&_wpnonce=' . $nonce );
		};
		$used_in = 'checkout' === $type ? SLCF_Helper::funnels_using_step( $sid ) : array();
		$owner   = SLCF_Helper::funnel_id( $sid );
		$r      = isset( $stats[ $sid ] ) ? $stats[ $sid ] : array();
		$detail = self::step_summary( $sid, $type, $s );
		?>
		<li class="slf-step" data-id="<?php echo esc_attr( $sid ); ?>">
			<span class="slf-handle dashicons dashicons-menu" title="<?php esc_attr_e( 'Drag to reorder', 'sl-cart-funnel' ); ?>"></span>
			<span class="slf-step-num"><?php echo esc_html( $num ); ?></span>
			<div class="slf-step-main">
				<div class="slf-step-title">
					<span class="slf-type slf-type-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( SLCF_Helper::step_types()[ $type ] ); ?></span>
					<a href="<?php echo esc_url( get_edit_post_link( $sid ) ); ?>"><strong><?php echo esc_html( get_the_title( $sid ) ); ?></strong></a>
					<?php if ( ! empty( $s['ab_enabled'] ) && ! empty( $s['ab_variants'] ) ) : ?>
						<span class="slf-badge slf-badge-purple"><?php esc_html_e( 'A/B test running', 'sl-cart-funnel' ); ?></span>
					<?php endif; ?>
					<?php if ( count( $used_in ) > 1 ) : ?>
						<span class="slf-badge" title="<?php echo esc_attr( implode( ', ', array_map( 'get_the_title', $used_in ) ) ); ?>">
							<?php
							/* translators: %d: number of funnels. */
							echo esc_html( sprintf( _n( 'Shared: used in %d funnel', 'Shared: used in %d funnels', count( $used_in ), 'sl-cart-funnel' ), count( $used_in ) ) );
							?>
						</span>
					<?php endif; ?>
					<?php if ( $funnel_id && $owner && $owner !== (int) $funnel_id ) : ?>
						<span class="slf-muted">
							<?php
							/* translators: %s: funnel name. */
							echo esc_html( sprintf( __( 'from "%s"', 'sl-cart-funnel' ), get_the_title( $owner ) ) );
							?>
						</span>
					<?php endif; ?>
				</div>
				<?php if ( $detail ) : ?>
					<div class="slf-step-detail"><?php echo esc_html( $detail ); ?></div>
				<?php endif; ?>
				<div class="slf-step-url"><a href="<?php echo esc_url( get_permalink( $sid ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_permalink( $sid ) ); ?></a></div>
			</div>
			<div class="slf-step-stats">
				<span><b><?php echo esc_html( number_format_i18n( isset( $r['visits'] ) ? (int) $r['visits'] : 0 ) ); ?></b> <?php esc_html_e( 'visits', 'sl-cart-funnel' ); ?></span>
				<span><b><?php echo esc_html( number_format_i18n( isset( $r['conversions'] ) ? (int) $r['conversions'] : 0 ) ); ?></b> <?php esc_html_e( 'conv.', 'sl-cart-funnel' ); ?></span>
			</div>
			<div class="slf-step-actions">
				<a class="button button-primary" href="<?php echo esc_url( get_edit_post_link( $sid ) ); ?>#slf-step-settings"><?php esc_html_e( 'Settings', 'sl-cart-funnel' ); ?></a>
				<a class="button" href="<?php echo esc_url( get_edit_post_link( $sid ) ); ?>"><?php esc_html_e( 'Edit page', 'sl-cart-funnel' ); ?></a>
				<?php if ( defined( 'ELEMENTOR_VERSION' ) ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'post.php?post=' . $sid . '&action=elementor' ) ); ?>"><?php esc_html_e( 'Elementor', 'sl-cart-funnel' ); ?></a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( get_permalink( $sid ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'sl-cart-funnel' ); ?></a>
				<span class="slf-more">
					<button type="button" class="button slf-more-btn" aria-label="<?php esc_attr_e( 'More actions', 'sl-cart-funnel' ); ?>">&hellip;</button>
					<span class="slf-more-menu">
						<a href="<?php echo esc_url( $act( 'duplicate' ) ); ?>"><?php esc_html_e( 'Duplicate', 'sl-cart-funnel' ); ?></a>
						<a href="<?php echo esc_url( $act( 'ab_add' ) ); ?>"><?php esc_html_e( 'Add A/B variant', 'sl-cart-funnel' ); ?></a>
						<a class="slf-danger" data-confirm href="<?php echo esc_url( $act( 'delete' ) ); ?>"><?php esc_html_e( 'Delete', 'sl-cart-funnel' ); ?></a>
					</span>
				</span>
			</div>
			<?php if ( ! empty( $s['ab_variants'] ) ) : ?>
				<ul class="slf-variants">
					<li>
						<span class="slf-badge"><?php esc_html_e( 'Original', 'sl-cart-funnel' ); ?></span>
						<?php echo esc_html( get_the_title( $sid ) ); ?> - <?php echo esc_html( (int) $s['ab_control_weight'] ); ?>% <?php esc_html_e( 'traffic', 'sl-cart-funnel' ); ?>
						<?php self::variant_stats( $sid, $stats ); ?>
					</li>
					<?php
					foreach ( (array) $s['ab_variants'] as $v ) :
						$vid = absint( $v['id'] );
						if ( ! $vid || ! get_post( $vid ) ) {
							continue;
						}
						?>
						<li>
							<span class="slf-badge slf-badge-purple"><?php esc_html_e( 'Variant', 'sl-cart-funnel' ); ?></span>
							<a href="<?php echo esc_url( get_edit_post_link( $vid ) ); ?>"><?php echo esc_html( get_the_title( $vid ) ); ?></a> - <?php echo esc_html( (int) $v['weight'] ); ?>% <?php esc_html_e( 'traffic', 'sl-cart-funnel' ); ?>
							<?php self::variant_stats( $vid, $stats ); ?>
							<a href="<?php echo esc_url( get_permalink( $vid ) ); ?>?slcf_variant=1" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'sl-cart-funnel' ); ?></a> |
							<a href="<?php echo esc_url( $act( 'ab_winner', '&variant=' . $vid ) ); ?>" data-confirm><?php esc_html_e( 'Declare winner', 'sl-cart-funnel' ); ?></a> |
							<a class="slf-danger" data-confirm href="<?php echo esc_url( $act( 'ab_remove', '&variant=' . $vid ) ); ?>"><?php esc_html_e( 'Remove', 'sl-cart-funnel' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * Inline variant stats.
	 *
	 * @param int   $id    Step.
	 * @param array $stats Stats.
	 */
	private static function variant_stats( $id, $stats ) {
		$r = isset( $stats[ $id ] ) ? $stats[ $id ] : array();
		$u = isset( $r['uniques'] ) ? (int) $r['uniques'] : 0;
		$c = isset( $r['conversions'] ) ? (int) $r['conversions'] : 0;
		/* translators: 1: visitors, 2: conversions, 3: rate */
		echo ' <span class="slf-muted">(' . esc_html( sprintf( __( '%1$d visitors, %2$d conversions, %3$s', 'sl-cart-funnel' ), $u, $c, $u ? number_format_i18n( 100 * $c / $u, 1 ) . '%' : '-' ) ) . ')</span> ';
	}

	/**
	 * One-line summary of a step's setup.
	 *
	 * @param int    $sid  Step.
	 * @param string $type Type.
	 * @param array  $s    Settings.
	 * @return string
	 */
	private static function step_summary( $sid, $type, $s ) {
		if ( 'checkout' === $type ) {
			$names = array();
			foreach ( SLCF_Checkout::step_products( $s ) as $p ) {
				$prod = wc_get_product( $p['product'] );
				if ( $prod ) {
					$names[] = $prod->get_name();
				}
			}
			$bumps = count( SLCF_Checkout::bumps( $s ) );
			$txt   = $names ? implode( ', ', $names ) : __( 'Uses the customer\'s cart', 'sl-cart-funnel' );
			if ( $bumps ) {
				/* translators: %d: number of bumps */
				$txt .= ' | ' . sprintf( _n( '%d order bump', '%d order bumps', $bumps, 'sl-cart-funnel' ), $bumps );
			}
			if ( ! empty( $s['pre_offer']['enabled'] ) ) {
				$txt .= ' | ' . __( 'Pre-checkout offer', 'sl-cart-funnel' );
			}
			return $txt;
		}
		if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
			$prod = wc_get_product( absint( $s['product'] ) );
			return $prod ? $prod->get_name() : __( 'No offer product selected yet', 'sl-cart-funnel' );
		}
		return '';
	}

	/**
	 * Create funnel handler.
	 */
	public static function create_funnel() {
		self::guard( 'slcf_create_funnel' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$title    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$template = isset( $_POST['template'] ) ? sanitize_key( $_POST['template'] ) : 'blank';
		$product  = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
		$upsell   = isset( $_POST['upsell_product'] ) ? absint( $_POST['upsell_product'] ) : 0;
		// phpcs:enable
		$builder   = isset( $_POST['builder'] ) ? sanitize_key( $_POST['builder'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$source    = isset( $_POST['checkout_source'] ) ? absint( $_POST['checkout_source'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$funnel_id = self::build_funnel( $template, $title, $product, $upsell, $builder );
		if ( ! $funnel_id ) {
			SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels' ), 'error' );
		}
		if ( $source ) {
			self::use_existing_checkout( $funnel_id, $source );
		}
		SLCF_Admin::redirect( self::edit_url( $funnel_id ), 'created' );
	}

	/**
	 * Create a funnel from a template (used by the admin form and the MCP / Abilities tools).
	 *
	 * @param string $template Template key.
	 * @param string $title    Title.
	 * @param int    $product  Checkout product.
	 * @param int    $upsell   Upsell / downsell product.
	 * @return int Funnel id, 0 on failure.
	 */
	public static function build_funnel( $template, $title = '', $product = 0, $upsell = 0, $builder = '' ) {
		$templates = self::templates();
		if ( ! isset( $templates[ $template ] ) ) {
			$template = 'blank';
		}
		if ( ! empty( $templates[ $template ]['saved'] ) ) {
			$data = json_decode( (string) get_post_field( 'post_content', $templates[ $template ]['saved'] ), true );
			if ( $title ) {
				$data['title'] = $title;
			}
			$id = self::import_array( $data );
			if ( $id ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			}
			return $id;
		}
		if ( ! in_array( $builder, array( 'blocks', 'elementor' ), true ) ) {
			$builder = SLCF_Templates::elementor_active() ? 'elementor' : 'blocks';
		}
		$funnel_id = wp_insert_post(
			array(
				'post_type'   => 'slcf_funnel',
				'post_status' => 'publish',
				'post_title'  => $title ? $title : __( 'New funnel', 'sl-cart-funnel' ),
			)
		);
		if ( ! $funnel_id || is_wp_error( $funnel_id ) ) {
			return 0;
		}
		$ids      = array();
		$designed = isset( $templates[ $template ]['designed'] ) ? $templates[ $template ]['designed'] : array();
		foreach ( $templates[ $template ]['steps'] as $n => $type ) {
			$settings = array();
			if ( 'checkout' === $type && $product && 'store' !== $template ) {
				$settings['products'] = array(
					array(
						'product'        => $product,
						'qty'            => 1,
						'discount_type'  => 'none',
						'discount_value' => '',
					),
				);
			}
			if ( in_array( $type, array( 'upsell', 'downsell' ), true ) && $upsell ) {
				$settings['product'] = $upsell;
				if ( 'downsell' === $type ) {
					$settings['discount_type']  = 'percent';
					$settings['discount_value'] = 20;
				}
			}
			if ( isset( $designed[ $n ] ) ) {
				if ( ! empty( $designed[ $n ][3] ) && is_array( $designed[ $n ][3] ) ) {
					$settings = array_merge( $settings, $designed[ $n ][3] );
				}
				if ( ! empty( $templates[ $template ]['color'] ) ) {
					$settings['primary_color'] = $templates[ $template ]['color'];
				}
				$sid = self::create_step( $funnel_id, $type, $designed[ $n ][1], $settings, '' );
				if ( $sid ) {
					SLCF_Templates::apply( $sid, $designed[ $n ][2], $builder, $templates[ $template ]['color'] );
				}
				$ids[] = $sid;
			} else {
				$ids[] = self::create_step( $funnel_id, $type, '', $settings );
			}
		}
		update_post_meta( $funnel_id, '_slcf_steps', array_filter( $ids ) );
		if ( 'store' === $template ) {
			$all                   = get_option( 'slcf_settings', array() );
			$all                   = is_array( $all ) ? $all : array();
			$all['store_checkout']   = $funnel_id;
			$store_step              = SLCF_Helper::first_step_of_type( $funnel_id, 'checkout' );
			$all['default_checkout'] = $store_step ? (string) $store_step : 'woo';
			update_option( 'slcf_settings', $all, false );
			SLCF_Helper::flush_settings();
		}
		return $funnel_id;
	}

	/**
	 * Save funnel title / status.
	 */
	public static function save_funnel() {
		$funnel_id = isset( $_POST['funnel'] ) ? absint( $_POST['funnel'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		self::guard( 'slcf_save_funnel_' . $funnel_id );
		if ( 'slcf_funnel' !== get_post_type( $funnel_id ) ) {
			SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels' ), 'error' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		wp_update_post(
			array(
				'ID'          => $funnel_id,
				'post_title'  => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : get_the_title( $funnel_id ),
				'post_status' => ! empty( $_POST['live'] ) ? 'publish' : 'draft',
			)
		);
		// phpcs:enable
		SLCF_Admin::redirect( self::edit_url( $funnel_id ) );
	}

	/**
	 * Add step handler.
	 */
	public static function add_step() {
		$funnel_id = isset( $_POST['funnel'] ) ? absint( $_POST['funnel'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		self::guard( 'slcf_add_step_' . $funnel_id );
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$type    = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : 'landing';
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$design  = isset( $_POST['design'] ) ? sanitize_text_field( wp_unslash( $_POST['design'] ) ) : '';
		$builder = isset( $_POST['builder'] ) && 'block' === $_POST['builder'] ? 'block' : ( SLCF_Templates::elementor_active() ? 'elementor' : 'block' );
		// phpcs:enable
		if ( 'slcf_funnel' !== get_post_type( $funnel_id ) ) {
			SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels' ), 'error' );
		}
		$existing = isset( $_POST['existing_checkout'] ) ? absint( $_POST['existing_checkout'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( $existing && 'checkout' === $type ) {
			$steps = SLCF_Helper::funnel_steps( $funnel_id );
			$ok    = 'checkout' === SLCF_Helper::step_type( $existing ) && ! in_array( SLCF_Helper::control_step( $existing ), $steps, true );
			if ( $ok ) {
				self::append_step( $funnel_id, SLCF_Helper::control_step( $existing ) );
			}
			SLCF_Admin::redirect( self::edit_url( $funnel_id ), $ok ? 'saved' : 'error' );
		}
		$lib = SLCF_Templates::library();
		$pick = null;
		if ( $design && false !== strpos( $design, ':' ) ) {
			list( $tkey, $n ) = explode( ':', $design, 2 );
			if ( isset( $lib[ $tkey ]['steps'][ (int) $n ] ) ) {
				$pick = array( $lib[ $tkey ], $lib[ $tkey ]['steps'][ (int) $n ] );
			}
		}
		if ( $pick ) {
			$st       = $pick[1];
			$settings = isset( $st[3] ) && is_array( $st[3] ) ? $st[3] : array();
			$settings['primary_color'] = $pick[0]['color'];
			$id = self::create_step( $funnel_id, $st[0], $title ? $title : $st[1], $settings, '' );
			if ( $id ) {
				SLCF_Templates::apply( $id, $st[2], $builder, $pick[0]['color'] );
			}
		} else {
			$id = self::create_step( $funnel_id, $type, $title );
		}
		if ( $id ) {
			self::append_step( $funnel_id, $id );
		}
		SLCF_Admin::redirect( self::edit_url( $funnel_id ), $id ? 'saved' : 'error' );
	}

	/**
	 * Copy a step post.
	 *
	 * @param int    $sid       Source.
	 * @param string $suffix    Title suffix.
	 * @param int    $funnel_id Target funnel.
	 * @return int
	 */
	public static function copy_step( $sid, $suffix = '', $funnel_id = 0 ) {
		$post = get_post( $sid );
		if ( ! $post ) {
			return 0;
		}
		$new = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'slcf_step',
					'post_status'  => $post->post_status,
					'post_title'   => $post->post_title . $suffix,
					'post_content' => $post->post_content,
				)
			)
		);
		if ( ! $new || is_wp_error( $new ) ) {
			return 0;
		}
		$skip = array( '_edit_lock', '_edit_last', '_slcf_ab_parent', '_wp_old_slug' );
		foreach ( get_post_meta( $sid ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $v ) {
				add_post_meta( $new, $key, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
		$settings                = SLCF_Helper::step_settings( $new );
		$settings['ab_enabled']  = 0;
		$settings['ab_variants'] = array();
		update_post_meta( $new, '_slcf_settings', $settings );
		update_post_meta( $new, '_slcf_funnel_id', $funnel_id ? $funnel_id : SLCF_Helper::funnel_id( $sid ) );
		return $new;
	}

	/**
	 * Step actions: duplicate, delete, A/B.
	 */
	public static function step_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in guard().
		$sid     = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 0;
		$do      = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		$variant = isset( $_GET['variant'] ) ? absint( $_GET['variant'] ) : 0;
		// phpcs:enable
		self::guard( 'slcf_step_action_' . $sid );
		$funnel_id = SLCF_Helper::funnel_id( $sid );
		$context   = isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		if ( $context && in_array( $sid, SLCF_Helper::funnel_steps( $context ), true ) ) {
			$funnel_id = $context; // A shared checkout opened from another funnel acts on that funnel.
		}
		if ( 'slcf_step' !== get_post_type( $sid ) || ! $funnel_id ) {
			SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels' ), 'error' );
		}
		$steps = SLCF_Helper::funnel_steps( $funnel_id );
		$s     = SLCF_Helper::step_settings( $sid );
		$msg   = 'saved';

		switch ( $do ) {
			case 'duplicate':
				$new = self::copy_step( $sid, ' ' . __( '(copy)', 'sl-cart-funnel' ), $funnel_id );
				if ( $new ) {
					$pos = array_search( $sid, $steps, true );
					array_splice( $steps, false === $pos ? count( $steps ) : $pos + 1, 0, array( $new ) );
					update_post_meta( $funnel_id, '_slcf_steps', $steps );
				}
				$msg = 'duplicated';
				break;

			case 'delete':
				update_post_meta( $funnel_id, '_slcf_steps', array_values( array_diff( $steps, array( $sid ) ) ) );
				$others = array_diff( SLCF_Helper::funnels_using_step( $sid ), array( (int) $funnel_id ) );
				if ( $others ) {
					// Shared checkout: only take it out of this funnel. The other funnels keep it.
					if ( SLCF_Helper::funnel_id( $sid ) === (int) $funnel_id ) {
						$new_owner = (int) reset( $others );
						update_post_meta( $sid, '_slcf_funnel_id', $new_owner );
						foreach ( (array) $s['ab_variants'] as $v ) {
							if ( ! empty( $v['id'] ) ) {
								update_post_meta( absint( $v['id'] ), '_slcf_funnel_id', $new_owner );
							}
						}
					}
					$msg = 'deleted';
					break;
				}
				foreach ( (array) $s['ab_variants'] as $v ) {
					if ( ! empty( $v['id'] ) ) {
						wp_trash_post( absint( $v['id'] ) );
					}
				}
				wp_trash_post( $sid );
				$msg = 'deleted';
				break;

			case 'ab_add':
				$new = self::copy_step( $sid, ' ' . __( '(variant)', 'sl-cart-funnel' ) );
				if ( $new ) {
					update_post_meta( $new, '_slcf_ab_parent', $sid );
					$s['ab_enabled']    = 1;
					$s['ab_variants'][] = array(
						'id'     => $new,
						'weight' => 50,
					);
					$s['ab_control_weight'] = 50;
					update_post_meta( $sid, '_slcf_settings', $s );
				}
				break;

			case 'ab_remove':
				$s['ab_variants'] = array_values(
					array_filter(
						(array) $s['ab_variants'],
						function ( $v ) use ( $variant ) {
							return absint( $v['id'] ) !== $variant;
						}
					)
				);
				if ( ! $s['ab_variants'] ) {
					$s['ab_enabled'] = 0;
				}
				update_post_meta( $sid, '_slcf_settings', $s );
				if ( (int) get_post_meta( $variant, '_slcf_ab_parent', true ) === $sid ) {
					wp_trash_post( $variant );
				}
				$msg = 'deleted';
				break;

			case 'ab_winner':
				if ( (int) get_post_meta( $variant, '_slcf_ab_parent', true ) !== $sid ) {
					$msg = 'error';
					break;
				}
				$pos = array_search( $sid, $steps, true );
				if ( false !== $pos ) {
					$steps[ $pos ] = $variant;
					update_post_meta( $funnel_id, '_slcf_steps', $steps );
				}
				delete_post_meta( $variant, '_slcf_ab_parent' );
				$vs                = SLCF_Helper::step_settings( $variant );
				$vs['ab_enabled']  = 0;
				$vs['ab_variants'] = array();
				update_post_meta( $variant, '_slcf_settings', $vs );
				foreach ( (array) $s['ab_variants'] as $v ) {
					if ( absint( $v['id'] ) !== $variant ) {
						wp_trash_post( absint( $v['id'] ) );
					}
				}
				// Keep the old URL working: give the winner the original slug.
				$slug = get_post_field( 'post_name', $sid );
				wp_update_post(
					array(
						'ID'        => $sid,
						'post_name' => $slug . '-old',
					)
				);
				wp_trash_post( $sid );
				wp_update_post(
					array(
						'ID'        => $variant,
						'post_name' => $slug,
					)
				);
				$msg = 'winner';
				break;
		}
		SLCF_Admin::redirect( self::edit_url( $funnel_id ), $msg );
	}

	/**
	 * Export a funnel to an array.
	 *
	 * @param int $funnel_id Funnel.
	 * @return array
	 */
	public static function export_array( $funnel_id ) {
		$data = array(
			'format'  => 'sl-cart-funnel',
			'version' => SLCF_VERSION,
			'title'   => get_the_title( $funnel_id ),
			'steps'   => array(),
		);
		foreach ( SLCF_Helper::funnel_steps( $funnel_id ) as $sid ) {
			$s                = SLCF_Helper::step_settings( $sid );
			$s['ab_enabled']  = 0;
			$s['ab_variants'] = array();
			$meta = array();
			foreach ( array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_page_settings', '_elementor_version', '_wp_page_template' ) as $mk ) {
				$mv = get_post_meta( $sid, $mk, true );
				if ( '' !== $mv && null !== $mv ) {
					$meta[ $mk ] = $mv;
				}
			}
			$data['steps'][] = array(
				'title'    => get_the_title( $sid ),
				'type'     => SLCF_Helper::step_type( $sid ),
				'content'  => get_post_field( 'post_content', $sid ),
				'settings' => $s,
				'meta'     => $meta,
			);
		}
		return $data;
	}

	/**
	 * Create a funnel from an exported array.
	 *
	 * @param array  $data   Data.
	 * @param string $suffix Title suffix.
	 * @return int
	 */
	public static function import_array( $data, $suffix = '' ) {
		if ( ! is_array( $data ) || empty( $data['steps'] ) || ! is_array( $data['steps'] ) ) {
			return 0;
		}
		$funnel_id = wp_insert_post(
			array(
				'post_type'   => 'slcf_funnel',
				'post_status' => 'draft',
				'post_title'  => sanitize_text_field( isset( $data['title'] ) ? $data['title'] : __( 'Imported funnel', 'sl-cart-funnel' ) ) . $suffix,
			)
		);
		if ( ! $funnel_id || is_wp_error( $funnel_id ) ) {
			return 0;
		}
		$ids = array();
		foreach ( $data['steps'] as $step ) {
			$type     = isset( $step['type'] ) ? sanitize_key( $step['type'] ) : 'landing';
			$settings = SLCF_Admin_Step_Meta::sanitize_settings( $type, isset( $step['settings'] ) && is_array( $step['settings'] ) ? $step['settings'] : array(), false );
			$content  = isset( $step['content'] ) ? wp_kses_post( $step['content'] ) : null;
			$sid      = self::create_step( $funnel_id, $type, sanitize_text_field( isset( $step['title'] ) ? $step['title'] : '' ), $settings, $content );
			if ( $sid && ! empty( $step['meta'] ) && is_array( $step['meta'] ) ) {
				foreach ( array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_page_settings', '_elementor_version', '_wp_page_template' ) as $mk ) {
					if ( ! isset( $step['meta'][ $mk ] ) ) {
						continue;
					}
					$mv = $step['meta'][ $mk ];
					if ( '_elementor_data' === $mk ) {
						$mv = is_string( $mv ) ? $mv : wp_json_encode( $mv );
						if ( ! is_array( json_decode( $mv, true ) ) ) {
							continue;
						}
						$mv = wp_slash( $mv );
					} elseif ( '_elementor_page_settings' === $mk ) {
						$mv = is_array( $mv ) ? $mv : array();
					} else {
						$mv = sanitize_text_field( (string) $mv );
					}
					update_post_meta( $sid, $mk, $mv );
				}
			}
			$ids[] = $sid;
		}
		update_post_meta( $funnel_id, '_slcf_steps', array_values( array_filter( $ids ) ) );
		return $funnel_id;
	}

	/**
	 * Funnel actions: duplicate, delete, export, toggle.
	 */
	public static function funnel_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in guard().
		$funnel_id = isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0;
		$do        = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		// phpcs:enable
		self::guard( 'slcf_funnel_action_' . $funnel_id );
		if ( 'slcf_funnel' !== get_post_type( $funnel_id ) ) {
			SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels' ), 'error' );
		}
		$list = admin_url( 'admin.php?page=slcf-funnels' );
		switch ( $do ) {
			case 'toggle':
				wp_update_post(
					array(
						'ID'          => $funnel_id,
						'post_status' => 'publish' === get_post_status( $funnel_id ) ? 'draft' : 'publish',
					)
				);
				SLCF_Admin::redirect( $list );
				break;
			case 'duplicate':
				$new = self::import_array( self::export_array( $funnel_id ), ' ' . __( '(copy)', 'sl-cart-funnel' ) );
				SLCF_Admin::redirect( $list, $new ? 'duplicated' : 'error' );
				break;
			case 'delete':
				$kept = self::release_shared_steps( $funnel_id );
				foreach ( array_diff( SLCF_Helper::funnel_steps( $funnel_id ), $kept ) as $sid ) {
					foreach ( (array) SLCF_Helper::step_settings( $sid )['ab_variants'] as $v ) {
						if ( ! empty( $v['id'] ) ) {
							wp_delete_post( absint( $v['id'] ), true );
						}
					}
				}
				wp_delete_post( $funnel_id, true );
				SLCF_Analytics::reset_funnel( $funnel_id );
				if ( (int) SLCF_Helper::setting( 'store_checkout' ) === $funnel_id ) {
					$all     = get_option( 'slcf_settings', array() );
					$default = absint( isset( $all['default_checkout'] ) ? $all['default_checkout'] : 0 );
					// A shared default checkout that moved to another funnel stays the default.
					$all['store_checkout'] = $default && in_array( $default, $kept, true ) ? SLCF_Helper::funnel_id( $default ) : 0;
					update_option( 'slcf_settings', $all, false );
					SLCF_Helper::flush_settings();
				}
				SLCF_Admin::redirect( $list, 'deleted' );
				break;
			case 'save_template':
				self::save_as_template( $funnel_id );
				SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels&new=1' ), 'template_saved' );
				break;
			case 'export':
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( 'funnel-' . sanitize_title( get_the_title( $funnel_id ) ) . '.json' ) );
				echo wp_json_encode( self::export_array( $funnel_id ), JSON_PRETTY_PRINT );
				exit;
		}
		SLCF_Admin::redirect( $list, 'error' );
	}

	/**
	 * Import handler.
	 */
	public static function import_funnel() {
		self::guard( 'slcf_import_funnel' );
		$list = admin_url( 'admin.php?page=slcf-funnels' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in guard(); tmp path only read.
		$tmp = isset( $_FILES['slcf_file']['tmp_name'] ) ? $_FILES['slcf_file']['tmp_name'] : '';
		if ( ! $tmp || ! is_uploaded_file( $tmp ) ) {
			SLCF_Admin::redirect( $list, 'error' );
		}
		$json = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded file.
		$data = json_decode( (string) $json, true );
		$ok   = is_array( $data ) && isset( $data['format'] ) && 'sl-cart-funnel' === $data['format'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( $ok && ! empty( $_POST['as_template'] ) ) {
			wp_insert_post( array( 'post_type' => 'slcf_template', 'post_status' => 'private', 'post_title' => sanitize_text_field( isset( $data['title'] ) ? $data['title'] : __( 'Imported template', 'sl-cart-funnel' ) ), 'post_content' => wp_slash( wp_json_encode( $data ) ) ) );
			SLCF_Admin::redirect( admin_url( 'admin.php?page=slcf-funnels&new=1' ), 'template_saved' );
		}
		$id = $ok ? self::import_array( $data ) : 0;
		SLCF_Admin::redirect( $id ? self::edit_url( $id ) : $list, $id ? 'imported' : 'error' );
	}

	/**
	 * Save step order (drag and drop).
	 */
	public static function ajax_reorder() {
		check_ajax_referer( 'slcf_admin', 'nonce' );
		if ( ! current_user_can( SLCF_Admin::CAP ) ) {
			wp_send_json_error();
		}
		$funnel_id = isset( $_POST['funnel'] ) ? absint( $_POST['funnel'] ) : 0;
		$order     = isset( $_POST['order'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['order'] ) ) : array();
		$current   = SLCF_Helper::funnel_steps( $funnel_id );
		if ( 'slcf_funnel' !== get_post_type( $funnel_id ) || count( $order ) !== count( $current ) || array_diff( $order, $current ) ) {
			wp_send_json_error();
		}
		update_post_meta( $funnel_id, '_slcf_steps', array_values( $order ) );
		wp_send_json_success();
	}
}
