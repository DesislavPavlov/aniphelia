/* Filters without a page load. The address always holds the state, so Back, reload and sharing work. */
(() => {
	const $ = (s, el = document) => el.querySelector(s);
	const form = $('#filters');
	const sheet = $('#filter-sheet');
	const side = $('.shop__side');
	const wide = matchMedia('(min-width: 1024px)');
	if (!form) return;

	// One form: beside the products on a computer, in the sheet on a phone.
	const place = () => { (wide.matches ? side : $('.sheet__body', sheet)).append(form); if (wide.matches && sheet.open) sheet.close(); };
	place();
	wide.addEventListener('change', place);

	const showNumber = () => {
		const n = form.querySelectorAll(':checked:not(option)').length + ['ot', 'do'].filter((k) => form.elements[k].value).length;
		$('#filter-n').textContent = n;
		$('#filter-n').hidden = !n;
	};
	showNumber();

	const address = () => {
		const url = new URL(form.action);
		const lists = {};
		for (const [key, value] of new FormData(form)) {
			if (value === '' || (key === 'orderby' && value === 'menu_order')) continue;
			(lists[key.replace('[]', '')] ??= []).push(value);
		}
		// Commas stay readable: ?razmer=m,l
		url.search = Object.entries(lists).map(([k, v]) => `${k}=${v.map(encodeURIComponent).join(',')}`).join('&');
		return url.href;
	};

	let request;
	const load = async (url, push = true, sync = !push) => {
		request?.abort();
		request = new AbortController();
		const results = $('#results');
		results.classList.add('is-loading');
		try {
			const res = await fetch(url, { signal: request.signal });
			const page = new DOMParser().parseFromString(await res.text(), 'text/html');
			const fresh = $('#results', page);
			if (!fresh) throw new Error('no results');
			results.replaceWith(fresh);
			const count = $('#count', page);
			$('#count').textContent = count.textContent;
			$('#show-n').textContent = `Покажи ${count.textContent}`;
			if (push) history.pushState({ ani: 1 }, '', url);
			if (sync) syncForm($('#filters', page));
			window.ANI.showFavs(fresh);
			showNumber();
		} catch (err) {
			if (err.name !== 'AbortError') location.href = url;
		}
	};
	const syncForm = (from) => {
		if (!from) return;
		[...form.elements].forEach((el) => {
			// The order differs between the two forms on a phone, so match by name and value.
			const src = [...from.elements].find((x) => x.name === el.name && (el.type !== 'checkbox' || x.value === el.value));
			if (!src) return;
			if (el.type === 'checkbox') el.checked = src.checked;
			else el.value = src.value;
		});
	};

	let timer;
	form.addEventListener('submit', (e) => { e.preventDefault(); load(address()); });
	document.addEventListener('change', (e) => {
		if (e.target.form !== form) return;
		clearTimeout(timer);
		timer = setTimeout(() => load(address()), 120);
	});
	document.addEventListener('click', async (e) => {
		const a = e.target.closest('.chips a, #results .empty a, #more, .sheet__foot a');
		if (!a || e.metaKey || e.ctrlKey) return;
		if (a.id === 'more') {
			e.preventDefault();
			a.classList.add('is-busy');
			a.textContent = 'Зареждаме…';
			try {
				const page = new DOMParser().parseFromString(await (await fetch(a.href)).text(), 'text/html');
				const cards = [...$('#grid', page).children];
				$('#grid').append(...cards);
				$('#pager').replaceWith($('#pager', page));
				$('#prev')?.remove();
				history.replaceState({ ani: 1 }, '', a.href);
				window.ANI.showFavs($('#grid'));
				cards[0]?.querySelector('.pcard__name a')?.focus({ preventScroll: true });
			} catch { location.href = a.href; }
			return;
		}
		if (new URL(a.href).pathname !== new URL(form.action).pathname) return;
		e.preventDefault();
		// These links are made by the server, so the form takes its new state from the answer.
		load(a.href, true, true);
	});
	addEventListener('popstate', () => load(location.href, false));
})();
