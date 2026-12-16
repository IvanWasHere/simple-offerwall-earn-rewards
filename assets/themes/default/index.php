<?php
/**
 * SimpleOfferwall default theme template (§13.4).
 * Contract: print <div id="sow-root"></div>, enqueue the SPA bundle + stylesheet.
 *
 * @var array $theme the active theme definition
 */
if (!defined('ABSPATH')) {
  exit();
}
\SimpleOfferwall\Services\ThemeService::enqueueSpa($theme);
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?php echo esc_html(get_bloginfo('name')); ?> — <?php esc_html_e('Earn rewards', 'simple-offerwall-earn-rewards'); ?></title>
  <?php wp_print_styles(); ?>
  <?php wp_print_head_scripts(); ?>
</head>
<body class="sow-body sow-theme-<?php echo esc_attr($theme['slug'] ?? 'default'); ?>">
  <div id="sow-root"></div>
  <noscript><?php esc_html_e('Please enable JavaScript to use this page.', 'simple-offerwall-earn-rewards'); ?></noscript>
  <?php wp_print_footer_scripts(); ?>
</body>
</html>
