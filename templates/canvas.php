<?php
/**
 * Blank canvas template for funnel steps (no theme header or footer).
 * Works with any classic or block theme.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

// Render the content first so blocks, page builders and shortcodes can enqueue assets before wp_head().
ob_start();
while ( have_posts() ) :
	the_post();
	echo '<div class="slf-canvas-inner">';
	the_content();
	echo '</div>';
endwhile;
$slcf_content = ob_get_clean();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<main class="slf-canvas">
	<?php echo $slcf_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- post content. ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
