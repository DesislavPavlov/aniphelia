/* Design studio: garment, art, placement, price and cart. The picture itself is drawn by studio-3d.js. */
(() => {
	const root = document.querySelector('.st');
	if (!root) return;
	const $ = (s, el = root) => el.querySelector(s);
	const $$ = (s, el = root) => [...el.querySelectorAll(s)];
	const DATA = JSON.parse(document.getElementById('studio-data').textContent);
	const { limits } = DATA;
	const form = $('form');
	const canvas = $('.st__canvas');
	const rad = Math.PI / 180;
	const money = new Intl.NumberFormat('bg-BG', { style: 'currency', currency: 'EUR' });
	const cm = (n) => String(Math.round(n * 10) / 10).replace('.', ',');
	const phone = matchMedia('(max-width: 999px)');

	/* What the shopper has chosen. areas: id => art. Art: canvas, name, width, height, token, state, x, y, w, rot. */
	const now = { product: DATA.products[0], color: '', size: '', area: '', areas: {}, edit: '' };
	let viewer = null;
	let known = {};
	const defs = () => DATA.garments[now.product.garment].filter((a) => !viewer || known[a.id]);
	const def = (id = now.area) => DATA.garments[now.product.garment].find((a) => a.id === id);
	const art = () => now.areas[now.area];
	const variation = () => now.product.variations.find((v) => (!v.color || v.color === now.color) && (!v.size || v.size === now.size));
	const colorHex = () => now.product.colors.find((c) => c.slug === now.color)?.hex || '#e9e7f2';

	const say = (el, text, isError) => {
		el.hidden = !text;
		el.textContent = text || '';
		el.classList.toggle('is-err', !!isError);
	};

	/* Draft: a reload or a phone call must not lose the design. */
	const KEY = 'ani-studio';
	const save = () => {
		const areas = {};
		for (const [id, a] of Object.entries(now.areas)) {
			if (a.token) areas[id] = { token: a.token, name: a.name, width: a.width, height: a.height, x: a.x, y: a.y, w: a.w, rot: a.rot };
		}
		try { localStorage.setItem(KEY, JSON.stringify({ product: now.product.id, color: now.color, size: now.size, areas })); } catch { /* private mode */ }
	};
	const saved = () => { try { return JSON.parse(localStorage.getItem(KEY)); } catch { return null; } };

	/* Placement in cm. The same rules run again on the server. */
	const box = (a, w = a.w) => {
		const h = (w * a.height) / a.width;
		const c = Math.abs(Math.cos(a.rot * rad));
		const s = Math.abs(Math.sin(a.rot * rad));
		return { h, bw: w * c + h * s, bh: w * s + h * c };
	};
	const biggest = (a, d) => {
		const b = box(a, 1);
		return Math.floor(Math.min(d.w / b.bw, d.h / b.bh) * 100) / 100;
	};
	const settle = (id) => {
		const a = now.areas[id];
		const d = def(id);
		a.w = Math.min(biggest(a, d), Math.max(1, a.w));
		const { h, bw, bh } = box(a);
		a.h = h;
		const mx = Math.max(0, (d.w - bw) / 2);
		const my = Math.max(0, (d.h - bh) / 2);
		a.x = Math.min(mx, Math.max(-mx, a.x));
		a.y = Math.min(my, Math.max(-my, a.y));
		viewer?.place(id, { x: a.x, y: a.y, w: a.w, h: a.h, rot: a.rot });
	};
	const dpi = (a) => Math.round(a.width / (a.w / 2.54));

	/* Panel */
	const tab = (name) => {
		root.dataset.tab = name;
		$$('.st__tabs button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.tab === name));
	};
	const quality = () => {
		const a = art();
		const el = $('.st__quality');
		const n = dpi(a);
		const [kind, text] = n >= limits.good ? ['ok', '✓ Качеството за печат е добро'] : n >= limits.low ? ['warn', '! Може да излезе размазано. Намали го или качи по-голям файл.'] : ['err', '✕ Файлът е твърде малък за този размер.'];
		el.dataset.kind = kind;
		el.textContent = `${text} (около ${n} DPI)`;
	};
	const showFit = () => {
		const a = art();
		$('.st__nofit').hidden = !!a;
		$('.st__fit').hidden = !a;
		if (!a) return;
		const max = biggest(a, def());
		const w = form.elements.w;
		w.max = max;
		w.min = Math.min(3, max);
		w.value = a.w;
		form.elements.rot.value = a.rot;
		$('[data-size]').textContent = `${cm(a.w)} × ${cm(a.h)} см`;
		$('[data-rot]').textContent = `${a.rot}°`;
		quality();
	};
	const showArt = () => {
		const a = art();
		$('.st__file').hidden = !!a;
		$('.st__art').hidden = !a;
		const bar = $('.st__art progress');
		bar.hidden = a?.state !== 'busy';
		if (!a) { say($('[data-art-msg]'), ''); return; }
		$('[data-art-name]').textContent = a.name;
		$('[data-art-info]').textContent = a.state === 'busy' ? 'Качваме…' : a.state === 'bad' ? 'Не е качен' : `✓ Качено · ${a.width} × ${a.height} px`;
		bar.value = a.progress || 0;
		const c = $('.st__thumb canvas');
		const g = c.getContext('2d');
		const k = Math.min(c.width / a.canvas.width, c.height / a.canvas.height);
		g.clearRect(0, 0, c.width, c.height);
		g.drawImage(a.canvas, (c.width - a.canvas.width * k) / 2, (c.height - a.canvas.height * k) / 2, a.canvas.width * k, a.canvas.height * k);
		if (a.state === 'bad') say($('[data-art-msg]'), a.error, true);
		else say($('[data-art-msg]'), a.solid ? 'Фонът на картинката е плътен и ще се отпечата като правоъгълник. С прозрачен фон ще изглежда по-добре.' : '');
	};
	const showAreas = () => {
		const holder = $('[data-areas]');
		holder.replaceChildren(...defs().map((d) => {
			const b = document.createElement('button');
			b.type = 'button';
			b.dataset.area = d.id;
			b.textContent = d.label;
			b.setAttribute('aria-pressed', d.id === now.area);
			b.classList.toggle('is-used', !!now.areas[d.id]);
			return b;
		}));
	};
	const showSum = () => {
		const v = variation() || now.product.variations.find((x) => x.color === now.color) || now.product.variations[0];
		const used = defs().filter((d) => now.areas[d.id]);
		const rows = [[now.product.name, money.format(v.price)], ...used.map((d) => [`Печат ${d.label.toLowerCase()}`, d.fee === null ? 'предстои' : money.format(d.fee)])];
		$('[data-sum]').replaceChildren(...rows.map(([a, b]) => {
			const p = document.createElement('p');
			p.append(Object.assign(document.createElement('span'), { textContent: a }), Object.assign(document.createElement('span'), { textContent: b }));
			return p;
		}));
		const unknown = used.some((d) => d.fee === null);
		$('[data-total-label]').textContent = unknown ? 'Без цената на печата' : 'Общо';
		$('[data-total]').textContent = money.format(v.price + used.reduce((n, d) => n + (d.fee || 0), 0));
		const button = $('[type=submit]');
		const closed = used.some((d) => !d.open);
		button.disabled = closed;
		if (!button.classList.contains('is-busy')) button.textContent = closed ? 'Поръчките предстоят' : now.edit ? 'Запази промените' : 'Добави в количката';
	};
	const show = () => { showAreas(); showArt(); showFit(); showSum(); };

	const pick = (name, value, label, extra) => {
		const l = document.createElement('label');
		l.className = 'pick';
		const i = Object.assign(document.createElement('input'), { type: 'radio', name, value });
		i.dataset.label = label;
		const s = document.createElement('span');
		s.textContent = label;
		l.append(i, s);
		extra?.(l, i, s);
		return l;
	};
	const showSizes = () => {
		const p = now.product;
		$('[data-sizes]').replaceChildren(...p.sizes.map((s) => pick('size', s.slug, s.name, (l, i) => {
			i.disabled = !p.variations.some((v) => v.stock && (!v.color || v.color === now.color) && (!v.size || v.size === s.slug));
			if (i.disabled && now.size === s.slug) now.size = '';
			i.checked = now.size === s.slug;
		})));
		$('.opt--size .opt__value').textContent = p.sizes.find((s) => s.slug === now.size)?.name || 'избери';
		$('.opt--size').hidden = !p.sizes.length;
	};
	const showWear = () => {
		const p = now.product;
		if (!p.colors.some((c) => c.slug === now.color)) now.color = p.colors[0]?.slug || '';
		$$('[name=product]').forEach((i) => { i.checked = Number(i.value) === p.id; });
		$('[data-colors]').replaceChildren(...p.colors.map((c) => pick('color', c.slug, c.name, (l, i, s) => {
			l.style.setProperty('--g', c.hex);
			l.title = c.name;
			s.className = 'sr';
			i.checked = c.slug === now.color;
		})));
		$('.opt--color').hidden = !p.colors.length;
		showSizes();
		showColor();
	};
	const showColor = () => {
		$('.opt--color .opt__value').textContent = now.product.colors.find((c) => c.slug === now.color)?.name || '';
		viewer?.setColor(colorHex());
		const n = parseInt(colorHex().slice(1), 16);
		root.classList.toggle('is-light', (n >> 16) * 0.299 + ((n >> 8) & 255) * 0.587 + (n & 255) * 0.114 > 150);
	};

	const goArea = (id, look = true) => {
		now.area = id;
		viewer?.select(id);
		if (look) viewer?.look({ yaw: def().yaw * rad, pitch: 0.05 });
		show();
	};

	/* Art */
	const toCanvas = (source, w, h) => {
		const max = phone.matches ? 1400 : 2048;
		const k = Math.min(1, max / Math.max(w, h));
		const c = document.createElement('canvas');
		c.width = Math.max(1, Math.round(w * k));
		c.height = Math.max(1, Math.round(h * k));
		c.getContext('2d').drawImage(source, 0, 0, c.width, c.height);
		return c;
	};
	const isSolid = (c) => {
		const g = c.getContext('2d');
		return [[0, 0], [c.width - 1, 0], [0, c.height - 1], [c.width - 1, c.height - 1]].every(([x, y]) => g.getImageData(x, y, 1, 1).data[3] > 250);
	};
	const picture = async (blob) => {
		const url = URL.createObjectURL(blob);
		try {
			const img = new Image();
			img.src = url;
			await img.decode();
			return { canvas: toCanvas(img, img.naturalWidth, img.naturalHeight), width: img.naturalWidth, height: img.naturalHeight };
		} finally {
			URL.revokeObjectURL(url);
		}
	};
	const upload = (a, blob) => {
		a.state = 'busy';
		a.progress = 0;
		a.sent = new Promise((done) => {
			const body = new FormData();
			body.append('file', blob, a.name);
			const x = new XMLHttpRequest();
			a.request = x;
			const fail = (text) => { a.state = 'bad'; a.error = text; show(); done(false); };
			x.open('POST', `${ANI.rest}art`);
			x.responseType = 'json';
			x.upload.onprogress = (e) => { a.progress = e.loaded / e.total; if (art() === a) $('.st__art progress').value = a.progress; };
			x.onload = () => {
				if (x.status !== 200 || !x.response?.token) { fail(x.response?.message || 'Файлът не се качи. Опитай пак.'); return; }
				a.token = x.response.token;
				a.state = 'ok';
				save();
				show();
				done(true);
			};
			x.onerror = () => fail('Файлът не се качи. Провери връзката и опитай пак.');
			x.onabort = () => done(false);
			x.send(body);
		});
	};
	const setArt = (id, a) => {
		now.areas[id]?.request?.abort();
		if (a) now.areas[id] = a; else delete now.areas[id];
		viewer?.setArt(id, a?.canvas || null);
		if (a) settle(id);
	};
	const addFile = async (blob, name) => {
		const id = now.area;
		const msg = $('[data-art-msg]');
		say(msg, '');
		tab(phone.matches ? 'art' : root.dataset.tab);
		const head = new Uint8Array(await blob.slice(0, 8).arrayBuffer());
		if (String.fromCharCode(...head.slice(1, 4)) !== 'PNG' || head[0] !== 0x89) { say(msg, 'Приемаме само PNG файлове. Запази картинката като PNG и опитай пак.', true); return; }
		if (blob.size > limits.mb * 1048576) { say(msg, `Файлът е над ${limits.mb} MB. Намали го и опитай пак.`, true); return; }
		let pic;
		try { pic = await picture(blob); } catch { say(msg, 'Не можем да отворим този файл. Запази го пак като PNG.', true); return; }
		if (pic.width * pic.height > limits.mp * 1e6) { say(msg, `Картинката е ${pic.width} × ${pic.height} пиксела. Намали я до най-много ${limits.mp} мегапиксела.`, true); return; }
		if (Math.max(pic.width, pic.height) < limits.min) { say(msg, `Картинката е твърде малка. Нужни са поне ${limits.min} пиксела.`, true); return; }
		if (!known[id]) return;
		const d = def(id);
		const a = { ...pic, name, x: 0, y: 0, rot: 0, w: 1, solid: isSolid(pic.canvas) };
		a.w = Math.min(biggest(a, d) * 0.85, Math.max(5, pic.width / (limits.good / 2.54)));
		// Chest prints sit a little above the middle of the area.
		if (id === 'front' || id === 'back') a.y = d.h;
		setArt(id, a);
		if (id === 'front' || id === 'back') { a.y *= 0.6; settle(id); }
		upload(a, blob);
		viewer.look({ yaw: d.yaw * rad, pitch: 0.05 });
		show();
		if (phone.matches) tab('fit');
	};
	const sample = async (id) => {
		const s = DATA.samples[id];
		const [a, b] = s[root.classList.contains('is-light') ? 'light' : 'dark'];
		const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 104 104" width="2000" height="2000" style="--i1:${a};--i2:${b};--g:${colorHex()}">${document.getElementById(`p-${id}`).innerHTML}</svg>`;
		const img = new Image();
		img.src = `data:image/svg+xml,${encodeURIComponent(svg)}`;
		await img.decode();
		const c = document.createElement('canvas');
		c.width = 2000;
		c.height = 2000;
		c.getContext('2d').drawImage(img, 0, 0, 2000, 2000);
		c.toBlob((blob) => addFile(blob, `aniphelia-${id}.png`), 'image/png');
	};

	/* Loading a garment. Designs stay where the new garment has the same area. */
	const status = $('.st__load');
	const loadGarment = async (areas = now.areas) => {
		const p = now.product;
		status.hidden = false;
		status.classList.remove('is-err');
		status.lastChild.textContent = 'Зареждаме дрехата…';
		let found;
		try {
			found = await viewer.load(DATA.models[p.garment], p.garment, DATA.garments[p.garment]);
		} catch {
			status.classList.add('is-err');
			status.lastChild.textContent = 'Дрехата не се зареди. Провери връзката и избери модела пак.';
			return;
		}
		if (!found || p !== now.product) return;
		known = found;
		const list = defs();
		const lost = Object.keys(areas).filter((id) => !list.some((d) => d.id === id));
		now.areas = {};
		for (const [id, a] of Object.entries(areas)) {
			// From a T-shirt to trousers: the front print goes on the leg.
			const to = lost.includes(id) ? list.find((d) => !areas[d.id] && !now.areas[d.id])?.id : id;
			if (to) { now.areas[to] = a; viewer.setArt(to, a.canvas); settle(to); }
		}
		if (!list.some((d) => d.id === now.area)) now.area = Object.keys(now.areas)[0] || list[0].id;
		viewer.setColor(colorHex());
		viewer.select(now.area);
		status.hidden = true;
		root.classList.add('is-ready');
		show();
		save();
	};
	const restore = async (areas) => {
		const out = {};
		let lost = 0;
		await Promise.all(Object.entries(areas || {}).map(async ([id, a]) => {
			try {
				const res = await fetch(`${ANI.rest}art/${a.token}`);
				if (!res.ok) throw new Error(res.status);
				const pic = await picture(await res.blob());
				out[id] = { ...a, ...pic, solid: isSolid(pic.canvas), state: 'ok', sent: Promise.resolve(true) };
			} catch { lost += 1; }
		}));
		if (lost) say($('[data-msg]'), 'Част от старите файлове вече ги няма. Качи ги пак.', true);
		return out;
	};

	/* Events */
	form.addEventListener('input', (e) => {
		const a = art();
		if (!a || !['w', 'rot'].includes(e.target.name)) return;
		let v = Number(e.target.value);
		if (e.target.name === 'rot') {
			for (const stop of [-180, -90, 0, 90, 180]) if (Math.abs(v - stop) < 4) v = stop;
			a.rot = v;
		} else a.w = v;
		settle(now.area);
		showFit();
	});
	form.addEventListener('change', (e) => {
		const { name, value, type } = e.target;
		say($('[data-msg]'), '');
		$$('.is-missing').forEach((o) => o.classList.remove('is-missing'));
		if (type === 'file') {
			const f = e.target.files[0];
			e.target.value = '';
			if (f) addFile(f, f.name);
			return;
		}
		if (name === 'product') {
			now.product = DATA.products.find((p) => p.id === Number(value));
			showWear();
			loadGarment();
		} else if (name === 'color') { now.color = value; showSizes(); showColor(); }
		else if (name === 'size') { now.size = value; $('.opt--size .opt__value').textContent = e.target.dataset.label; }
		showSum();
		save();
	});
	root.addEventListener('click', (e) => {
		const b = e.target.closest('button');
		if (!b) return;
		const d = b.dataset;
		if (d.tab) tab(d.tab);
		else if (d.view) viewer?.look({ yaw: Number(d.view) * rad, pitch: 0.06, zoom: 1, x: 0, y: 0 });
		else if (d.turn) viewer?.turn((Number(d.turn) * Math.PI) / 6);
		else if (d.zoom) viewer?.zoom(Number(d.zoom));
		else if (d.area) goArea(d.area);
		else if (d.sample) sample(d.sample);
		else if (d.nudge && art()) {
			const [x, y] = d.nudge.split(',').map(Number);
			art().x += x * 0.5;
			art().y += y * 0.5;
			settle(now.area);
			save();
		} else if (d.do === 'replace') $('.st__file input').click();
		else if (d.do === 'remove') { setArt(now.area, null); show(); save(); if (phone.matches) tab('art'); }
		else if (d.do === 'center' && art()) { Object.assign(art(), { x: 0, y: 0, rot: 0 }); settle(now.area); showFit(); save(); }
		else if (d.do === 'max' && art()) { art().w = 999; settle(now.area); showFit(); save(); }
	});

	/* Saving to the profile */
	$('[data-save]')?.addEventListener('click', async (e) => {
		const msg = $('[data-msg]');
		const button = e.currentTarget;
		const used = Object.entries(now.areas);
		say(msg, '');
		if (!used.length) { tab('art'); say(msg, 'Първо качи дизайн.', true); return; }
		if (DATA.save.login) { save(); location.href = DATA.save.login; return; }
		button.disabled = true;
		try {
			if (!(await Promise.all(used.map(([, a]) => a.sent))).every(Boolean)) throw new Error('upload');
			const areas = {};
			for (const [id, a] of used) areas[id] = { token: a.token, x: a.x, y: a.y, w: a.w, rot: a.rot, preview: viewer.snapshot(def(id).yaw * rad) };
			const body = new URLSearchParams({ nonce: DATA.save.nonce, design: JSON.stringify({ product: now.product.id, color: now.color, areas }) });
			const json = await (await fetch(`${ANI.ajax}ani_design_save`, { method: 'POST', body, credentials: 'same-origin' })).json();
			if (json.error) { say(msg, json.error, true); return; }
			button.textContent = json.text;
			setTimeout(() => { button.textContent = 'Запази дизайна в профила си'; }, 4000);
		} catch {
			say(msg, 'Дизайнът не се запази. Провери връзката и опитай пак.', true);
		} finally {
			button.disabled = false;
		}
	});

	/* A PNG can be dropped anywhere on the picture */
	const stage = $('.st__stage');
	const drop = $('.st__drop');
	stage.addEventListener('dragover', (e) => { e.preventDefault(); drop.hidden = false; });
	stage.addEventListener('dragleave', (e) => { if (!stage.contains(e.relatedTarget)) drop.hidden = true; });
	stage.addEventListener('drop', (e) => {
		e.preventDefault();
		drop.hidden = true;
		const f = e.dataTransfer.files[0];
		if (f && viewer) addFile(f, f.name);
	});

	form.addEventListener('submit', async (e) => {
		e.preventDefault();
		const msg = $('[data-msg]');
		const button = $('[type=submit]');
		if (button.classList.contains('is-busy')) return;
		const used = Object.entries(now.areas);
		if (!used.length) { tab('art'); say(msg, 'Първо качи дизайн.', true); return; }
		const bad = used.find(([, a]) => a.state === 'bad');
		if (bad) { goArea(bad[0]); tab('art'); say(msg, 'Един от файловете не е качен. Смени го или го махни.', true); return; }
		const small = used.find(([, a]) => dpi(a) < limits.low);
		if (small) { goArea(small[0]); tab('fit'); say(msg, 'Файлът е твърде малък за този размер. Намали дизайна.', true); return; }
		const v = variation();
		if (!v || (now.product.sizes.length && !now.size)) {
			tab('wear');
			const o = $('.opt--size');
			o.classList.add('is-missing');
			o.scrollIntoView({ block: 'center', behavior: 'smooth' });
			$('input:not(:disabled)', o)?.focus({ preventScroll: true });
			say(msg, 'Първо избери размер.', true);
			return;
		}
		say(msg, '');
		button.classList.add('is-busy');
		button.textContent = 'Добавяме…';
		let done = false;
		try {
			if (!(await Promise.all(used.map(([, a]) => a.sent))).every(Boolean)) throw new Error('upload');
			const areas = {};
			for (const [id, a] of used) {
				areas[id] = { token: a.token, x: a.x, y: a.y, w: a.w, rot: a.rot, preview: viewer.snapshot(def(id).yaw * rad) };
			}
			const json = await ANI.cartCall('ani_studio_add', { design: JSON.stringify({ variation: v.id, areas, replace: now.edit }) });
			if (json.error) { say(msg, json.error, true); return; }
			done = true;
			ANI.showAdded(now.edit ? '✓ Промените са запазени' : '✓ Добавено в количката');
			now.edit = '';
			history.replaceState(null, '', location.pathname);
		} catch {
			say(msg, 'Не успяхме да добавим дрехата. Провери връзката и опитай пак.', true);
		} finally {
			button.classList.remove('is-busy');
			showSum();
			if (done) {
				button.classList.add('is-done');
				setTimeout(() => button.classList.remove('is-done'), 1600);
			}
		}
	});

	/* Start */
	const accent = () => viewer?.setAccent(getComputedStyle(document.documentElement).getPropertyValue('--acc').trim());
	document.addEventListener('ani:theme', accent);
	const start = async () => {
		const query = new URLSearchParams(location.search);
		let from = saved();
		if (query.get('red') || query.get('dizain')) {
			try {
				const call = query.get('red') ? `ani_studio_item&key=${encodeURIComponent(query.get('red'))}` : `ani_design_get&id=${encodeURIComponent(query.get('dizain'))}`;
				const item = await (await fetch(ANI.ajax + call, { credentials: 'same-origin' })).json();
				if (item.error) say($('[data-msg]'), item.error, true);
				else {
					from = { product: item.product, color: item.attrs.pa_color, size: item.attrs.pa_size, areas: item.areas };
					now.edit = item.key;
				}
			} catch { /* the last draft opens instead */ }
		} else if (query.get('dreha')) from = { ...from, product: Number(query.get('dreha')), color: query.get('cvyat') || from?.color };
		now.product = DATA.products.find((p) => p.id === from?.product) || DATA.products[0];
		now.color = from?.color || '';
		now.size = from?.size || '';
		showWear();
		now.area = DATA.garments[now.product.garment][0].id;
		show();

		const events = {
			onMove(id, x, y) {
				const a = now.areas[id];
				a.x = Math.abs(x) < 0.45 ? 0 : x;
				a.y = y;
				settle(id);
			},
			onDrop() { showFit(); save(); },
			onPinch(by) { if (art()) { art().w *= by; settle(now.area); showFit(); } },
		};
		const restoring = restore(from?.areas);
		try {
			if (query.has('2d')) throw new Error('2d');
			viewer = (await import(DATA.viewer)).createViewer(canvas, events);
		} catch {
			viewer = (await import(DATA.flat)).createViewer(canvas, events);
			root.classList.add('is-flat');
		}
		accent();
		await loadGarment(await restoring);
		if (Object.keys(now.areas).length) goArea(Object.keys(now.areas)[0]);
		setTimeout(() => root.classList.add('is-calm'), 6000);
	};
	start();
})();
