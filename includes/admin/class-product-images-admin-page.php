<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

class Product_Images_Admin_Page {
	const SLUG          = 'product-images';
	const SETTINGS_SLUG = 'product-images-settings';

	/**
	 * Settings tabs: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'ai-features' => __('AI Features', 'product-images-for-woocommerce'),
			'display'     => __('On-store Display', 'product-images-for-woocommerce'),
			'billing'     => __('Billing & Usage', 'product-images-for-woocommerce'),
			'privacy'     => __('Privacy', 'product-images-for-woocommerce'),
		);
	}

	public static function boot() {
		add_action('admin_menu', [__CLASS__, 'menu']);
		add_action('admin_init', [__CLASS__, 'settings']);
		add_action('admin_init', [__CLASS__, 'maybe_activation_redirect']);
		add_action('admin_init', [__CLASS__, 'handle_privacy']);
		add_action('admin_post_product_images_token_callback', [__CLASS__, 'token_callback']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
		add_action('wp_ajax_product_images_buy_pack', [__CLASS__, 'ajax_buy_pack']);
	}

	/**
	 * One-time redirect to the dashboard right after activation. Never on bulk
	 * activation — hijacking a bulk activate is the pattern reviewers object to.
	 *
	 * @return void
	 */
	public static function maybe_activation_redirect() {
		if (!get_transient('product_images_activation_redirect')) {
			return;
		}
		delete_transient('product_images_activation_redirect');
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (isset($_GET['activate-multi']) || wp_doing_ajax() || is_network_admin()) {
			return;
		}
		if (!current_user_can('manage_options')) {
			return;
		}
		wp_safe_redirect(admin_url('admin.php?page=' . self::SLUG));
		exit;
	}

