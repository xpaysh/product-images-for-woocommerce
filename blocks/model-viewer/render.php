<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }
$src = isset($attributes['src']) ? esc_url($attributes['src']) : '';
$alt = isset($attributes['alt']) ? esc_attr($attributes['alt']) : '';
$ar  = !empty($attributes['ar']);
if (!$src) return '';
wp_enqueue_script('product-images-model-viewer', 'https://unpkg.com/@google/model-viewer/dist/model-viewer.min.js', [], '4.0.0', true);
?>
<model-viewer src="<?php echo $src; ?>" alt="<?php echo $alt; ?>" <?php if ($ar) echo 'ar'; ?> camera-controls auto-rotate style="width:100%;height:480px"></model-viewer>
<?php
