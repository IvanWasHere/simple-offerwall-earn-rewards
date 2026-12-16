<?php
/**
 * Admin page shell: the React admin SPA mounts on #sow-admin-root.
 * @var string $page initial SPA route
 */
if (!defined('ABSPATH')) {
  exit();
}
?>
<div class="wrap sow-admin-wrap">
  <div id="sow-admin-root" data-page="<?php echo esc_attr($page); ?>">
    <p><?php esc_html_e('Loading SimpleOfferwall…', 'simple-offerwall-earn-rewards'); ?></p>
  </div>
</div>
