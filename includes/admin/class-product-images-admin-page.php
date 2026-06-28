<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

class Product_Images_Admin_Page {
	const SLUG = 'product-images';

	public static function boot() {
		add_action('admin_menu', [__CLASS__, 'menu']);
		add_action('admin_init', [__CLASS__, 'settings']);
		add_action('admin_post_product_images_token_callback', [__CLASS__, 'token_callback']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
		add_action('wp_ajax_product_images_buy_pack', [__CLASS__, 'ajax_buy_pack']);
	}

	public static function ajax_buy_pack() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('manage_options')) wp_send_json_error(['error' => 'forbidden'], 403);
		$sku = isset($_POST['sku']) ? sanitize_key($_POST['sku']) : 'product_images_bundle_500';
		$res = Product_Images_Provider_Xpay_Managed::create_checkout($sku);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function menu() {
		add_menu_page(
			__('Product Images', 'product-images-for-woocommerce'),
			__('Product Images', 'product-images-for-woocommerce'),
			'manage_options',
			self::SLUG,
			[__CLASS__, 'render_dashboard'],
			'dashicons-format-image',
			58
		);
		add_submenu_page(self::SLUG, __('Dashboard', 'product-images-for-woocommerce'), __('Dashboard', 'product-images-for-woocommerce'), 'manage_options', self::SLUG, [__CLASS__, 'render_dashboard']);
		add_submenu_page(self::SLUG, __('AI Shopper Audit', 'product-images-for-woocommerce'), __('AI Shopper Audit', 'product-images-for-woocommerce'), 'edit_products', 'product-images-audit', [__CLASS__, 'render_audit']);
		add_submenu_page(self::SLUG, __('Billing & Usage', 'product-images-for-woocommerce'), __('Billing & Usage', 'product-images-for-woocommerce'), 'manage_options', 'product-images-billing', [__CLASS__, 'render_billing']);
		add_submenu_page(self::SLUG, __('Settings', 'product-images-for-woocommerce'), __('Settings', 'product-images-for-woocommerce'), 'manage_options', 'product-images-settings', [__CLASS__, 'render_settings']);
	}

	public static function settings() {
		register_setting('product_images_settings_group', 'product_images_settings', [__CLASS__, 'sanitize']);
	}

	public static function sanitize($input) {
		$out = [];
		$out['replicate_key'] = isset($input['replicate_key']) ? sanitize_text_field($input['replicate_key']) : '';
		$out['xpay_token'] = isset($input['xpay_token']) ? sanitize_text_field($input['xpay_token']) : '';
		$out['flipper_disabled'] = !empty($input['flipper_disabled']) ? 1 : 0;
		$out['enable_model_viewer'] = !empty($input['enable_model_viewer']) ? 1 : 0;
		$out['default_tier'] = (isset($input['default_tier']) && $input['default_tier'] === 'premium') ? 'premium' : 'default';
		return $out;
	}

	public static function assets($hook) {
		if (strpos($hook, 'product-images') === false) return;
		wp_enqueue_style('product-images-admin', PRODUCT_IMAGES_URL . 'public/admin.css', [], PRODUCT_IMAGES_VERSION);
		wp_enqueue_script('product-images-admin', PRODUCT_IMAGES_URL . 'public/admin.js', ['jquery'], PRODUCT_IMAGES_VERSION, true);
		wp_localize_script('product-images-admin', 'PRODUCT_IMAGES', [
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('product_images_action'),
			'api_base' => PRODUCT_IMAGES_API_BASE,
			'app_base' => PRODUCT_IMAGES_APP_BASE,
		]);
	}

