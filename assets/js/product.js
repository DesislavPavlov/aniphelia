/* Product page: gallery, colour change on the picture, buy bar on a phone. */
(() => {
	const $ = (s, el = document) => el.querySelector(s);
	const gallery = $('.gallery');
	if (!gallery) return;
	const track = $('.gallery__track', gallery);
	const items = [...track.children];
	const nav = $('.gallery__nav', gallery);
	const go = (i, smooth = true) => track.scrollTo({ left: track.clientWidth * i, behavior: smooth ? 'smooth' : 'instant' });

	if (items.length > 1) {
		const dots = items.map((_, i) => {
			const b = document.createElement('button');
			b.type = 'button';
			b.setAttribute('aria-label', `Изглед ${i + 1} от ${items.length}`);
			b.setAttribute('aria-pressed', !i);
			b.addEventListener('click', () => go(i));
			nav.append(b);
			return b;
		});
		track.addEventListener('scroll', () => {
			const now = Math.round(track.scrollLeft / track.clientWidth);
			dots.forEach((d, i) => d.setAttribute('aria-pressed', i === now));
		}, { passive: true });
	}

	const form = $('.product [data-buybox]');
	const bar = $('.buybar');
	let swatch;
	const pick = ({ detail }) => {
		if (detail.swatch && detail.swatch !== swatch) {
			const first = !swatch;
			swatch = detail.swatch;
			for (const name of ['--g', '--i1', '--i2', '--rim']) gallery.style.setProperty(name, swatch.style.getPropertyValue(name));
			const photo = detail.first?.image ? items.findIndex((x) => Number(x.dataset.image) === detail.first.image) : -1;
			if (photo >= 0 && !first) go(photo);
			if (!first) {
				gallery.classList.remove('is-swap');
				void gallery.offsetWidth;
				gallery.classList.add('is-swap');
			}
		}
		const own = $('[data-own]');
		if (own && detail.swatch) {
			const url = new URL(own.href);
			url.searchParams.set('cvyat', $('input', detail.swatch).value);
			own.href = url;
		}
		$('.buybar__opt').textContent = [...form.querySelectorAll('.opt')].map((o) => $(':checked', o)?.dataset.label || 'избери размер').join(' · ');
	};
	form?.addEventListener('ani:pick', pick);
	form?.dispatchEvent(new Event('change'));

	if (form && bar) {
		const button = $('[type=submit]', form);
		$('button', bar).addEventListener('click', () => form.requestSubmit());
		new IntersectionObserver(([en]) => {
			// Only after the real button has gone up out of view, not before it is reached.
			const on = !en.isIntersecting && en.boundingClientRect.top < 0;
			bar.classList.toggle('is-on', on);
			bar.inert = !on;
			bar.setAttribute('aria-hidden', !on);
		}).observe(button);
	}
})();
