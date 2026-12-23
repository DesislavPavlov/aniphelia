/* Flat view of a garment, for browsers without 3D. Same methods as studio-3d.js, same measures in cm. */
const NS = 'http://www.w3.org/2000/svg';
// Middle of each area in the drawing (400 × 440), units per cm and side.
const SPOTS = {
	tee: { front: [200, 205, 3.9], back: [200, 200, 3.9, 1] },
	long: { front: [200, 205, 3.9], back: [200, 200, 3.9, 1] },
	hoodie: { front: [200, 220, 4], back: [200, 232, 4, 1] },
	pants: { legL: [262, 230, 3.8], legR: [138, 230, 3.8] },
};

export function createViewer(canvas, { onMove, onDrop } = {}) {
	const svg = document.createElementNS(NS, 'svg');
	svg.setAttribute('viewBox', '0 0 400 440');
	svg.setAttribute('class', 'st__flat');
	canvas.after(svg);
	canvas.hidden = true;
	const add = (tag, attrs, to = svg) => {
		const el = document.createElementNS(NS, tag);
		for (const k in attrs) el.setAttribute(k, attrs[k]);
		to.append(el);
		return el;
	};
	const cloth = add('use', {});
	const cover = add('path', { fill: 'var(--g)', d: 'M104 236H296L298 384H102ZM170 116H232V182H170Z' });
	const layers = {};
	let kind = 'tee';
	let active = null;
	let areaOn = true;
	let drag = null;

	const draw = () => {
		const back = !!SPOTS[kind][active]?.[3];
		cover.style.display = back && kind === 'hoodie' ? '' : 'none';
		for (const id in layers) {
			const { g, box, img, def, place, art } = layers[id];
			const [cx, cy, k, isBack] = SPOTS[kind][id];
			g.style.display = !!isBack === back ? '' : 'none';
			for (const [a, v] of Object.entries({ x: cx - (def.w * k) / 2, y: cy - (def.h * k) / 2, width: def.w * k, height: def.h * k })) box.setAttribute(a, v);
			box.style.display = areaOn && active === id ? '' : 'none';
			img.style.display = art && place ? '' : 'none';
			if (art && place) {
				for (const [a, v] of Object.entries({ x: (-place.w * k) / 2, y: (-place.h * k) / 2, width: place.w * k, height: place.h * k })) img.setAttribute(a, v);
				img.setAttribute('transform', `translate(${cx + place.x * k} ${cy - place.y * k}) rotate(${place.rot})`);
			}
		}
	};
	const point = (e) => new DOMPoint(e.clientX, e.clientY).matrixTransform(svg.getScreenCTM().inverse());
	svg.addEventListener('pointerdown', (e) => {
		const l = layers[active];
		if (!l?.place || e.target !== l.img) return;
		const p = point(e);
		drag = { x: p.x, y: p.y, px: l.place.x, py: l.place.y };
		svg.setPointerCapture(e.pointerId);
	});
	svg.addEventListener('pointermove', (e) => {
		if (!drag) return;
		const p = point(e);
		const k = SPOTS[kind][active][2];
		onMove?.(active, drag.px + (p.x - drag.x) / k, drag.py - (p.y - drag.y) / k);
	});
	const stop = () => { if (drag) { drag = null; onDrop?.(active); } };
	svg.addEventListener('pointerup', stop);
	svg.addEventListener('pointercancel', stop);

	return {
		flat: true,
		async load(url, garment, areas) {
			kind = garment;
			cloth.setAttribute('href', `#g-${garment}`);
			for (const id in layers) { layers[id].g.remove(); delete layers[id]; }
			for (const def of areas) {
				if (!SPOTS[kind][def.id]) continue;
				const g = add('g', {});
				layers[def.id] = { g, def, art: false, place: null, img: add('image', { preserveAspectRatio: 'none' }, g), box: add('rect', { class: 'st__flatbox' }, g) };
			}
			draw();
			return Object.fromEntries(Object.keys(layers).map((id) => [id, true]));
		},
		setArt(id, image) {
			const l = layers[id];
			if (!l) return;
			l.art = !!image;
			if (image) l.img.setAttribute('href', image.toDataURL('image/png'));
			draw();
		},
		place(id, place) { if (layers[id]) { layers[id].place = place; draw(); } },
		select(id) { active = id; draw(); },
		showArea(on) { areaOn = on; draw(); },
		setColor(hex) {
			const light = parseInt(hex.slice(1, 3), 16) * 0.299 + parseInt(hex.slice(3, 5), 16) * 0.587 + parseInt(hex.slice(5, 7), 16) * 0.114 > 150;
			svg.style.setProperty('--g', hex);
			svg.style.setProperty('--rim', light ? '#9c98ad' : '#596177');
			svg.style.setProperty('--i1', light ? '#8a93a6' : '#b9c1d0');
		},
		setAccent() {},
		look() {},
		turn() {},
		zoom() {},
		snapshot: () => null,
	};
}
