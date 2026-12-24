/* Header, windows, cart, favourites, search and buy box. No libraries. */
(() => {
	const $ = (s, el = document) => el.querySelector(s);
	const $$ = (s, el = document) => [...el.querySelectorAll(s)];
	const store = {
		get(key, or) { try { return JSON.parse(localStorage.getItem(key)) ?? or; } catch { return or; } },
		set(key, value) { try { localStorage.setItem(key, value); } catch { /* private mode */ } },
	};
	const root = document.documentElement;

	/* Colour theme */
	const showTheme = () => $$('[data-set-theme]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.setTheme === root.dataset.theme));
	showTheme();

	/* Invitation from a friend, kept for 30 days until the visitor makes a profile */
	const invite = new URLSearchParams(location.search).get('pokana');
	if (/^[a-z0-9]{8}$/.test(invite || '')) document.cookie = `ani_pokana=${invite};path=/;max-age=2592000;samesite=lax${location.protocol === 'https:' ? ';secure' : ''}`;

	/* Windows */
	const open = (id) => {
		const d = document.getElementById(id);
		if (d && !d.open) {
			d.showModal();
			document.dispatchEvent(new CustomEvent('ani:open', { detail: id }));
		}
		return d;
	};
	$$('dialog').forEach((d) => d.addEventListener('click', (e) => {
		// A click on the dimmed area hits the dialog element itself.
		if (e.target === d) d.close();
	}));

	/* Mega menu: hover, click and keyboard */
	const mega = $('#mega');
	const shopItem = $('[data-mega]');
	if (mega && shopItem) {
		const button = $('button', shopItem);
		let timer;
		const set = (on) => {
			clearTimeout(timer);
			mega.classList.toggle('is-open', on);
			button.setAttribute('aria-expanded', on);
		};
		const soon = (on, ms) => { clearTimeout(timer); timer = setTimeout(set, ms, on); };
		for (const el of [shopItem, mega]) {
			el.addEventListener('pointerenter', (e) => e.pointerType === 'mouse' && soon(true, 90));
			el.addEventListener('pointerleave', (e) => e.pointerType === 'mouse' && soon(false, 220));
		}
		button.addEventListener('click', () => set(!mega.classList.contains('is-open')));
		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && mega.classList.contains('is-open')) { set(false); button.focus(); }
		});
		document.addEventListener('click', (e) => { if (!e.target.closest('#head')) set(false); });
		$('#head').addEventListener('focusout', (e) => { if (e.relatedTarget && !e.relatedTarget.closest('#mega, [data-mega]')) set(false); });
	}

	/* Mobile menu levels */
	const goLevel = (name) => {
		$$('.level').forEach((l) => {
			const on = l.dataset.level === name;
			l.classList.toggle('is-on', on);
			l.inert = !on;
		});
		$(`.level[data-level=${name}] button, .level[data-level=${name}] a`)?.focus({ preventScroll: true });
	};

	/* Cart */
	const cart = $('#cart');
	const showCount = (bump) => {
		const n = Number($('#cart-body')?.dataset.count || 0);
		$$('[data-cart-count]').forEach((el) => {
			el.textContent = n;
			el.hidden = !n;
			el.parentElement.setAttribute('aria-label', n ? `Количка, ${n} бр.` : 'Количка');
			if (bump) {
				el.parentElement.classList.remove('is-bump');
				void el.offsetWidth;
				el.parentElement.classList.add('is-bump');
			}
		});
	};
	const say = (text, isError) => {
		const el = $('.drawer__msg', cart);
		el.hidden = !text;
		el.textContent = text || '';
		el.classList.toggle('is-err', !!isError);
	};
	const cartCall = async (action, data = {}) => {
		const res = await fetch(ANI.ajax + action, { method: 'POST', body: new URLSearchParams(data), credentials: 'same-origin' });
		if (!res.ok) throw new Error(res.status);
		const json = await res.json();
		if (json.fragments?.['#cart-body']) $('#cart-body').outerHTML = json.fragments['#cart-body'];
		return json;
	};
	showCount();
	// Pages can come from a cache, so ask for the real cart when the visitor has one.
	if (cart && /woocommerce_items_in_cart=[1-9]/.test(document.cookie) && !Number($('#cart-body').dataset.count)) {
		cartCall('get_refreshed_fragments').then(() => showCount()).catch(() => {});
	}

	/* Favourites */
	let favs = store.get('ani-favs', []);
	const showFavs = (el = document) => {
		$$('[data-fav]', el).forEach((b) => b.setAttribute('aria-pressed', favs.includes(Number(b.dataset.fav))));
		$$('[data-fav-count]').forEach((b) => { b.textContent = favs.length; b.hidden = !favs.length; });
	};
	showFavs();
	const favGrid = $('#favs');
	if (favGrid) {
		const empty = () => { $('#favs-empty').hidden = favGrid.children.length > 0; };
		if (favs.length) {
			fetch(`${ANI.rest}cards?ids=${favs.join(',')}`).then((r) => r.json()).then(({ html }) => {
				favGrid.innerHTML = html;
				showFavs(favGrid);
				empty();
			}).catch(() => { favGrid.textContent = 'Нещо се обърка. Презареди страницата.'; });
		} else empty();
		favGrid.addEventListener('click', (e) => {
			if (e.target.closest('[data-fav]')) { e.target.closest('.pcard').remove(); empty(); }
		});
	}

	/* Buy box: used on the product page and in the quick window */
	const setupBuybox = (form) => {
		const variations = JSON.parse(form.dataset.variations || '[]');
		const scope = form.closest('.quick, .product') || form;
		const msg = $('.buybox__msg', form);
		const chosen = () => Object.fromEntries($$('.opt', form).map((o) => [o.dataset.attr, $(':checked', o)?.value || '']));
		const fits = (v, pick) => Object.entries(pick).every(([k, x]) => !x || !v.attrs[k] || v.attrs[k] === x);
		const tell = (text, isError) => { msg.hidden = !text; msg.textContent = text || ''; msg.classList.toggle('is-err', !!isError); };
		form.noValidate = true;

		const update = () => {
			const pick = chosen();
			$$('.opt', form).forEach((opt) => {
				const attr = opt.dataset.attr;
				$$('input', opt).forEach((input) => {
					// Colours always stay open: choosing one shows which sizes it has.
					if (opt.classList.contains('opt--color')) return;
					input.disabled = !variations.some((v) => v.stock && fits(v, { ...pick, [attr]: input.value }));
					if (input.disabled) input.checked = false;
				});
				$('.opt__value', opt).textContent = $(':checked', opt)?.dataset.label || 'избери';
			});
			const now = chosen();
			const match = Object.values(now).every(Boolean) ? variations.find((v) => fits(v, now)) : null;
			form.elements.variation_id.value = match ? match.id : '';
			tell(match?.left ? (match.left === 1 ? 'Последна бройка' : `Остават само ${match.left} бр.`) : '');
			if (match?.price) $$('[data-price]', scope.classList.contains('quick') ? scope : document.body).forEach((p) => { if (!p.closest('.pcard')) p.innerHTML = match.price; });
			form.dispatchEvent(new CustomEvent('ani:pick', { bubbles: true, detail: { match, first: variations.find((v) => fits(v, { pa_color: now.pa_color || '' })), swatch: $('.opt--color :checked', form)?.closest('.pick') } }));
		};
		form.addEventListener('change', () => { $$('.is-missing', form).forEach((o) => o.classList.remove('is-missing')); update(); });
		if (variations.length) update();

		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			const missing = $$('.opt', form).find((o) => !$(':checked', o));
			if (missing) {
				missing.classList.remove('is-missing');
				void missing.offsetWidth;
				missing.classList.add('is-missing');
				tell(`Първо избери ${$('legend', missing).firstChild.textContent.replace(':', '').trim().toLowerCase()}.`, true);
				missing.scrollIntoView({ block: 'center', behavior: 'smooth' });
				$('input:not(:disabled)', missing)?.focus({ preventScroll: true });
				return;
			}
			const button = $('[type=submit]', form);
			if (button.classList.contains('is-busy')) return;
			const label = button.textContent;
			button.classList.add('is-busy');
			try {
				const json = await cartCall('add_to_cart', { product_id: form.elements.variation_id.value || form.dataset.id, quantity: 1 });
				if (json.error) {
					tell('Няма повече бройки от този размер.', true);
					return;
				}
				button.textContent = '✓ Добавено';
				button.classList.add('is-done');
				setTimeout(() => { button.textContent = label; button.classList.remove('is-done'); }, 1600);
				form.closest('dialog')?.close();
				open('cart');
				say('✓ Добавено в количката');
				showCount(true);
			} catch {
				tell('Не успяхме да добавим дрехата. Провери връзката и опитай пак.', true);
			} finally {
				button.classList.remove('is-busy');
			}
		});
	};
	$$('[data-buybox]').forEach(setupBuybox);

	const quick = async (id) => {
		const d = open('quick');
		const body = $('.modal__body', d);
		body.innerHTML = '<p class="muted" role="status">Зареждаме…</p>';
		try {
			const res = await fetch(`${ANI.rest}quick/${id}`);
			if (!res.ok) throw new Error(res.status);
			body.innerHTML = (await res.json()).html;
			showFavs(body);
			setupBuybox($('[data-buybox]', body));
		} catch {
			body.innerHTML = '<p>Нещо се обърка. Затвори прозореца и опитай пак.</p>';
		}
	};

	/* One click handler for the whole page, so content added later works too */
	document.addEventListener('click', async (e) => {
		const t = e.target.closest('[data-open],[data-close],[data-go],[data-set-theme],[data-fav],[data-quick],[data-step],[data-size-guide]');
		if (!t || e.metaKey || e.ctrlKey) return;
		const d = t.dataset;
		if (d.open) {
			if (d.open === 'cart' && (!cart || document.body.matches('.woocommerce-cart'))) return;
			e.preventDefault();
			if (d.open === 'cart') say('');
			if (d.open === 'menu') goLevel('main');
			open(d.open);
		} else if ('close' in d) {
			t.closest('dialog').close();
		} else if (d.go) {
			goLevel(d.go);
		} else if (d.setTheme) {
			root.dataset.theme = d.setTheme;
			// Read before first paint in the page head, so it is stored as plain text.
			store.set('ani-theme', d.setTheme);
			$('meta[name=theme-color]').content = d.bg;
			showTheme();
			document.dispatchEvent(new Event('ani:theme'));
		} else if (d.fav) {
			const id = Number(d.fav);
			favs = favs.includes(id) ? favs.filter((x) => x !== id) : [id, ...favs];
			store.set('ani-favs', JSON.stringify(favs));
			showFavs();
		} else if (d.quick) {
			quick(d.quick);
		} else if ('sizeGuide' in d) {
			e.preventDefault();
			open('size-guide');
		} else if (d.step) {
			const line = t.closest('.line');
			const qty = d.step === '0' ? 0 : Number(line.dataset.qty) + Number(d.step);
			$('#cart-body').classList.add('is-loading');
			say('');
			try {
				await cartCall('ani_cart_qty', { key: line.dataset.key, qty });
				showCount();
				($('.stepper button', cart) || $('[data-close]', cart)).focus();
				if (document.body.matches('.woocommerce-checkout')) location.reload();
			} catch {
				$('#cart-body').classList.remove('is-loading');
				say('Не успяхме да променим количката. Опитай пак.', true);
			}
		}
	});

	/* Live search */
	const input = $('#q');
	if (input) {
		const out = $('.search__out');
		let timer;
		let request;
		input.addEventListener('input', () => {
			clearTimeout(timer);
			request?.abort();
			const q = input.value.trim();
			if (q.length < 2) { out.replaceChildren(); return; }
			timer = setTimeout(async () => {
				request = new AbortController();
				try {
					const res = await fetch(`${ANI.rest}search?q=${encodeURIComponent(q)}`, { signal: request.signal });
					const { total, items } = await res.json();
					if (!total) {
						const p = document.createElement('p');
						p.textContent = `Няма резултати за „${q}“. Опитай с аниме или вид дреха.`;
						out.replaceChildren(p);
						return;
					}
					const ul = document.createElement('ul');
					for (const item of items) {
						const li = document.createElement('li');
						// Picture and price are HTML made by the shop. The name is set as text.
						li.innerHTML = `<a><span class="search__img">${item.image}</span><span><b></b>${item.price}</span></a>`;
						$('a', li).href = item.url;
						$('b', li).textContent = item.name;
						ul.append(li);
					}
					const more = document.createElement('a');
					more.className = 'more';
					more.href = `/?${new URLSearchParams({ s: q, post_type: 'product' })}`;
					more.textContent = `Виж всички (${total})`;
					out.replaceChildren(ul, ...(total > items.length ? [more] : []));
				} catch (err) {
					if (err.name !== 'AbortError') out.textContent = 'Търсенето не се получи. Натисни Enter, за да опиташ пак.';
				}
			}, 180);
		});
	}

	/* Cart page: plus and minus next to the number, saved by themselves */
	const steppers = () => $$('.woocommerce-cart-form .quantity:not(.is-ready)').forEach((box) => {
		const field = $('.qty', box);
		if (!field || field.type === 'hidden') return;
		box.classList.add('is-ready');
		for (const [sign, step, name] of [['−', -1, 'Намали'], ['+', 1, 'Увеличи']]) {
			const b = document.createElement('button');
			b.type = 'button';
			b.textContent = sign;
			b.setAttribute('aria-label', name);
			b.addEventListener('click', () => {
				const max = Number(field.max) || Infinity;
				field.value = Math.min(max, Math.max(Number(field.min) || 0, Number(field.value) + step));
				field.dispatchEvent(new Event('change', { bubbles: true }));
			});
			if (step < 0) box.prepend(b); else box.append(b);
		}
	});
	if (document.body.matches('.woocommerce-cart')) {
		let timer;
		steppers();
		new MutationObserver(steppers).observe($('#main'), { childList: true, subtree: true });
		document.addEventListener('change', (e) => {
			if (!e.target.matches('.woocommerce-cart-form .qty')) return;
			clearTimeout(timer);
			timer = setTimeout(() => {
				const b = $('.woocommerce-cart-form [name=update_cart]');
				b.disabled = false;
				b.click();
			}, 500);
		});
		window.jQuery?.(document.body).on('updated_wc_div wc_cart_emptied', () => cartCall('get_refreshed_fragments').then(() => showCount()).catch(() => {}));
	}

	// The order summary starts closed on a phone, so the form comes first.
	const summary = $('.co__summary');
	if (summary && matchMedia('(max-width: 999px)').matches) summary.open = false;

	/* Sections fade in once */
	const watch = new IntersectionObserver((entries) => entries.forEach((en) => {
		if (en.isIntersecting) { en.target.classList.add('is-in'); watch.unobserve(en.target); }
	}), { rootMargin: '0px 0px -8% 0px' });
	$$('[data-reveal]').forEach((el) => watch.observe(el));

	window.ANI.showFavs = showFavs;
	// For the design studio.
	window.ANI.cartCall = cartCall;
	window.ANI.showAdded = (text) => { open('cart'); say(text); showCount(true); };
})();
