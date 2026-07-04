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
		add_filter('plugin_action_links_' . plugin_basename(PRODUCT_IMAGES_FILE), [__CLASS__, 'action_links']);
		add_action('admin_init', [__CLASS__, 'settings']);
		add_action('admin_init', [__CLASS__, 'maybe_activation_redirect']);
		add_action('admin_init', [__CLASS__, 'handle_privacy']);
		add_action('admin_post_product_images_token_callback', [__CLASS__, 'token_callback']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
		add_action('wp_ajax_product_images_buy_pack', [__CLASS__, 'ajax_buy_pack']);
	}

	/**
	 * One-time redirect to the dashboard right after activation. Never on bulk
	 * activation, hijacking a bulk activate is the pattern reviewers object to.
	 *
	 * @return void
	 */
	public static function maybe_activation_redirect() {
		if (!get_option('product_images_activation_redirect')) {
			return;
		}
		// Clear the flag first so a failed redirect can never loop.
		delete_option('product_images_activation_redirect');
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

	/**
	 * Add Dashboard + Settings links to the plugin's row on the Plugins screen,
	 * so it's reachable without hunting the sidebar (helpful on busy sites).
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function action_links($links) {
		$mine = [
			'<a href="' . esc_url(admin_url('admin.php?page=' . self::SLUG)) . '">' . esc_html__('Dashboard', 'product-images-for-woocommerce') . '</a>',
			'<a href="' . esc_url(self::settings_url('ai-features')) . '">' . esc_html__('Settings', 'product-images-for-woocommerce') . '</a>',
		];
		return array_merge($mine, $links);
	}

	/**
	 * Shared footer byline (matches the sibling plugins).
	 *
	 * @return void
	 */
	public static function footer() {
		echo '<p class="pi-footer">'
			. esc_html__('by', 'product-images-for-woocommerce')
			. ' <strong>xpay&#10022; Commerce</strong> &middot; '
			. esc_html__('Product Images for WooCommerce', 'product-images-for-woocommerce')
			. '</p>';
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

	/**
	 * Cache-busting asset version: the file's mtime when it exists, so a changed
	 * stylesheet/script is always refetched even without a plugin version bump;
	 * falls back to the plugin version. Avoids the "reinstalled but browser served
	 * a stale admin.css" trap.
	 *
	 * @param string $rel Path relative to the plugin root (e.g. 'public/admin.css').
	 * @return string
	 */
	private static function asset_ver($rel) {
		$path = PRODUCT_IMAGES_DIR . $rel;
		$mtime = file_exists($path) ? filemtime($path) : 0;
		return $mtime ? (string) $mtime : PRODUCT_IMAGES_VERSION;
	}

	public static function assets($hook) {
		if (strpos($hook, 'product-images') === false) return;
		wp_enqueue_style('product-images-admin', PRODUCT_IMAGES_URL . 'public/admin.css', [], self::asset_ver('public/admin.css'));
		wp_enqueue_script('product-images-admin', PRODUCT_IMAGES_URL . 'public/admin.js', ['jquery'], self::asset_ver('public/admin.js'), true);
		wp_localize_script('product-images-admin', 'PRODUCT_IMAGES', [
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('product_images_action'),
			'api_base' => PRODUCT_IMAGES_API_BASE,
			'app_base' => PRODUCT_IMAGES_APP_BASE,
		]);
		// The audit page app (progressive local scan + soft explain CTA).
		if (strpos($hook, 'product-images-audit') !== false) {
			wp_enqueue_script('product-images-audit', PRODUCT_IMAGES_URL . 'public/audit.js', ['product-images-admin'], self::asset_ver('public/audit.js'), true);
		}
	}

	public static function render_dashboard() {
		$mode = Product_Images_Plugin::auth_mode();
		$usage = get_option('product_images_last_usage', null);
		?>
		<?php $img = PRODUCT_IMAGES_URL . 'public/img/'; ?>
		<div class="wrap product-images-wrap product-images-dash">
			<h1 class="screen-reader-text"><?php esc_html_e('Product Images for WooCommerce', 'product-images-for-woocommerce'); ?></h1>

			<?php // ── Hero ─────────────────────────────────────────────── ?>
			<div class="pi-hero">
				<div class="pi-hero-copy">
					<p class="pi-eyebrow"><?php esc_html_e('AI SHOPPER IMAGE STACK', 'product-images-for-woocommerce'); ?></p>
					<h2><?php esc_html_e('Make every product photo render in ChatGPT, Perplexity &amp; Google AI', 'product-images-for-woocommerce'); ?></h2>
					<p class="pi-hero-sub"><?php esc_html_e('One-click background removal, AI lifestyle scenes, 4× upscaling and AI-shopper-aware delivery, right inside WooCommerce.', 'product-images-for-woocommerce'); ?></p>
					<p class="pi-hero-cta">
						<a class="button button-primary button-hero" href="<?php echo esc_url(admin_url('admin.php?page=product-images-audit')); ?>"><?php esc_html_e('Run the AI Shopper Audit →', 'product-images-for-woocommerce'); ?></a>
						<?php if ($mode !== 'managed'): ?>
							<a class="pi-hero-link" href="<?php echo esc_url(self::settings_url('ai-features')); ?>"><?php esc_html_e('Turn on AI features', 'product-images-for-woocommerce'); ?></a>
						<?php endif; ?>
					</p>
				</div>
				<?php // Bundled local product photo (PluginCheck-safe, no remote asset). ?>
				<div class="pi-hero-visual" aria-hidden="true">
					<div class="pi-shot pi-shot-hero">
						<img class="pi-shot-img" src="<?php echo esc_url($img . 'scene-bottle.webp'); ?>" alt="" loading="lazy" decoding="async" />
						<span class="pi-pill"><span class="pi-spin"></span><?php esc_html_e('Enhancing product photo', 'product-images-for-woocommerce'); ?></span>
					</div>
				</div>
			</div>

			<?php // ── AI feature blocks ────────────────────────────────── ?>
			<div class="pi-section-head">
				<div class="pi-section-title">
					<h2><?php esc_html_e('AI Image Studio', 'product-images-for-woocommerce'); ?></h2>
					<p class="pi-section-sub"><?php esc_html_e('Cutouts, lifestyle scenes, 4× upscaling and alt text, powered by xpay✦ Commerce managed AI. No API key on your site, and 100 free AI edits every month.', 'product-images-for-woocommerce'); ?></p>
				</div>
				<div class="pi-section-aside">
					<?php if ($mode === 'managed'): ?>
						<span class="pi-toggle pi-toggle-on" role="status">
							<span class="pi-toggle-track"><span class="pi-toggle-knob"></span></span>
							<span class="pi-toggle-label"><?php esc_html_e('AI features on', 'product-images-for-woocommerce'); ?></span>
						</span>
						<?php if ($usage): ?>
							<span class="product-images-usage">
								<?php
								printf(
									/* translators: 1: free image credits remaining, 2: bundle credits remaining. */
									esc_html__('%1$d free this month · %2$d bundle credits', 'product-images-for-woocommerce'),
									(int) $usage['free_remaining'],
									(int) $usage['bundle_remaining']
								);
								?>
							</span>
						<?php endif; ?>
					<?php else: ?>
						<a class="pi-toggle pi-toggle-off" href="<?php echo esc_url(self::settings_url('ai-features')); ?>">
							<span class="pi-toggle-track"><span class="pi-toggle-knob"></span></span>
							<span class="pi-toggle-label"><?php esc_html_e('AI features off. Turn on for 100 free AI edits a month', 'product-images-for-woocommerce'); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<?php $learn = esc_url(self::settings_url('ai-features')); ?>
			<div class="pi-collage">

				<?php // ── Row 1: Background Remover (wide) + Scene Generator (narrow) ── ?>
				<div class="pi-cc pi-cc-w4">
					<div class="pi-strip">
						<span class="pi-pill"><span class="pi-spin"></span><?php esc_html_e('Removing background', 'product-images-for-woocommerce'); ?></span>
						<div class="pi-cell pi-cell-cut">
							<img src="<?php echo esc_url($img . 'sneaker.webp'); ?>" alt="" loading="lazy" decoding="async" />
							<span class="pi-cut-band"></span>
						</div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'mug.webp'); ?>" alt="" loading="lazy" decoding="async" /></div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'boot.webp'); ?>" alt="" loading="lazy" decoding="async" /></div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'handbag.webp'); ?>" alt="" loading="lazy" decoding="async" /></div>
					</div>
					<div class="pi-cc-foot">
						<div>
							<h3><?php esc_html_e('Background Remover', 'product-images-for-woocommerce'); ?></h3>
							<p><?php esc_html_e('The fast, precise cutout AI shoppers and marketplaces expect, one photo or a bulk catalog pass.', 'product-images-for-woocommerce'); ?></p>
						</div>
						<a class="pi-learn" href="<?php echo $learn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e('Learn more', 'product-images-for-woocommerce'); ?></a>
					</div>
				</div>

				<div class="pi-cc pi-cc-w2">
					<div class="pi-strip">
						<div class="pi-cell">
							<img src="<?php echo esc_url($img . 'scene-bottle.webp'); ?>" alt="" loading="lazy" decoding="async" />
							<span class="pi-tag"><?php esc_html_e('AI lifestyle scene', 'product-images-for-woocommerce'); ?></span>
						</div>
					</div>
					<div class="pi-cc-foot">
						<div>
							<h3><?php esc_html_e('Scene Generator', 'product-images-for-woocommerce'); ?></h3>
							<p><?php esc_html_e('Drop the product into editorial, seasonal scenes.', 'product-images-for-woocommerce'); ?></p>
						</div>
						<a class="pi-learn" href="<?php echo $learn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e('Learn more', 'product-images-for-woocommerce'); ?></a>
					</div>
				</div>

				<?php // ── Row 2: Image Enhancer (narrow) + AI Alt Text (wide) ── ?>
				<div class="pi-cc pi-cc-w2">
					<div class="pi-strip">
						<div class="pi-cell pi-shot-sharpen">
							<img src="<?php echo esc_url($img . 'waterbottle.webp'); ?>" alt="" loading="lazy" decoding="async" />
							<span class="pi-chip">4×</span>
						</div>
					</div>
					<div class="pi-cc-foot">
						<div>
							<h3><?php esc_html_e('Image Enhancer', 'product-images-for-woocommerce'); ?></h3>
							<p><?php esc_html_e('Upscale 2× / 4×, denoise and sharpen.', 'product-images-for-woocommerce'); ?></p>
						</div>
						<a class="pi-learn" href="<?php echo $learn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e('Learn more', 'product-images-for-woocommerce'); ?></a>
					</div>
				</div>

				<div class="pi-cc pi-cc-w4">
					<div class="pi-strip">
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'sweater.webp'); ?>" alt="" loading="lazy" decoding="async" /></div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'perfume.webp'); ?>" alt="" loading="lazy" decoding="async" /></div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'handbag.webp'); ?>" alt="" loading="lazy" decoding="async" /></div>
						<span class="pi-caption"><span class="pi-caption-dot"></span><?php esc_html_e('“Mustard ribbed-knit crewneck sweater, folded”', 'product-images-for-woocommerce'); ?></span>
					</div>
					<div class="pi-cc-foot">
						<div>
							<h3><?php esc_html_e('AI Alt Text', 'product-images-for-woocommerce'); ?></h3>
							<p><?php esc_html_e('Descriptive alt text for SEO and AI shoppers, bulk-fix a whole catalog in one pass.', 'product-images-for-woocommerce'); ?></p>
						</div>
						<a class="pi-learn" href="<?php echo $learn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e('Learn more', 'product-images-for-woocommerce'); ?></a>
					</div>
				</div>

				<?php // ── Row 3: Aspect-ratio Auto-crop (full width) ── ?>
				<div class="pi-cc pi-cc-w6">
					<div class="pi-strip pi-strip-crop">
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'mug.webp'); ?>" alt="" loading="lazy" decoding="async" /><span class="pi-cropframe pi-cropframe-1x1"></span><span class="pi-ratiochip">1:1 · GMC</span></div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'perfume.webp'); ?>" alt="" loading="lazy" decoding="async" /><span class="pi-cropframe pi-cropframe-4x5"></span><span class="pi-ratiochip">4:5 · Pinterest</span></div>
						<div class="pi-cell"><img src="<?php echo esc_url($img . 'sneaker.webp'); ?>" alt="" loading="lazy" decoding="async" /><span class="pi-cropframe pi-cropframe-16x9"></span><span class="pi-ratiochip">16:9 · Video</span></div>
					</div>
					<div class="pi-cc-foot">
						<div>
							<h3><?php esc_html_e('Aspect-ratio Auto-crop', 'product-images-for-woocommerce'); ?></h3>
							<p><?php esc_html_e('Subject-aware crop to every feed’s shape, 1:1, 4:5, 16:9, without lopping off the product.', 'product-images-for-woocommerce'); ?></p>
						</div>
						<a class="pi-learn" href="<?php echo $learn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e('Learn more', 'product-images-for-woocommerce'); ?></a>
					</div>
				</div>
			</div>

			<?php // ── Always-on local features ─────────────────────────── ?>
			<div class="pi-section-head">
				<h2><?php esc_html_e('Free &amp; always on', 'product-images-for-woocommerce'); ?></h2>
				<span class="product-images-usage"><?php esc_html_e('No account, no API key, no network calls.', 'product-images-for-woocommerce'); ?></span>
			</div>

			<div class="pi-grid pi-grid-local">
				<?php
				self::local_tile('audit', esc_html__('AI Shopper Image Audit', 'product-images-for-woocommerce'), esc_html__('Per-product score with specific fixes for ChatGPT, Google AI, Pinterest, Amazon Rufus.', 'product-images-for-woocommerce'));
				self::local_tile('deliver', esc_html__('Format-aware delivery', 'product-images-for-woocommerce'), esc_html__('JPEG/PNG to AI shoppers, WebP/AVIF to browsers (Agentic Commerce Protocol).', 'product-images-for-woocommerce'));
				self::local_tile('compliance', esc_html__('Upload-time compliance', 'product-images-for-woocommerce'), esc_html__('Auto-creates an AI-shopper JPEG sibling for every WebP/AVIF upload.', 'product-images-for-woocommerce'));
				self::local_tile('flip', esc_html__('Variation hover-swap', 'product-images-for-woocommerce'), esc_html__('Block-theme-native image flip on product cards.', 'product-images-for-woocommerce'));
				self::local_tile('video', esc_html__('Shoppable video block', 'product-images-for-woocommerce'), esc_html__('Gutenberg block with an add-to-cart overlay.', 'product-images-for-woocommerce'));
				self::local_tile('dedupe', esc_html__('Image dedupe', 'product-images-for-woocommerce'), esc_html__('Perceptual-hash detection of duplicate product images.', 'product-images-for-woocommerce'));
				?>
			</div>
			<?php self::footer(); ?>
		</div>
		<?php
	}

	/**
	 * A compact always-on feature tile with an inline icon.
	 *
	 * @param string $kind  Icon key.
	 * @param string $title Escaped title.
	 * @param string $desc  Escaped description.
	 * @return void
	 */
	private static function local_tile($kind, $title, $desc) {
		?>
		<div class="pi-card pi-card-local">
			<span class="pi-ico pi-ico-<?php echo esc_attr($kind); ?>" aria-hidden="true"></span>
			<div class="pi-card-body">
				<h3><?php echo esc_html($title); ?></h3>
				<p><?php echo esc_html($desc); ?></p>
			</div>
		</div>
		<?php
	}

	public static function render_audit() {
		$mode = Product_Images_Plugin::auth_mode();
		?>
		<div class="wrap product-images-wrap product-images-audit">
			<h1 class="screen-reader-text"><?php esc_html_e('AI Shopper Image Audit', 'product-images-for-woocommerce'); ?></h1>

			<div id="pia-app"
				data-connect="<?php echo esc_url(self::settings_url('ai-features')); ?>"
				data-managed="<?php echo $mode === 'managed' ? '1' : '0'; ?>">

				<?php // ── Hero: store score + stat tiles + soft (lead-capture) CTA ── ?>
				<div class="pia-hero">
					<div class="pia-hero-main">
						<div class="pia-ring" id="pia-ring" aria-hidden="true">
							<svg viewBox="0 0 120 120">
								<circle class="pia-ring-bg" cx="60" cy="60" r="52"></circle>
								<circle class="pia-ring-fg" id="pia-ring-fg" cx="60" cy="60" r="52"></circle>
							</svg>
							<div class="pia-ring-num"><span class="pia-num-inner"><span id="pia-score">—</span><small>/100</small></span></div>
						</div>
						<div class="pia-hero-copy">
							<p class="pi-eyebrow"><?php esc_html_e('AI SHOPPER IMAGE AUDIT', 'product-images-for-woocommerce'); ?></p>
							<h2 id="pia-verdict"><?php esc_html_e('Scoring your catalog…', 'product-images-for-woocommerce'); ?></h2>
							<p class="pia-hero-sub"><?php esc_html_e('How well ChatGPT, Google AI Mode, Perplexity, Pinterest and Amazon Rufus can read and recommend your product images.', 'product-images-for-woocommerce'); ?></p>
							<div class="pia-stats" id="pia-stats"></div>
							<div class="pia-alert" id="pia-alert" hidden></div>
							<p class="pia-cta-row">
								<button type="button" class="button button-primary button-hero" id="pia-explain">
									<?php esc_html_e('See how AI shoppers read your store →', 'product-images-for-woocommerce'); ?>
								</button>
								<span class="pia-progress" id="pia-progress"></span>
							</p>
							<div class="pia-explain-out" id="pia-explain-out" hidden></div>
						</div>
					</div>
				</div>

				<?php // ── Product cards (populated progressively by audit.js) ── ?>
				<div class="pia-toolbar">
					<h3 id="pia-grid-title"><?php esc_html_e('Products', 'product-images-for-woocommerce'); ?></h3>
					<div class="pia-filters" id="pia-filters" hidden>
						<button type="button" class="pia-chip-btn is-active" data-filter="all"><?php esc_html_e('All', 'product-images-for-woocommerce'); ?></button>
						<button type="button" class="pia-chip-btn" data-filter="fail"><?php esc_html_e('Needs work', 'product-images-for-woocommerce'); ?></button>
						<button type="button" class="pia-chip-btn" data-filter="pass"><?php esc_html_e('Passing', 'product-images-for-woocommerce'); ?></button>
					</div>
				</div>
				<div class="pia-grid" id="pia-grid" aria-live="polite"></div>
				<p class="pia-empty" id="pia-empty" hidden><?php esc_html_e('No published products to audit yet.', 'product-images-for-woocommerce'); ?></p>
			</div>
			<?php self::footer(); ?>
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
			<h1><?php esc_html_e('Product Images, Settings', 'product-images-for-woocommerce'); ?></h1>
			<h2 class="nav-tab-wrapper">
				<a href="<?php echo esc_url(admin_url('admin.php?page=' . self::SLUG)); ?>" class="nav-tab">
					<span class="dashicons dashicons-arrow-left-alt2" style="font-size:15px;line-height:1.6;height:15px;width:15px;"></span><?php esc_html_e('Dashboard', 'product-images-for-woocommerce'); ?>
				</a>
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
				<?php self::footer(); ?>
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
					<th scope="row"><?php esc_html_e('Connect xpay✦ Commerce', 'product-images-for-woocommerce'); ?></th>
					<td>
						<?php if (!empty($opts['xpay_token'])): ?>
							<code><?php echo esc_html(substr($opts['xpay_token'], 0, 12)); ?>&hellip;</code>
							<a class="button" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Re-bind', 'product-images-for-woocommerce'); ?></a>
						<?php else: ?>
							<a class="button button-primary" href="<?php echo esc_url(self::onboard_url()); ?>"><?php esc_html_e('Sign in for 100 free AI edits a month', 'product-images-for-woocommerce'); ?></a>
						<?php endif; ?>
						<p class="description"><?php esc_html_e('Opens a xpay✦ Commerce sign-in page on app.xpay.sh and returns here with a signed token. We run the AI infrastructure, so no API key is stored on your site.', 'product-images-for-woocommerce'); ?></p>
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
			<p><?php esc_html_e('Connect xpay✦ Commerce on the AI Features tab to see your quota. Your 100 free AI edits reset each month.', 'product-images-for-woocommerce'); ?></p>
		<?php endif; ?>
		<p>
			<button class="button button-primary" id="product-images-buy-pack">
				<?php esc_html_e('Buy 500-image pack, $5', 'product-images-for-woocommerce'); ?>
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
		<p class="description"><?php esc_html_e('When you use an AI feature, the image URL you choose is sent to the xpay✦ Commerce API, which runs the model on Replicate and meters your quota. No AI provider key is stored on your site. Bundle-pack purchases go through Stripe Checkout. The always-on features on the Dashboard make no network calls.', 'product-images-for-woocommerce'); ?></p>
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
			'priv_delete_err' => array('error',   __('Could not delete your install info, try again, or contact support.', 'product-images-for-woocommerce')),
			'connected'       => array('success', __('Connected to xpay✦ Commerce. AI features are ready.', 'product-images-for-woocommerce')),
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
		// Build the return URL with RAW ampersands. wp_nonce_url() HTML-encodes
		// & to &amp; (it's meant for HTML attributes); if that entity reaches the
		// browser redirect, _wpnonce arrives as "amp;_wpnonce" and the callback
		// nonce check fails with "The link you followed has expired."
		$return = add_query_arg([
			'action'   => 'product_images_token_callback',
			'_wpnonce' => wp_create_nonce('product_images_token_callback'),
		], admin_url('admin-post.php'));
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
		$email = isset($_GET['email']) ? sanitize_email(wp_unslash($_GET['email'])) : '';
		$opts = get_option('product_images_settings', []);
		$opts['xpay_token'] = $token;
		if ($email) {
			$opts['xpay_email'] = $email;
		}
		update_option('product_images_settings', $opts);
		// Record the site -> account (email) mapping, then prime the quota.
		Product_Images_Provider_Xpay_Managed::connect($email);
		Product_Images_Provider_Xpay_Managed::get_usage();
		wp_safe_redirect(self::settings_url('ai-features', 'connected'));
		exit;
	}
}
