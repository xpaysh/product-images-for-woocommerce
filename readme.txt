=== Product Images for WooCommerce — AI Enhancer, Background Remover, Variation Flipper & Shoppable Video ===
Contributors: xpaysh
Tags: woocommerce, product images, ai, background remover, image optimization, alt text, variation, shoppable video
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The 2026 image stack for WooCommerce — AI background removal, scene generation, image enhancer, smart alt text, modern variation flipper, shoppable video block, and AI-shopper-aware delivery so your products render in ChatGPT, Perplexity & Google AI.

== Description ==

**Will your products show up in ChatGPT Shopping? Run the AI Shopper Image Audit — 30 seconds, no signup.**

OpenAI's Agentic Commerce Protocol (Jan 2026) requires `image_url` to be **JPEG or PNG only**. Most WordPress image plugins push WebP/AVIF as default — which breaks ChatGPT carousels. Google AI Mode enforces 500×500 minimum from 30 June 2026. Perplexity prefers lifestyle backgrounds. Amazon Rufus reads text inside product images as a ranking signal. **None of this is reflected in existing wp.org image plugins.**

Product Images for WooCommerce closes that gap.

= Hero features =

1. **AI Background Remover + Scene Generator** — detect product subject, remove background or replace with AI-generated lifestyle scene (kitchen, outdoor, studio). Single photo or bulk catalog pass.
2. **AI Image Enhancer** — upscale low-res product photos (2x/4x), denoise, sharpen. Bulk + on-upload.
3. **AI Alt Text for SEO + AI Shoppers** — generate descriptive alt text using merchant's vision-LLM; bulk-fix existing catalog; emit into Product schema.
4. **Variation Hover-Swap** — hover product card, variation images swap smoothly. Block-theme friendly, works with WC variation attributes.
5. **Shoppable Video Block** — Gutenberg block with product pins and add-to-cart overlay. Uploaded video + YouTube/Vimeo/TikTok embed.

= The moat (always-on, no account) =

- **Format-aware delivery** — serve AVIF/WebP to browsers via `<picture>`; serve JPEG/PNG to AI shopper UAs (ChatGPT-User, Claude-User, Perplexity-User, GPTBot, etc.) — the ACP spec requirement no other plugin implements.
- **Marketplace-feed aspect-ratio auto-crop** — subject-aware crop to 1:1 (GMC + ACP), 4:5 (Pinterest), 16:9 (video posters); 75–90% subject fill per Google spec.
- **AI Shopper Image Audit** — per-product score: "this image fails ChatGPT carousel (WebP), passes Google AI (1500×1500), fails Pinterest (white-bg only)" + 5 specific fixes per product.

= Additional features =

- **Image OCR + text-as-schema** — detect text inside images via local Tesseract; expose as Product schema attribute. Rufus signal.
- **Upload-time format-compliance warning** — when you upload WebP/AVIF, plugin auto-creates a JPEG sibling and tells you why.
- **Image dedupe + canonicalization** — perceptual-hash detection of duplicate images; consistent `og:image` and JSON-LD `image[]` emission.
- **3D / GLB viewer block** (opt-in) — `<model-viewer>` for eyewear, beauty, furniture, sneakers stores.

= Pricing =

- **Free forever**: 7 of 12 features are fully local and never call any API. The audit, format-aware delivery, flipper, video block, OCR, dedupe, and upload-compliance work without an account.
- **AI features (managed)**: 100 free AI-processed images per month per site. Then $5 for a 500-image pack (one-time, never expires).
- **AI features (BYO key)**: paste your Replicate API key — unlimited use, you pay Replicate directly, no xpay account needed.

= Third-party services =

For AI features the plugin can call:
- **Replicate** (cjwbw/rembg, flux-schnell, real-esrgan, moondream) — required only for AI features.
- **xpay** (api.xpay.sh) — only when using the managed tier for proxying Replicate + Stripe billing.
- **Stripe** — only on bundle pack purchase.

All three are optional. The 7 local features need none.

== Screenshots ==
1. AI Background Remover — 4 lifestyle variants in one click
2. AI Image Enhancer — before/after upscale
3. AI Alt Text — bulk-fix 200 missing alts in 5s
4. Variation Hover-Swap — block-theme native
5. Shoppable Video Block — tap overlay → product card

== Installation ==
1. Install from the WordPress.org plugin directory or upload the zip via Plugins → Add New.
2. Activate. Visit Product Images → Dashboard.
3. (Optional) Sign in to xpay for 100 free AI images/month, or paste a Replicate key for unlimited BYO use.

== Frequently Asked Questions ==

= Do I need a paid account to use this plugin? =
No. 7 features (format-aware delivery, audit, flipper, video block, OCR, dedupe, upload-compliance) are fully local and free forever.

= What if I don't want to send images to a third-party API? =
Use only the local features — no API call is ever made. AI features require explicit opt-in via Replicate (BYO) or xpay-managed sign-in.

= Does the free tier really cover real stores? =
100 images/month covers about 20–50 typical products with one AI feature each. Bulk one-time catalog passes are what the $5/500-image pack is for.

= Does this conflict with Smush / EWWW / Imagify / Jetpack Boost? =
No. Those plugins compress and serve WebP/AVIF. This plugin sits next to them and adds AI workflows + AI-shopper delivery. We auto-detect their CDN.

== Changelog ==
= 1.0.0 =
* Initial release. 5 AI features, 6 always-free features, 1 opt-in 3D viewer.

== Upgrade Notice ==
= 1.0.0 =
First release.
