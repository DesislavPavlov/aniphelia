/* 3D view of a garment with the shopper's art on it. Loaded only on the studio page.
   Models carry their sewing pattern as texture coordinates in centimetres, so a print has a real size. */
import * as T from './lib/three.js';

const FABRIC = /* glsl */`
	uniform sampler2D artMap; uniform mat3 artMat; uniform float artOn; uniform vec4 area; uniform float areaOn; uniform vec3 areaColor;
	varying vec2 vCm; varying vec4 vAux;
	float line(float d, float w) { float f = fwidth(d) + 1e-5; return 1. - smoothstep(w, w + f * 1.5, abs(d)); }
	float seamCm() { return vAux.y * 6.; }
	float hemCm() { return vAux.z * 6.; }
	float fade(float cm) { return 1. - smoothstep(.25, .6, fwidth(vCm.x) / cm + fwidth(vCm.y) / cm); }
	float isRib() { return step(.25, vAux.a) * step(vAux.a, .75); }
	// Height of the cloth in metres: rib, seams, stitches and knit.
	float cloth() {
		float h = isRib() * .0009 * sin(vCm.x * 6.2832 / .55) * fade(.55);
		h -= .0016 * (1. - smoothstep(0., .35, seamCm()));
		float st = abs(fract(vCm.x * 2.2 + vCm.y * 2.2) - .5);
		h -= (1. - isRib()) * .0005 * (line(hemCm() - 2., .06) + line(hemCm() - 1.6, .06)) * smoothstep(.1, .2, st) * fade(.45);
		h += .00022 * (sin(vCm.x * 6.2832 / .16) * sin(vCm.y * 6.2832 / .2 + 2. * sin(vCm.x * 19.6))) * fade(.16);
		return h;
	}`;

const loader = new T.GLTFLoader();
const ease = (t) => 1 - (1 - t) ** 3;

