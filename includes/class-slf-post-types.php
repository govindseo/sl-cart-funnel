<?php
/**
 * Post types for funnels and steps.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post types.
 */
class SLCF_Post_Types {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_filter( 'option_elementor_cpt_support', array( __CLASS__, 'elementor_support' ) );
		add_filter( 'default_option_elementor_cpt_support', array( __CLASS__, 'elementor_support' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_funnel_steps' ) );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'hide_from_sitemap' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 999 );

		// Funnel steps are private sales pages: keep them out of SEO plugins' sitemaps and settings.
		add_filter( 'rank_math/excluded_post_types', array( __CLASS__, 'seo_exclude' ) );
		add_filter( 'wpseo_accessible_post_types', array( __CLASS__, 'seo_exclude' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( __CLASS__, 'yoast_sitemap_exclude' ), 10, 2 );
	}

	/**
	 * Remove funnel steps from an SEO plugin's post type list.
	 *
	 * @param array $types Post types.
	 * @return array
	 */
	public static function seo_exclude( $types ) {
		if ( is_array( $types ) ) {
			unset( $types['slcf_step'] );
			$types = array_diff( $types, array( 'slcf_step' ) );
		}
		return $types;
	}

	/**
	 * Yoast sitemap exclusion.
	 *
	 * @param bool   $exclude Exclude.
	 * @param string $type    Post type.
	 * @return bool
	 */
	public static function yoast_sitemap_exclude( $exclude, $type ) {
		return 'slcf_step' === $type ? true : $exclude;
	}

	/**
	 * Flush rewrite rules once after activation or update, when our post types are registered.
	 */
	public static function maybe_flush() {
		if ( get_option( 'slcf_flush_rewrite' ) ) {
			delete_option( 'slcf_flush_rewrite' );
			flush_rewrite_rules();
		}
	}

	/**
	 * Register post types.
	 */
	public static function register() {
		$slug = 'funnel';
		if ( class_exists( 'SLCF_Helper' ) ) {
			$slug = sanitize_title( SLCF_Helper::setting( 'step_slug', 'funnel' ) );
		} else {
			$opt = get_option( 'slcf_settings', array() );
			if ( ! empty( $opt['step_slug'] ) ) {
				$slug = sanitize_title( $opt['step_slug'] );
			}
		}
		if ( '' === $slug ) {
			$slug = 'funnel';
		}

		register_post_type(
			'slcf_funnel',
			array(
				'labels'          => array(
					'name'          => __( 'Funnels', 'sl-cart-funnel' ),
					'singular_name' => __( 'Funnel', 'sl-cart-funnel' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);

		register_post_type(
			'slcf_template',
			array(
				'labels'          => array(
					'name'          => __( 'Funnel templates', 'sl-cart-funnel' ),
					'singular_name' => __( 'Funnel template', 'sl-cart-funnel' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);

		register_post_type(
			'slcf_step',
			array(
				'labels'              => array(
					'name'          => __( 'Funnel Steps', 'sl-cart-funnel' ),
					'singular_name' => __( 'Funnel Step', 'sl-cart-funnel' ),
					'edit_item'     => __( 'Edit Funnel Step', 'sl-cart-funnel' ),
					'view_item'     => __( 'View Step', 'sl-cart-funnel' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'hierarchical'        => false,
				'rewrite'             => array(
					'slug'       => $slug,
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'thumbnail', 'revisions', 'elementor' ),
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Let Elementor edit steps.
	 *
	 * @param mixed $types Types.
	 * @return array
	 */
	public static function elementor_support( $types ) {
		$types = is_array( $types ) ? $types : array( 'post', 'page' );
		if ( ! in_array( 'slcf_step', $types, true ) ) {
			$types[] = 'slcf_step';
		}
		return $types;
	}

	/**
	 * Delete steps when a funnel is permanently deleted.
	 *
	 * @param int $post_id Post.
	 */
	public static function delete_funnel_steps( $post_id ) {
		if ( 'slcf_funnel' !== get_post_type( $post_id ) ) {
			return;
		}
		// Shared checkouts used by other funnels move to one of them instead of being deleted.
		if ( class_exists( 'SLCF_Admin_Funnels' ) ) {
			SLCF_Admin_Funnels::release_shared_steps( $post_id );
		}
		$steps = get_posts(
			array(
				'post_type'      => 'slcf_step',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_slcf_funnel_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $steps as $sid ) {
			wp_delete_post( $sid, true );
		}
	}

	/**
	 * Keep funnel steps out of the core XML sitemap.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function hide_from_sitemap( $types ) {
		unset( $types['slcf_step'] );
		return $types;
	}
}
