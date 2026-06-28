/* SPDX-License-Identifier: GPL-2.0-or-later */
(function () {
	function attach() {
		document.querySelectorAll('a[data-product-images-swap]').forEach(function (a) {
			if (a.dataset.productImagesReady) return;
			a.dataset.productImagesReady = '1';
			var primary = a.querySelector('img');
			if (!primary) return;
			primary.classList.add('product-images-primary');
			var swap = document.createElement('img');
			swap.src = a.dataset.productImagesSwap;
			swap.loading = 'lazy';
			swap.alt = '';
			swap.className = 'product-images-swap';
			a.appendChild(swap);
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', attach);
	} else {
		attach();
	}
})();
