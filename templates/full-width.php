<?php
/**
 * Full width template for funnel steps (theme header and footer, no sidebar).
 * Works with classic themes and block (FSE) themes.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

// Render the step content first so blocks and shortcodes can enqueue their styles before wp_head().
ob_start();
while ( have_posts() ) :
	the_post();
	echo '<div class="slf-canvas-inner">';
	the_content();
	echo '</div>';
endwhile;
$slcf_content = ob_get_clean();

if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	$slcf_header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
	$slcf_footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php echo $slcf_header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core block output. ?>
	<main class="slf-full-width"><?php echo $slcf_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- post content. ?></main>
	<?php echo $slcf_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core block output. ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
	<?php
	return;
}

get_header();
echo '<main class="slf-full-width">' . $slcf_content . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- post content.
get_footer();