export function createViewer(canvas, { onMove, onDrop, onPinch } = {}) {
	const renderer = new T.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
	renderer.setClearColor(0, 0);
	renderer.shadowMap.enabled = true;
	renderer.shadowMap.type = T.PCFShadowMap;
	const scene = new T.Scene();
	const camera = new T.PerspectiveCamera(24, 1, 0.1, 20);
	const rig = new T.Group();
	scene.add(rig);

	// The lights turn with the camera, so every side is lit the same way.
	rig.add(new T.HemisphereLight(0xffffff, 0x6d7388, 1.15));
	const key = new T.DirectionalLight(0xfffaf2, 2.0);
	key.position.set(-2.1, 1.9, 1.5);
	key.castShadow = true;
	key.shadow.mapSize.set(1024, 1024);
	key.shadow.radius = 5;
	key.shadow.bias = -0.0012;
	key.shadow.normalBias = 0.012;
	Object.assign(key.shadow.camera, { left: -0.75, right: 0.75, top: 0.75, bottom: -0.75, near: 0.5, far: 6 });
	const fill = new T.DirectionalLight(0xdfe6ff, 0.55);
	fill.position.set(2.4, 0.4, 1.6);
	const rimL = new T.DirectionalLight(0xffffff, 1.7);
	rimL.position.set(-2.2, 1.2, -2);
	const rimR = new T.DirectionalLight(0xffffff, 1.4);
	rimR.position.set(2.4, 0.9, -1.8);
	rig.add(key, fill, rimL, rimR);

	const blank = new T.Texture();
	const color = new T.Color('#e9e7f2');
	const accent = new T.Color('#b8ff2e');
	const cam = { yaw: 0, pitch: 0.06, zoom: 1, x: 0, y: 0 };
	const goal = { ...cam };
	const regions = {};
	let model = null;
	let size = new T.Vector3(1, 1, 1);
	let active = null;
	let areaOn = true;
	let frame = 0;
	let tween = null;
	let dead = false;
	let loadId = 0;

	const makeMaterial = () => {
		const uniforms = {
			artMap: { value: blank }, artMat: { value: new T.Matrix3() }, artOn: { value: 0 },
			area: { value: new T.Vector4() }, areaOn: { value: 0 }, areaColor: { value: accent },
		};
		const m = new T.MeshStandardMaterial({ side: T.DoubleSide, roughness: 0.94, metalness: 0 });
		m.color = color;
		m.shadowSide = T.DoubleSide;
		m.userData.u = uniforms;
		m.onBeforeCompile = (s) => {
			Object.assign(s.uniforms, uniforms);
			s.vertexShader = s.vertexShader
				.replace('#include <common>', '#include <common>\nattribute vec4 aux; varying vec2 vCm; varying vec4 vAux;')
				.replace('#include <begin_vertex>', '#include <begin_vertex>\nvCm = uv; vAux = aux;');
			s.fragmentShader = s.fragmentShader
				.replace('#include <common>', `#include <common>\n${FABRIC}`)
				.replace('#include <map_fragment>', /* glsl */`
					float inkA = 0.;
					diffuseColor.rgb *= 1. + .05 * step(.75, vAux.a);
					diffuseColor.rgb *= 1. - .3 * (1. - smoothstep(.02, .2, seamCm()));
					diffuseColor.rgb *= 1. - isRib() * .1 * fade(.55) * (.5 - .5 * sin(vCm.x * 6.2832 / .55));
					if (gl_FrontFacing) {
						vec2 q = (artMat * vec3(vCm, 1.)).xy;
						vec2 e = smoothstep(vec2(0.), fwidth(q) + 1e-6, q) * smoothstep(vec2(0.), fwidth(q) + 1e-6, 1. - q);
						// The picture is stored with its transparency multiplied in, which keeps edges clean. Undo that before the colour maths.
						vec4 ink = texture2D(artMap, q);
						vec3 rgb = ink.rgb / max(ink.a, .002);
						rgb = mix(rgb / 12.92, pow((rgb + .055) / 1.055, vec3(2.4)), step(.04045, rgb));
						inkA = ink.a * e.x * e.y * artOn;
						diffuseColor.rgb = mix(diffuseColor.rgb, rgb, inkA);
						vec2 d = abs(vCm - area.xy) - area.zw * .5;
						float edge = max(d.x, d.y);
						float along = d.x > d.y ? vCm.y : vCm.x;
						float dash = smoothstep(.35, .45, abs(fract(along / 1.8) - .5) * 2.);
						diffuseColor.rgb = mix(diffuseColor.rgb, areaColor, areaOn * line(edge, .09) * dash);
					} else {
						diffuseColor.rgb *= .5;
					}
					diffuseColor.rgb *= mix(.3, 1., pow(vAux.x, 1.4));`)
				.replace('#include <roughnessmap_fragment>', '#include <roughnessmap_fragment>\nroughnessFactor = mix(roughnessFactor, .72, inkA);')
				.replace('#include <normal_fragment_maps>', /* glsl */`#include <normal_fragment_maps>
					{
						vec3 sx = dFdx(-vViewPosition), sy = dFdy(-vViewPosition);
						vec3 r1 = cross(sy, normal), r2 = cross(normal, sx);
						float det = dot(sx, r1);
						float hh = cloth() * (1. - .6 * inkA);
						vec3 g = sign(det) * (dFdx(hh) * r1 + dFdy(hh) * r2);
						normal = normalize(abs(det) * normal - g * (gl_FrontFacing ? 1. : 0.));
					}`)
				.replace('#include <opaque_fragment>', /* glsl */`
					// Soft light on the fibres at the edges, stronger on dark cloth.
					outgoingLight += (1. - inkA) * .05 * vAux.x * pow(1. - saturate(dot(normal, normalize(vViewPosition))), 3.);
					#include <opaque_fragment>`);
		};
		m.customProgramCacheKey = () => 'ani-cloth';
		return m;
	};

	const drop = (object) => object?.traverse((o) => { o.geometry?.dispose(); o.material?.dispose(); });

	/* Camera */
	const fit = () => {
		const half = Math.tan((camera.fov * Math.PI) / 360);
		// Arms may leave the picture a little on a narrow phone: the print matters more.
		const w = Math.min(size.x, Math.max(size.x * 0.84, 0.72));
		return Math.max((size.y * 1.1) / (2 * half), (w * 1.06) / (2 * half * camera.aspect)) + size.z / 2;
	};
	const placeCamera = () => {
		const d = fit() / cam.zoom;
		const cp = Math.cos(cam.pitch);
		const t = new T.Vector3(cam.x, cam.y, 0);
		camera.position.set(Math.sin(cam.yaw) * cp * d, Math.sin(cam.pitch) * d, Math.cos(cam.yaw) * cp * d).add(t);
		camera.lookAt(t);
		rig.quaternion.copy(camera.quaternion);
	};
	const draw = () => {
		frame = 0;
		if (dead) return;
		let more = false;
		if (tween) {
			const t = Math.min(1, (performance.now() - tween.start) / tween.ms);
			for (const k in goal) cam[k] = tween.from[k] + (goal[k] - tween.from[k]) * ease(t);
			if (t < 1) more = true; else tween = null;
		}
		placeCamera();
		renderer.render(scene, camera);
		if (more) ask();
	};
	const ask = () => { if (!frame && !dead) frame = requestAnimationFrame(draw); };
	const go = (to, ms = 520) => {
		Object.assign(goal, to);
		// Turn the short way round.
		goal.yaw = cam.yaw + Math.atan2(Math.sin(goal.yaw - cam.yaw), Math.cos(goal.yaw - cam.yaw));
		if (ms && !matchMedia('(prefers-reduced-motion:reduce)').matches) tween = { from: { ...cam }, start: performance.now(), ms };
		else { tween = null; Object.assign(cam, goal); }
		ask();
	};
	const zoomTo = (z, ms = 0) => {
		const zoom = Math.min(3.2, Math.max(0.8, z));
		const pan = zoom <= 1 ? { x: 0, y: 0 } : {};
		go({ zoom, ...pan }, ms);
	};

	/* Art */
	const update = (id) => {
		const r = regions[id];
		if (!r) return;
		const u = r.uniforms;
		u.artOn.value = r.texture && r.place ? 1 : 0;
		u.areaOn.value = areaOn && active === id ? 1 : 0;
		if (r.texture && r.place) {
			const { x, y, w, h, rot } = r.place;
			const a = (rot * Math.PI) / 180;
			const c = Math.cos(a);
			const s = Math.sin(a);
			const cx = r.def.x + x;
			const cy = r.def.y + y;
			// Pattern centimetres to picture 0..1, turning clockwise.
			u.artMat.value.set(
				c / w, -s / w, 0.5 - (c * cx - s * cy) / w,
				s / h, c / h, 0.5 - (s * cx + c * cy) / h,
				0, 0, 1,
			);
		}
		ask();
	};

	const ray = new T.Raycaster();
	const hit = (e) => {
		if (!model) return null;
		const b = canvas.getBoundingClientRect();
		ray.setFromCamera(new T.Vector2(((e.clientX - b.left) / b.width) * 2 - 1, 1 - ((e.clientY - b.top) / b.height) * 2), camera);
		const h = ray.intersectObjects(model.children, false).find((i) => !i.object.name.startsWith('cord'));
		if (!h) return null;
		const r = regions[active];
		return r && r.def.panel === h.object.name && h.face.normal.dot(ray.ray.direction) < 0 ? { x: h.uv.x - r.def.x, y: h.uv.y - r.def.y } : null;
	};
	const onArt = (e) => {
		const r = regions[active];
		const p = r?.texture && r.place && hit(e);
		if (!p) return null;
		const a = (r.place.rot * Math.PI) / 180;
		const dx = p.x - r.place.x;
		const dy = p.y - r.place.y;
		const u = Math.cos(a) * dx - Math.sin(a) * dy;
		const v = Math.sin(a) * dx + Math.cos(a) * dy;
		return Math.abs(u) <= r.place.w / 2 + 0.8 && Math.abs(v) <= r.place.h / 2 + 0.8 ? { dx, dy } : null;
	};

	/* Fingers and mouse: on the art they move it, elsewhere they turn the garment, two fingers zoom. */
	const pointers = new Map();
	let mode = null;
	let grab = null;
	let pinch = 0;
	let speed = 0;
	const spread = () => { const [a, b] = [...pointers.values()]; return Math.hypot(a.x - b.x, a.y - b.y); };
	const down = (e) => {
		if (e.button) return;
		pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
		canvas.setPointerCapture(e.pointerId);
		if (pointers.size === 2) {
			pinch = spread();
			mode = onPinch && mode === 'art' ? 'scale' : 'zoom';
			return;
		}
		grab = onArt(e);
		mode = grab ? 'art' : 'turn';
		speed = 0;
		canvas.classList.add('is-grabbing');
	};
	const move = (e) => {
		const p = pointers.get(e.pointerId);
		if (!p) {
			if (e.pointerType === 'mouse') canvas.classList.toggle('is-art', !!onArt(e));
			return;
		}
		const dx = e.clientX - p.x;
		const dy = e.clientY - p.y;
		p.x = e.clientX;
		p.y = e.clientY;
		if (pointers.size > 1) {
			const s = spread();
			if (pinch && s) { if (mode === 'scale') onPinch(s / pinch); else zoomTo(cam.zoom * (s / pinch)); }
			pinch = s;
		} else if (mode === 'art') {
			const at = hit(e);
			if (at) onMove?.(active, at.x - grab.dx, at.y - grab.dy);
		} else if (mode === 'turn') {
			tween = null;
			speed = dx * 0.008;
			cam.yaw -= speed;
			cam.pitch = Math.min(0.75, Math.max(-0.35, cam.pitch + (e.pointerType === 'mouse' ? dy * 0.005 : 0)));
			Object.assign(goal, cam);
			ask();
		}
	};
	const up = (e) => {
		if (!pointers.delete(e.pointerId)) return;
		if (mode === 'turn' && Math.abs(speed) > 0.02) go({ yaw: cam.yaw - Math.max(-0.5, Math.min(0.5, speed * 7)) }, 600);
		if (mode === 'art' || mode === 'scale') onDrop?.(active);
		mode = pointers.size ? 'turn' : null;
		pinch = 0;
		if (!pointers.size) canvas.classList.remove('is-grabbing');
	};
	// The page still scrolls when a finger moves up or down beside the art.
	const touch = (e) => { if (e.touches.length > 1 || onArt(e.touches[0])) e.preventDefault(); };
	const wheel = (e) => {
		if (!e.ctrlKey && !e.metaKey) return;
		e.preventDefault();
		zoomTo(cam.zoom * Math.exp(-e.deltaY * 0.01));
	};
	const keys = (e) => {
		const step = { ArrowLeft: [0.26, 0], ArrowRight: [-0.26, 0], ArrowUp: [0, 0.12], ArrowDown: [0, -0.12] }[e.key];
		if (!step) return;
		e.preventDefault();
		go({ yaw: goal.yaw + step[0], pitch: Math.min(0.75, Math.max(-0.35, goal.pitch + step[1])) }, 260);
	};
	canvas.addEventListener('pointerdown', down);
	canvas.addEventListener('pointermove', move);
	canvas.addEventListener('pointerup', up);
	canvas.addEventListener('pointercancel', up);
	canvas.addEventListener('touchstart', touch, { passive: false });
	canvas.addEventListener('wheel', wheel, { passive: false });
	canvas.addEventListener('keydown', keys);

	const resize = () => {
		const w = canvas.clientWidth;
		const h = canvas.clientHeight;
		if (!w || !h) return;
		renderer.setPixelRatio(Math.min(2, devicePixelRatio || 1));
		renderer.setSize(w, h, false);
		camera.aspect = w / h;
		camera.updateProjectionMatrix();
		if (frame) cancelAnimationFrame(frame);
		draw();
	};
	const watch = new ResizeObserver(resize);
	watch.observe(canvas);

	return {
		/** Loads a garment and returns its print areas. */
		async load(url) {
			const mine = ++loadId;
			const gltf = await loader.loadAsync(url);
			if (mine !== loadId || dead) { drop(gltf.scene); return null; }
			drop(model);
			if (model) scene.remove(model);
			for (const r of Object.values(regions)) r.texture?.dispose();
			Object.keys(regions).forEach((k) => delete regions[k]);
			model = new T.Group();
			const plain = makeMaterial();
			const defs = gltf.scene.userData.regions || {};
			const hi = new T.Vector3(-9, -9, -9);
			const lo = new T.Vector3(9, 9, 9);
			for (const mesh of [...gltf.scene.children]) {
				if (!mesh.isMesh) continue;
				mesh.material.dispose();
				const g = mesh.geometry;
				g.setAttribute('aux', g.attributes.color);
				g.deleteAttribute('color');
				g.computeBoundingBox();
				hi.max(g.boundingBox.max);
				lo.min(g.boundingBox.min);
				const id = Object.keys(defs).find((k) => defs[k].panel === mesh.name);
				mesh.material = id ? makeMaterial() : plain;
				mesh.castShadow = true;
				mesh.receiveShadow = true;
				if (id) {
					regions[id] = { def: defs[id], uniforms: mesh.material.userData.u, texture: null, place: null };
					regions[id].uniforms.area.value.set(defs[id].x, defs[id].y, defs[id].w, defs[id].h);
				}
				model.add(mesh);
			}
			size = hi.sub(lo);
			scene.add(model);
			go({ yaw: 0, pitch: 0.06, zoom: 1, x: 0, y: 0 }, 0);
			cam.yaw = -0.7;
			go({ yaw: 0 }, 900);
			return defs;
		},
		/** Art as a canvas or bitmap, or null to take it off. */
		setArt(id, image) {
			const r = regions[id];
			if (!r) return;
			r.texture?.dispose();
			r.texture = null;
			if (image) {
				const t = new T.CanvasTexture(image);
				t.premultiplyAlpha = true;
				t.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
				r.texture = t;
				r.uniforms.artMap.value = t;
			} else r.uniforms.artMap.value = blank;
			update(id);
		},
		place(id, place) { if (regions[id]) { regions[id].place = place; update(id); } },
		select(id) { active = id; Object.keys(regions).forEach(update); },
		showArea(on) { areaOn = on; Object.keys(regions).forEach(update); },
		setColor(hex) { color.set(hex); ask(); },
		setAccent(hex) { accent.set(hex); ask(); },
		look: go,
		turn: (by) => go({ yaw: goal.yaw + by }, 350),
		zoom: (by) => zoomTo(goal.zoom * by, 250),
		/** Picture of the garment for the cart, seen from the given side. */
		snapshot(yaw, w = 480, h = 580) {
			const was = { ...cam };
			const area = areaOn;
			const ratio = renderer.getPixelRatio();
			const v = renderer.getSize(new T.Vector2());
			areaOn = false;
			Object.keys(regions).forEach(update);
			Object.assign(cam, { yaw, pitch: 0.04, zoom: 1, x: 0, y: 0 });
			renderer.setPixelRatio(1);
			renderer.setSize(w, h, false);
			camera.aspect = w / h;
			camera.updateProjectionMatrix();
			placeCamera();
			renderer.render(scene, camera);
			const url = canvas.toDataURL('image/webp', 0.86);
			Object.assign(cam, was);
			areaOn = area;
			Object.keys(regions).forEach(update);
			renderer.setPixelRatio(ratio);
			renderer.setSize(v.x, v.y, false);
			camera.aspect = v.x / v.y;
			camera.updateProjectionMatrix();
			draw();
			return url;
		},
		dispose() {
			dead = true;
			watch.disconnect();
			drop(model);
			renderer.dispose();
		},
	};
}