	public static function render_dashboard() {
		$mode = Product_Images_Plugin::auth_mode();
		$usage = get_option('product_images_last_usage', null);
		?>
		<div class="wrap product-images-wrap">
			<h1><?php esc_html_e('Product Images for WooCommerce', 'product-images-for-woocommerce'); ?></h1>
			<p class="product-images-hero"><?php esc_html_e('The 2026 image stack — make products render in ChatGPT, Perplexity & Google AI.', 'product-images-for-woocommerce'); ?></p>

			<div class="product-images-status">
				<strong><?php esc_html_e('Status:', 'product-images-for-woocommerce'); ?></strong>
				<?php if ($mode === 'managed'): ?>
					<span class="product-images-pill product-images-pill-ok">xpay-managed</span>
					<?php if ($usage): ?>
						<span class="product-images-usage">
							<?php
							printf(
								esc_html__('%d free remaining · %d bundle credits', 'product-images-for-woocommerce'),
								(int) $usage['free_remaining'],
								(int) $usage['bundle_remaining']
							);
							?>
						</span>
					<?php endif; ?>
				<?php elseif ($mode === 'byo'): ?>
					<span class="product-images-pill">BYO Replicate key</span>
				<?php else: ?>
					<span class="product-images-pill product-images-pill-warn"><?php esc_html_e('Not connected', 'product-images-for-woocommerce'); ?></span>
					<a class="button button-primary" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Sign in to xpay (100 free/month)', 'product-images-for-woocommerce'); ?></a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=product-images-settings')); ?>"><?php esc_html_e('or paste a Replicate key', 'product-images-for-woocommerce'); ?></a>
				<?php endif; ?>
			</div>

			<h2><?php esc_html_e('Hero features', 'product-images-for-woocommerce'); ?></h2>
			<ul class="product-images-features">
				<li><strong>AI Background Remover + Scene Generator</strong> — bulk-cutout + 4 lifestyle variants</li>
				<li><strong>AI Image Enhancer</strong> — 2x/4x upscale, denoise</li>
				<li><strong>AI Alt Text</strong> — bulk-fix 200 missing alts in seconds</li>
				<li><strong>Variation Hover-Swap</strong> — block-theme native</li>
				<li><strong>Shoppable Video Block</strong> — Gutenberg, product overlays</li>
			</ul>

			<h2><?php esc_html_e('The moat (free, always on)', 'product-images-for-woocommerce'); ?></h2>
			<ul class="product-images-moat">
				<li><strong>Format-aware delivery</strong> — JPEG/PNG to ChatGPT &amp; friends; WebP/AVIF to browsers (ACP-spec compliant)</li>
				<li><strong>Marketplace auto-crop</strong> — 1:1 GMC, 4:5 Pinterest, subject-aware</li>
				<li><strong>AI Shopper Audit</strong> — per-product score with 5 specific fixes</li>
			</ul>

			<p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=product-images-audit')); ?>"><?php esc_html_e('Run AI Shopper Audit →', 'product-images-for-woocommerce'); ?></a></p>
		</div>
		<?php
	}

	public static function render_audit() {
		?>
		<div class="wrap product-images-wrap">
			<h1><?php esc_html_e('AI Shopper Image Audit', 'product-images-for-woocommerce'); ?></h1>
			<p><?php esc_html_e('Per-product score across ChatGPT, Google AI Mode, Pinterest, Amazon Rufus.', 'product-images-for-woocommerce'); ?></p>
			<div id="product-images-audit-app"><em><?php esc_html_e('Loading audit…', 'product-images-for-woocommerce'); ?></em></div>
		</div>
		<?php
	}

	public static function render_billing() {
		$usage = get_option('product_images_last_usage', null);
		?>
		<div class="wrap product-images-wrap">
			<h1><?php esc_html_e('Billing &amp; Usage', 'product-images-for-woocommerce'); ?></h1>
			<?php if ($usage): ?>
				<table class="widefat striped" style="max-width:560px">
					<tr><th><?php esc_html_e('Used this month', 'product-images-for-woocommerce'); ?></th><td><?php echo (int) $usage['used_this_month']; ?> / <?php echo (int) $usage['free_limit']; ?></td></tr>
					<tr><th><?php esc_html_e('Bundle credits', 'product-images-for-woocommerce'); ?></th><td><?php echo (int) $usage['bundle_remaining']; ?> / <?php echo (int) $usage['granted_bundles']; ?></td></tr>
					<tr><th><?php esc_html_e('Total remaining', 'product-images-for-woocommerce'); ?></th><td><?php echo (int) $usage['total_remaining']; ?></td></tr>
				</table>
			<?php else: ?>
				<p><?php esc_html_e('Sign in to xpay to see your quota.', 'product-images-for-woocommerce'); ?></p>
			<?php endif; ?>
			<p>
				<button class="button button-primary" id="product-images-buy-pack">
					<?php esc_html_e('Buy 500-image pack — $5', 'product-images-for-woocommerce'); ?>
				</button>
				<span class="description"><?php esc_html_e('One-time payment, credits never expire.', 'product-images-for-woocommerce'); ?></span>
			</p>
		</div>
		<?php
	}

	public static function render_settings() {
		$opts = get_option('product_images_settings', []);
		?>
		<div class="wrap product-images-wrap">
			<h1><?php esc_html_e('Settings', 'product-images-for-woocommerce'); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields('product_images_settings_group'); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e('xpay sign-in', 'product-images-for-woocommerce'); ?></th>
						<td>
							<?php if (!empty($opts['xpay_token'])): ?>
								<code><?php echo esc_html(substr($opts['xpay_token'], 0, 12)); ?>…</code>
								<a class="button" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Re-bind', 'product-images-for-woocommerce'); ?></a>
							<?php else: ?>
								<a class="button button-primary" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Sign in (100 free/mo)', 'product-images-for-woocommerce'); ?></a>
							<?php endif; ?>
							<p class="description"><?php esc_html_e('Opens a plugin-named sign-in page on app.xpay.sh; returns here with a signed token.', 'product-images-for-woocommerce'); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('OR — Replicate API key (BYO)', 'product-images-for-woocommerce'); ?></th>
						<td>
							<input type="password" name="product_images_settings[replicate_key]" value="<?php echo esc_attr(isset($opts['replicate_key']) ? $opts['replicate_key'] : ''); ?>" class="regular-text" autocomplete="off" />
							<p class="description"><?php esc_html_e('Unlimited use, you pay Replicate directly. Get a key at replicate.com/account.', 'product-images-for-woocommerce'); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('Default model tier', 'product-images-for-woocommerce'); ?></th>
						<td>
							<select name="product_images_settings[default_tier]">
								<option value="default" <?php selected((isset($opts['default_tier']) ? $opts['default_tier'] : 'default'), 'default'); ?>><?php esc_html_e('Default (fast, cheapest)', 'product-images-for-woocommerce'); ?></option>
								<option value="premium" <?php selected((isset($opts['default_tier']) ? $opts['default_tier'] : 'default'), 'premium'); ?>><?php esc_html_e('Premium (higher quality, slower)', 'product-images-for-woocommerce'); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('Variation flipper', 'product-images-for-woocommerce'); ?></th>
						<td>
							<label><input type="checkbox" name="product_images_settings[flipper_disabled]" value="1" <?php checked(!empty($opts['flipper_disabled'])); ?> /> <?php esc_html_e('Disable hover-swap on product cards', 'product-images-for-woocommerce'); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('GLB / model-viewer block', 'product-images-for-woocommerce'); ?></th>
						<td>
							<label><input type="checkbox" name="product_images_settings[enable_model_viewer]" value="1" <?php checked(!empty($opts['enable_model_viewer'])); ?> /> <?php esc_html_e('Enable opt-in 3D viewer block', 'product-images-for-woocommerce'); ?></label>
							<p class="description"><?php esc_html_e('Only useful for eyewear, beauty, furniture, sneakers per DTC AR data.', 'product-images-for-woocommerce'); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function onboard_url() {
		$return = admin_url('admin-post.php?action=product_images_token_callback');
		$return = wp_nonce_url($return, 'product_images_token_callback');
		return add_query_arg([
			'plugin' => 'product-images',
			'site' => rawurlencode(home_url()),
			'returnTo' => rawurlencode($return),
		], PRODUCT_IMAGES_APP_BASE . '/onboard/product-images');
	}

	public static function token_callback() {
		if (!current_user_can('manage_options')) wp_die('forbidden');
		check_admin_referer('product_images_token_callback');
		$token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
		if (!$token) wp_redirect(admin_url('admin.php?page=product-images-settings&product_images_err=no_token'));
		$opts = get_option('product_images_settings', []);
		$opts['xpay_token'] = $token;
		update_option('product_images_settings', $opts);
		// Warm the usage cache.
		Product_Images_Provider_Xpay_Managed::get_usage();
		wp_redirect(admin_url('admin.php?page=product-images&product_images_msg=connected'));
		exit;
	}
}