	public static function ajax_buy_pack() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('manage_options')) wp_send_json_error(['error' => 'forbidden'], 403);
		$sku = isset($_POST['sku']) ? sanitize_key(wp_unslash($_POST['sku'])) : 'product_images_bundle_500';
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
		add_submenu_page(self::SLUG, __('Settings', 'product-images-for-woocommerce'), __('Settings', 'product-images-for-woocommerce'), 'manage_options', self::SETTINGS_SLUG, [__CLASS__, 'render_settings']);
	}

	public static function settings() {
		register_setting('product_images_settings_group', 'product_images_settings', [__CLASS__, 'sanitize']);
	}

	/**
	 * Merge-preserving sanitize. The AI Features and On-store Display tabs share
	 * one option row, so a save from one tab must not wipe the other tab's keys
	 * (or the xpay token, which is set out-of-band by the OAuth callback). Text
	 * keys update only when present; the checkboxes are updated only when the
	 * Display tab's marker is submitted.
	 *
	 * @param array $input Raw submitted values.
	 * @return array
	 */
	public static function sanitize($input) {
		$existing = get_option('product_images_settings', []);
		$out = is_array($existing) ? $existing : [];
		if (!is_array($input)) {
			return $out;
		}
		if (array_key_exists('replicate_key', $input)) {
			$out['replicate_key'] = sanitize_text_field($input['replicate_key']);
		}
		if (array_key_exists('xpay_token', $input)) {
			$out['xpay_token'] = sanitize_text_field($input['xpay_token']);
		}
		if (array_key_exists('default_tier', $input)) {
			$out['default_tier'] = ($input['default_tier'] === 'premium') ? 'premium' : 'default';
		}
		// Checkboxes are owned by the Display tab; only touch them when that tab
		// posted (an unchecked box submits nothing, so we need the marker).
		if (!empty($input['_display_tab'])) {
			$out['flipper_disabled'] = !empty($input['flipper_disabled']) ? 1 : 0;
		}
		unset($out['_display_tab']);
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
			<p class="product-images-hero"><?php esc_html_e('The 2026 image stack — make your products render in ChatGPT, Perplexity &amp; Google AI.', 'product-images-for-woocommerce'); ?></p>

			<h2><?php esc_html_e('Free &amp; always on — no account, no API', 'product-images-for-woocommerce'); ?></h2>
			<ul class="product-images-moat">
				<li><strong><?php esc_html_e('AI Shopper Image Audit', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('per-product score with specific fixes for ChatGPT, Google AI, Pinterest, Amazon Rufus.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('Format-aware delivery', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('JPEG/PNG to AI shoppers, WebP/AVIF to browsers (Agentic Commerce Protocol compliant).', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('Upload-time format compliance', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('auto-creates an AI-shopper-compatible JPEG sibling for every WebP/AVIF upload.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('Variation hover-swap', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('block-theme-native image flip on product cards.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('Shoppable video block', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('Gutenberg block with an add-to-cart overlay.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('Image dedupe', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('perceptual-hash detection of duplicate product images.', 'product-images-for-woocommerce'); ?></li>
			</ul>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url(admin_url('admin.php?page=product-images-audit')); ?>"><?php esc_html_e('Run the AI Shopper Audit →', 'product-images-for-woocommerce'); ?></a></p>

			<h2><?php esc_html_e('Add AI features (optional)', 'product-images-for-woocommerce'); ?></h2>
			<ul class="product-images-features">
				<li><strong><?php esc_html_e('AI Background Remover + Scene Generator', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('cutout or lifestyle backgrounds, single or bulk.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('AI Image Enhancer', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('2x/4x upscale, denoise, sharpen.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('AI Alt Text', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('bulk-fix missing alt text for SEO + AI shoppers.', 'product-images-for-woocommerce'); ?></li>
				<li><strong><?php esc_html_e('Marketplace aspect-ratio auto-crop', 'product-images-for-woocommerce'); ?></strong> — <?php esc_html_e('subject-aware 1:1, 4:5, 16:9.', 'product-images-for-woocommerce'); ?></li>
			</ul>

			<div class="product-images-status">
				<strong><?php esc_html_e('AI connection:', 'product-images-for-woocommerce'); ?></strong>
				<?php if ($mode === 'managed'): ?>
					<span class="product-images-pill product-images-pill-ok"><?php esc_html_e('xpay-managed', 'product-images-for-woocommerce'); ?></span>
					<?php if ($usage): ?>
						<span class="product-images-usage">
							<?php
							printf(
								/* translators: 1: free image credits remaining, 2: bundle credits remaining. */
								esc_html__('%1$d free remaining · %2$d bundle credits', 'product-images-for-woocommerce'),
								(int) $usage['free_remaining'],
								(int) $usage['bundle_remaining']
							);
							?>
						</span>
					<?php endif; ?>
				<?php elseif ($mode === 'byo'): ?>
					<span class="product-images-pill"><?php esc_html_e('BYO Replicate key', 'product-images-for-woocommerce'); ?></span>
				<?php else: ?>
					<span class="product-images-pill product-images-pill-warn"><?php esc_html_e('Not connected — AI features off', 'product-images-for-woocommerce'); ?></span>
					<a class="button" href="<?php echo esc_url(self::settings_url('ai-features')); ?>"><?php esc_html_e('Connect AI features', 'product-images-for-woocommerce'); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function render_audit() {
		?>
		<div class="wrap product-images-wrap">
			<h1><?php esc_html_e('AI Shopper Image Audit', 'product-images-for-woocommerce'); ?></h1>
			<p><?php esc_html_e('Per-product score across ChatGPT, Google AI Mode, Pinterest, Amazon Rufus. Open any product to see its score in the right sidebar.', 'product-images-for-woocommerce'); ?></p>
			<div id="product-images-audit-app"><em><?php esc_html_e('Loading audit…', 'product-images-for-woocommerce'); ?></em></div>
		</div>
		<?php
	}

	/**
	 * Tabbed settings page.
	 *
	 * @return void
	 */
	public static function render_settings() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to access this page.', 'product-images-for-woocommerce'));
		}
		$tabs    = self::tabs();
		$current = self::current_tab();
		self::settings_notice();
		?>
		<div class="wrap product-images-wrap">
			<h1><?php esc_html_e('Product Images — Settings', 'product-images-for-woocommerce'); ?></h1>
			<h2 class="nav-tab-wrapper">
				<?php foreach ($tabs as $key => $label): ?>
					<a href="<?php echo esc_url(self::settings_url($key)); ?>" class="nav-tab <?php echo ($current === $key) ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html($label); ?>
					</a>
				<?php endforeach; ?>
			</h2>
			<div class="product-images-tab-content" style="margin-top:1em;max-width:720px;">
				<?php
				switch ($current) {
					case 'display':  self::tab_display(); break;
					case 'billing':  self::tab_billing(); break;
					case 'privacy':  self::tab_privacy(); break;
					default:         self::tab_ai_features(); break;
				}
				?>
			</div>
		</div>
		<?php
	}

	private static function tab_ai_features() {
		$opts = get_option('product_images_settings', []);
		?>
		<p class="description"><?php esc_html_e('AI features are off until you connect. No images leave your site until you opt in here.', 'product-images-for-woocommerce'); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields('product_images_settings_group'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e('Connect xpay', 'product-images-for-woocommerce'); ?></th>
					<td>
						<?php if (!empty($opts['xpay_token'])): ?>
							<code><?php echo esc_html(substr($opts['xpay_token'], 0, 12)); ?>&hellip;</code>
							<a class="button" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Re-bind', 'product-images-for-woocommerce'); ?></a>
						<?php else: ?>
							<a class="button button-primary" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Sign in (100 free images / month)', 'product-images-for-woocommerce'); ?></a>
						<?php endif; ?>
						<p class="description"><?php esc_html_e('Opens a plugin-named sign-in page on app.xpay.sh; returns here with a signed token.', 'product-images-for-woocommerce'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Or bring your own Replicate key', 'product-images-for-woocommerce'); ?></th>
					<td>
						<input type="password" name="product_images_settings[replicate_key]" value="<?php echo esc_attr(isset($opts['replicate_key']) ? $opts['replicate_key'] : ''); ?>" class="regular-text" autocomplete="off" />
						<p class="description"><?php esc_html_e('Unlimited use — you pay Replicate directly. Get a key at replicate.com/account.', 'product-images-for-woocommerce'); ?></p>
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
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private static function tab_display() {
		$opts = get_option('product_images_settings', []);
		?>
		<form method="post" action="options.php">
			<?php settings_fields('product_images_settings_group'); ?>
			<input type="hidden" name="product_images_settings[_display_tab]" value="1" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e('Variation hover-swap', 'product-images-for-woocommerce'); ?></th>
					<td>
						<label><input type="checkbox" name="product_images_settings[flipper_disabled]" value="1" <?php checked(!empty($opts['flipper_disabled'])); ?> /> <?php esc_html_e('Disable hover-swap on product cards', 'product-images-for-woocommerce'); ?></label>
						<p class="description"><?php esc_html_e('On by default. Swaps to a variation or gallery image when a shopper hovers a product card.', 'product-images-for-woocommerce'); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private static function tab_billing() {
		$usage = get_option('product_images_last_usage', null);
		?>
		<?php if ($usage): ?>
			<table class="widefat striped" style="max-width:560px">
				<tr><th><?php esc_html_e('Used this month', 'product-images-for-woocommerce'); ?></th><td><?php echo (int) $usage['used_this_month']; ?> / <?php echo (int) $usage['free_limit']; ?></td></tr>
				<tr><th><?php esc_html_e('Bundle credits', 'product-images-for-woocommerce'); ?></th><td><?php echo (int) $usage['bundle_remaining']; ?> / <?php echo (int) $usage['granted_bundles']; ?></td></tr>
				<tr><th><?php esc_html_e('Total remaining', 'product-images-for-woocommerce'); ?></th><td><?php echo (int) $usage['total_remaining']; ?></td></tr>
			</table>
		<?php else: ?>
			<p><?php esc_html_e('Connect xpay on the AI Features tab to see your quota. The 100 free images per month reset monthly.', 'product-images-for-woocommerce'); ?></p>
		<?php endif; ?>
		<p>
			<button class="button button-primary" id="product-images-buy-pack">
				<?php esc_html_e('Buy 500-image pack — $5', 'product-images-for-woocommerce'); ?>
			</button>
			<span class="description"><?php esc_html_e('One-time payment via Stripe Checkout. Credits never expire.', 'product-images-for-woocommerce'); ?></span>
		</p>
		<p class="description"><?php esc_html_e('Purchases and invoices are managed on app.xpay.sh.', 'product-images-for-woocommerce'); ?></p>
		<?php
	}

	private static function tab_privacy() {
		$enabled  = Product_Images_Install_Ping::is_enabled();
		$slug     = Product_Images_Install_Ping::slug();
		$hash8    = $enabled ? substr(Product_Images_Install_Ping::api_key_hash(), 0, 8) : '—';
		$last     = (int) get_option(Product_Images_Install_Ping::OPT_LAST_PING_TS, 0);
		$base_url = Product_Images_Install_Ping::base_url();
		?>
		<form method="post">
			<?php wp_nonce_field('product_images_privacy'); ?>
			<input type="hidden" name="product_images_privacy_action" value="save_toggle" />
			<h3><?php esc_html_e('Install info', 'product-images-for-woocommerce'); ?></h3>
			<p>
				<label>
					<input type="checkbox" name="product_images_phone_home" value="1" <?php checked($enabled, true); ?> />
					<?php esc_html_e('Send anonymous install info', 'product-images-for-woocommerce'); ?>
				</label>
			</p>
			<p class="description">
				<?php esc_html_e('Your site URL and slug, your WordPress / WooCommerce / plugin versions, and your active product count are saved for diagnostics.', 'product-images-for-woocommerce'); ?>
				<a href="https://www.xpay.sh/legal/privacy-policy/" target="_blank" rel="noopener"><?php esc_html_e('Privacy policy', 'product-images-for-woocommerce'); ?></a>
			</p>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e('Save', 'product-images-for-woocommerce'); ?></button>
				<button type="submit" class="button button-secondary" name="product_images_privacy_action" value="delete_data"
					formnovalidate
					onclick="return confirm('<?php echo esc_js(__('Delete your install info from xpay.sh and turn the ping off?', 'product-images-for-woocommerce')); ?>');">
					<?php esc_html_e('Delete my install info', 'product-images-for-woocommerce'); ?>
				</button>
			</p>
		</form>
		<hr />
		<h3><?php esc_html_e('What AI features send', 'product-images-for-woocommerce'); ?></h3>
		<p class="description"><?php esc_html_e('When you use an AI feature, the image URL you choose is sent to Replicate (or to xpay for the managed tier, which proxies to Replicate). Bundle-pack purchases go through Stripe Checkout. The always-on features on the Dashboard make no network calls.', 'product-images-for-woocommerce'); ?></p>
		<hr />
		<h3><?php esc_html_e('Site identity', 'product-images-for-woocommerce'); ?></h3>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e('Slug', 'product-images-for-woocommerce'); ?></th><td><code><?php echo esc_html($slug); ?></code></td></tr>
			<tr><th scope="row"><?php esc_html_e('API key hash (first 8)', 'product-images-for-woocommerce'); ?></th><td><code><?php echo esc_html($hash8); ?>&hellip;</code></td></tr>
			<tr><th scope="row"><?php esc_html_e('Backend URL', 'product-images-for-woocommerce'); ?></th><td><code><?php echo esc_html($base_url); ?></code></td></tr>
			<tr>
				<th scope="row"><?php esc_html_e('Last ping', 'product-images-for-woocommerce'); ?></th>
				<td>
					<?php
					if ($last > 0) {
						echo esc_html(sprintf(
							/* translators: %s: human-readable time diff. */
							__('%s ago', 'product-images-for-woocommerce'),
							human_time_diff($last, time())
						));
					} else {
						esc_html_e('Never', 'product-images-for-woocommerce');
					}
					?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Handle the Privacy tab POST (install-ping toggle + delete).
	 *
	 * @return void
	 */
	public static function handle_privacy() {
		if (!isset($_POST['product_images_privacy_action'])) {
			return;
		}
		if (!current_user_can('manage_options')) {
			return;
		}
		check_admin_referer('product_images_privacy');

		$action = sanitize_key(wp_unslash($_POST['product_images_privacy_action']));
		$notice = '';

		if ('save_toggle' === $action) {
			$was_enabled = Product_Images_Install_Ping::is_enabled();
			$enabled     = isset($_POST['product_images_phone_home']) ? 1 : 0;
			update_option(Product_Images_Install_Ping::OPT_ENABLED, $enabled, false);
			if ($enabled && !$was_enabled) {
				Product_Images_Install_Ping::ping('opt_in');
			}
			$notice = $enabled ? 'priv_enabled' : 'priv_disabled';
		} elseif ('delete_data' === $action) {
			$was_enabled = Product_Images_Install_Ping::is_enabled();
			if (!$was_enabled) {
				update_option(Product_Images_Install_Ping::OPT_ENABLED, 1, false);
			}
			$res = Product_Images_Install_Ping::delete_install();
			update_option(Product_Images_Install_Ping::OPT_ENABLED, 0, false);
			$notice = is_array($res) ? 'priv_deleted' : 'priv_delete_err';
		}

		wp_safe_redirect(self::settings_url('privacy', $notice));
		exit;
	}

	private static function settings_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset($_GET['product_images_notice']) ? sanitize_key(wp_unslash($_GET['product_images_notice'])) : '';
		if (!$code) {
			return;
		}
		$map = array(
			'priv_enabled'    => array('success', __('Install ping is on.', 'product-images-for-woocommerce')),
			'priv_disabled'   => array('success', __('Install ping is off.', 'product-images-for-woocommerce')),
			'priv_deleted'    => array('success', __('Your install info was deleted and the ping is now off.', 'product-images-for-woocommerce')),
			'priv_delete_err' => array('error',   __('Could not delete your install info — try again, or contact support.', 'product-images-for-woocommerce')),
			'connected'       => array('success', __('Connected to xpay. AI features are ready.', 'product-images-for-woocommerce')),
		);
		if (!isset($map[$code])) {
			return;
		}
		printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($map[$code][0]), esc_html($map[$code][1]));
	}

	private static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'ai-features';
		$tabs = self::tabs();
		return isset($tabs[$tab]) ? $tab : 'ai-features';
	}

	private static function settings_url($tab = 'ai-features', $notice = '') {
		$args = array('page' => self::SETTINGS_SLUG, 'tab' => $tab);
		if ($notice) {
			$args['product_images_notice'] = $notice;
		}
		return add_query_arg($args, admin_url('admin.php'));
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
		if (!$token) {
			wp_safe_redirect(self::settings_url('ai-features'));
			exit;
		}
		$opts = get_option('product_images_settings', []);
		$opts['xpay_token'] = $token;
		update_option('product_images_settings', $opts);
		Product_Images_Provider_Xpay_Managed::get_usage();
		wp_safe_redirect(self::settings_url('ai-features', 'connected'));
		exit;
	}
}
