/* Club: points at checkout, buying a design, invitation link, photo for a review. */
(() => {
	const $ = (s, el = document) => el.querySelector(s);

	/* Points. The box is drawn again by the shop after every change, so listen on the page. */
	document.addEventListener('change', async (e) => {
		if (!e.target.matches('[data-points]')) return;
		const box = $('#ani-points');
		box.classList.add('is-loading');
		try {
			await fetch(`${ANI.ajax}ani_points_use`, { method: 'POST', body: new URLSearchParams({ points: e.target.value }), credentials: 'same-origin' });
		} finally {
			box.classList.remove('is-loading');
			const cart = document.body.matches('.woocommerce-cart');
			window.jQuery?.(document.body).trigger(cart ? 'wc_update_cart' : 'update_checkout');
		}
	});

	const buy = $('.dbuy');
	buy?.addEventListener('submit', async (e) => {
		e.preventDefault();
		const button = $('button', buy);
		const msg = $('.buybox__msg', buy);
		button.disabled = true;
		msg.hidden = true;
		try {
			const json = await ANI.cartCall('ani_design_buy', { design: buy.dataset.design, size: new FormData(buy).get('size') });
			if (json.error) throw new Error(json.error);
			ANI.showAdded('✓ Добавено в количката');
		} catch (err) {
			msg.textContent = /[а-я]/i.test(err.message) ? err.message : 'Не успяхме да добавим дрехата. Опитай пак.';
			msg.hidden = false;
		}
		button.disabled = false;
	});

	document.addEventListener('click', async (e) => {
		const b = e.target.closest('[data-copy]');
		if (!b) return;
		const field = $('input', b.parentElement);
		field.select();
		try { await navigator.clipboard.writeText(field.value); } catch { document.execCommand('copy'); }
		b.textContent = '✓ Копирано';
		setTimeout(() => { b.textContent = 'Копирай'; }, 1800);
	});

	/* A second press confirms, without a browser window */
	document.addEventListener('submit', (e) => {
		const ask = e.target.dataset.ask;
		if (!ask || e.target.dataset.sure) return;
		e.preventDefault();
		const form = e.target;
		const b = $('button', form);
		const text = b.textContent;
		form.dataset.sure = '1';
		b.textContent = `${ask} Натисни пак`;
		b.classList.add('is-ask');
		setTimeout(() => { delete form.dataset.sure; b.textContent = text; b.classList.remove('is-ask'); }, 5000);
	});

	/* Phone photos are large. Make them smaller before they are sent. */
	$('[data-shrink]')?.addEventListener('change', async (e) => {
		const field = e.target;
		const file = field.files[0];
		if (!file || file.size < 900000) return;
		try {
			const img = await createImageBitmap(file, { imageOrientation: 'from-image' });
			const k = Math.min(1, 1600 / Math.max(img.width, img.height));
			const c = document.createElement('canvas');
			c.width = Math.round(img.width * k);
			c.height = Math.round(img.height * k);
			c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
			const blob = await new Promise((done) => { c.toBlob(done, 'image/jpeg', 0.86); });
			const list = new DataTransfer();
			list.items.add(new File([blob], 'snimka.jpg', { type: 'image/jpeg' }));
			field.files = list.files;
		} catch { /* the original goes, and the shop checks it */ }
	});
})();
