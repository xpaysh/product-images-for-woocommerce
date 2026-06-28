/* SPDX-License-Identifier: GPL-2.0-or-later */
(function ($) {
	$(function () {
		// Billing page: kick off Stripe checkout.
		$('#product-images-buy-pack').on('click', function (e) {
			e.preventDefault();
			var $btn = $(this).prop('disabled', true).text('Opening Stripe…');
			$.ajax({
				url: PRODUCT_IMAGES.ajax_url,
				method: 'POST',
				data: { action: 'product_images_buy_pack', _wpnonce: PRODUCT_IMAGES.nonce, sku: 'product_images_bundle_500' }
			}).done(function (resp) {
				if (resp && resp.success && resp.data && resp.data.url) {
					window.location.href = resp.data.url;
				} else {
					alert((resp && resp.data && resp.data.message) || 'Could not open Stripe Checkout.');
					$btn.prop('disabled', false).text('Buy 500-image pack — $5');
				}
			}).fail(function () {
				alert('Network error opening Stripe.');
				$btn.prop('disabled', false).text('Buy 500-image pack — $5');
			});
		});

		// Audit dashboard: fetch & render top 20 products.
		var $audit = $('#product-images-audit-app');
		if ($audit.length) {
			$audit.html('<p>Audit dashboard coming online — open a product to see its score in the right sidebar.</p>');
		}
	});
})(jQuery);
