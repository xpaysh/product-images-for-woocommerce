=== Product Images for WooCommerce ===
Contributors: xpaysh
Tags: woocommerce, product images, background remover, alt text, shoppable video
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI background removal, scene gen, enhancer, alt text, variation flipper & shoppable video, plus AI-shopper delivery for ChatGPT.

== Description ==

**Will your products show up in ChatGPT Shopping? Run the AI Shopper Image Audit, 30 seconds, no signup.**

OpenAI's Agentic Commerce Protocol (Jan 2026) requires `image_url` to be **JPEG or PNG only**. Most WordPress image plugins push WebP/AVIF as default, which breaks ChatGPT carousels. Google AI Mode enforces a 500×500 minimum from 30 June 2026. Perplexity prefers lifestyle backgrounds. Amazon Rufus reads text inside product images as a ranking signal. Product Images for WooCommerce closes that gap.

= Free &amp; always on, no account, no API =

These six features work the moment you activate, with zero account and zero network calls:

- **AI Shopper Image Audit**, per-product score: "fails ChatGPT carousel (WebP), passes Google AI (1500×1500), outside Pinterest ratio" with specific fixes per product. Shown right on the Edit Product screen.
- **Format-aware delivery**, serve AVIF/WebP to browsers; serve JPEG/PNG to AI shopper user-agents (ChatGPT-User, Claude-User, PerplexityBot, GPTBot, etc.), the Agentic Commerce Protocol requirement.
- **Upload-time format compliance**, when you upload a WebP/AVIF image, the plugin auto-creates a JPEG sibling so AI shoppers can still render it, and tells you what it did.
- **Variation hover-swap**, hover a product card and the image swaps to a variation or gallery image. Block-theme friendly.
- **Shoppable video block**, a Gutenberg block with product pins and an add-to-cart overlay.
- **Image dedupe**, perceptual-hash detection of duplicate product images you've re-uploaded.

= AI features (optional) =

Connect once, sign in to xpay✦ Commerce for 100 free AI edits a month, and unlock:

1. **AI Background Remover + Scene Generator**, detect the product subject, remove the background or replace it with an AI-generated lifestyle scene. Single photo or bulk catalog pass.
2. **AI Image Enhancer**, upscale low-res product photos (2x/4x), denoise, sharpen.
3. **AI Alt Text**, generate descriptive alt text for SEO and AI shoppers; bulk-fix an existing catalog.
4. **Marketplace-feed aspect-ratio auto-crop**, subject-aware crop to 1:1 (GMC + ACP), 4:5 (Pinterest), 16:9 (video posters).

= Pricing =

- **Free forever**: the six always-on features above are fully local.
- **AI features**: 100 free AI edits per month per site. Then $5 for a 500-image pack, one-time, credits never expire. We run the AI infrastructure, so there’s no separate provider account or API key to manage.

= Open source =

Read the code, file an issue, or send a pull request: <https://github.com/xpaysh/product-images-for-woocommerce>

== Third-party services ==

When you use an AI feature, the image URL you select is sent to the xpay✦ Commerce API (api.xpay.sh), which runs the model on Replicate (models such as cjwbw/rembg, black-forest-labs/flux-schnell, nightmareai/real-esrgan and lucataco/moondream) and meters your quota. No AI-provider API key is stored on your site. Bundle-pack purchases are completed through Stripe Checkout.

The plugin can also send anonymous install info to xpay✦ Commerce (api.xpay.sh) for diagnostics, your site URL and slug, your WordPress / WooCommerce / plugin versions, and your active product count. This is opt-in and controlled by a single toggle on the Settings → Privacy tab; you can delete it there at any time.

When you click "See how AI shoppers read your store" (or a product's "Why?") on the AI Shopper Image Audit screen, the plugin sends that screen's aggregate audit numbers, your site URL, WordPress / WooCommerce / plugin versions, product count, overall score, and how many products fail each check, to the xpay✦ Commerce API (product-images.xpay.sh) to generate a plain-language explanation. No image files and no order or customer data are sent. This only happens when you click; the audit itself runs entirely on your site with no network calls.

- Replicate, <https://replicate.com> ([terms](https://replicate.com/terms), [privacy](https://replicate.com/privacy))
- xpay✦ Commerce API, <https://api.xpay.sh> ([terms](https://www.xpay.sh/legal/terms/), [privacy](https://www.xpay.sh/legal/privacy-policy/))
- Stripe, <https://stripe.com> ([terms](https://stripe.com/legal), [privacy](https://stripe.com/privacy))

== Screenshots ==
1. AI Shopper Image Audit, per-product score on the Edit Product screen
2. AI Background Remover, cutout and lifestyle scene variants
3. AI Image Enhancer, before/after upscale
4. AI Alt Text, bulk-fix missing alt text
5. Shoppable Video Block, tap overlay → product card

== Installation ==
1. Install from the WordPress.org plugin directory, or upload the zip via Plugins → Add New.
2. Activate. Visit Product Images → Dashboard.
3. (Optional) On Settings → AI Features, sign in to xpay✦ Commerce for 100 free AI edits a month.

== Frequently Asked Questions ==

= Do I need a paid account to use this plugin? =
No. Six features, the AI Shopper Image Audit, format-aware delivery, upload-time format compliance, variation hover-swap, shoppable video block, and image dedupe, are fully local and free forever.

= What gets sent to a third party? =
Only when you use an AI feature: the image URL you select goes to the xpay✦ Commerce API, which runs the model on Replicate. Bundle-pack purchases go through Stripe. See the Third-party services section above.

= Does the free AI tier really cover a real store? =
100 AI edits a month cover roughly 20–50 typical products with one AI feature each. The $5 / 500-image pack is for bulk one-time catalog passes.

= Does this conflict with Smush / EWWW / Imagify / Jetpack Boost? =
No. Those plugins compress and serve WebP/AVIF. This plugin sits alongside them and adds AI workflows plus AI-shopper delivery, and detects their CDN.

== Changelog ==
= 1.0.0 =
* Initial release. Six always-on local features and four AI features.

== Upgrade Notice ==
= 1.0.0 =
First release.
