/* Hero: manga pages that turn, focus lines drawn on a canvas, light movement with the pointer. */
(() => {
	const hero = document.getElementById('hero');
	if (!hero) return;
	const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
	const canvas = hero.querySelector('canvas');
	const ctx = canvas.getContext('2d');
	const slides = [...hero.querySelectorAll('.slide')];
	const dots = [...hero.querySelectorAll('[data-slide]:not([data-slide=next])')];
	let index = 0;
	let color;

	/* Focus lines, redrawn at 12 frames a second for a moment, the way anime does it, then left still. */
	const draw = (power) => {
		const { width: w, height: h } = canvas;
		const cx = w * 0.62;
		const cy = h * 0.46;
		const far = Math.hypot(w, h);
		ctx.clearRect(0, 0, w, h);
		ctx.fillStyle = color;
		const n = 110;
		for (let i = 0; i < n; i++) {
			const a = ((i + Math.random() * 0.8) / n) * Math.PI * 2;
			const near = Math.min(w, h) * (0.5 + Math.random() * 0.34 - power * 0.12);
			const half = (0.0022 + Math.random() * 0.0075) * (1 + power);
			ctx.globalAlpha = 0.14 + Math.random() * 0.2 + power * 0.22;
			ctx.beginPath();
			ctx.moveTo(cx + Math.cos(a) * near, cy + Math.sin(a) * near);
			ctx.lineTo(cx + Math.cos(a - half) * far, cy + Math.sin(a - half) * far);
			ctx.lineTo(cx + Math.cos(a + half) * far, cy + Math.sin(a + half) * far);
			ctx.fill();
		}
	};
	let timer;
	const burst = () => {
		clearInterval(timer);
		if (still) { draw(0); return; }
		let left = 9;
		draw(1);
		timer = setInterval(() => {
			draw(Math.max(0, --left / 9));
			if (left <= 0) clearInterval(timer);
		}, 83);
	};
	const size = () => {
		const ratio = Math.min(devicePixelRatio || 1, 2);
		canvas.width = canvas.clientWidth * ratio;
		canvas.height = canvas.clientHeight * ratio;
		color = getComputedStyle(hero).borderTopColor;
	};
	let width = 0;
	new ResizeObserver(() => {
		if (canvas.clientWidth === width) return;
		const first = !width;
		width = canvas.clientWidth;
		size();
		if (first) burst(); else draw(0);
	}).observe(hero);
	document.addEventListener('ani:theme', () => { size(); burst(); });

	/* Turning the page */
	const show = (next) => {
		next = (next + slides.length) % slides.length;
		if (next === index) return;
		const old = slides[index];
		slides.forEach((s) => s.classList.remove('is-out-l', 'is-turning'));
		hero.classList.add('was-turned');
		old.classList.remove('is-on');
		old.inert = true;
		if (!still) {
			old.classList.add('is-out-l');
			old.addEventListener('animationend', (e) => e.target === old && old.classList.remove('is-out-l'), { once: true });
			slides[next].classList.add('is-turning');
		}
		slides[next].classList.add('is-on');
		slides[next].inert = false;
		dots.forEach((d, i) => d.setAttribute('aria-pressed', i === next));
		index = next;
		burst();
	};
	hero.addEventListener('click', (e) => {
		const b = e.target.closest('[data-slide]');
		if (b) show(b.dataset.slide === 'next' ? index + 1 : Number(b.dataset.slide));
	});
	let startX = null;
	hero.addEventListener('touchstart', (e) => { startX = e.touches[0].clientX; }, { passive: true });
	hero.addEventListener('touchend', (e) => {
		const dx = e.changedTouches[0].clientX - startX;
		if (Math.abs(dx) > 48) show(index + (dx < 0 ? 1 : -1));
	}, { passive: true });

	if (still) return;
	if (matchMedia('(hover: hover)').matches) {
		hero.addEventListener('pointermove', (e) => {
			const r = hero.getBoundingClientRect();
			hero.style.setProperty('--px', ((e.clientX - r.left) / r.width - 0.5).toFixed(3));
			hero.style.setProperty('--py', ((e.clientY - r.top) / r.height - 0.5).toFixed(3));
		});
	}
	/* The strip moves with the page, never by itself. */
	const strip = document.querySelector('.strip__in');
	let waiting = false;
	addEventListener('scroll', () => {
		if (waiting) return;
		waiting = true;
		requestAnimationFrame(() => { strip.style.setProperty('--s', `${Math.min(scrollY * 0.35, strip.scrollWidth / 2)}px`); waiting = false; });
	}, { passive: true });
})();
