(() => {
	'use strict';

	const cfg = window.IVS_CAT_CFG || {};
	const root = document.getElementById('ivs-cat-root');
	if (!root) return;

	const state = {
		products: [],
		categories: [],
		nextSku: { instrument: 'IVS-01', kit: 'KIT-01' },
		filter: 'all', // all | instruments | kits | publish | draft | nophoto | trash
		catId: 0,
		search: '',
		sort: 'title',
		bulkMode: false,
		dirtyBulk: {}, // id => { price_first, price_next, price_week, price_month, deposit, units, status }
		drawer: null, // { data, langTab, dirty, loading, saving, seoOpen, lvHtmlMode, buyPrice }
		mediaModal: null, // { loading, items, search, page, pages, target: 'main'|'gallery' }
		bookingsModal: null, // { productId, title, loading, saving, month, selectedDate, data, form }
		fullscreen: localStorage.getItem('ivs_cat_fs') === '1',
		toasts: [],
	};

	if (state.fullscreen) {
		document.body.classList.add('ivs-cat-fs');
	}

	const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
	const num = (v) => {
		const n = parseFloat(v);
		return Number.isFinite(n) ? n : 0;
	};
	const fmtEur = (v) => {
		const n = num(v);
		return (Number.isInteger(n) ? n : n.toFixed(2).replace(/\.00$/, '').replace(/(\.\d)0$/, '$1')) + ' €';
	};
	const round2 = (v) => Math.round(num(v) * 100) / 100;
	const roundHalf = (v) => Math.round(num(v) * 2) / 2;
	const fmtDateRu = (ymd) => (ymd && /^\d{4}-\d{2}-\d{2}$/.test(ymd)) ? `${ymd.slice(8, 10)}.${ymd.slice(5, 7)}.${ymd.slice(0, 4)}` : (ymd || '');
	const calcRentPrice = (p, days) => {
		const first = Math.max(0, num(p.price_first));
		const nxtVal = num(p.price_next);
		const next = nxtVal > 0 ? nxtVal : first;
		const units = [];
		if (num(p.price_week) > 0) units.push([7, num(p.price_week)]);
		if (num(p.price_month) > 0) units.push([30, num(p.price_month)]);
		const dp = [0];
		for (let i = 1; i <= days; i++) {
			let best = dp[i - 1] + (i === 1 ? first : next);
			for (const [uDays, uPrice] of units) {
				best = Math.min(best, dp[Math.max(0, i - uDays)] + uPrice);
			}
			dp[i] = best;
		}
		return round2(dp[days] || 0);
	};
	const buildLvHtml = (specs, kit) => {
		const lines = (specs || []).map((s) => String(s || '').trim()).filter(Boolean);
		let out = '';
		if (lines.length) {
			out += '<ul>' + lines.map((l) => `<li>${esc(l)}</li>`).join('') + '</ul>';
		}
		const k = String(kit || '').trim();
		if (k) {
			out += `<p><strong>Komplektācija:</strong> ${esc(k)}</p>`;
		}
		return out;
	};
	const parseLvHtml = (html) => {
		const raw = String(html || '').trim();
		if (!raw) return { clean: true, specs: [], kit: '' };
		const doc = new DOMParser().parseFromString(raw, 'text/html');
		let kit = '';
		const bodyKids = Array.from(doc.body.children);
		let extraMarkup = false;
		const specs = [];
		for (const el of bodyKids) {
			const tag = el.tagName.toUpperCase();
			if (tag === 'UL') {
				for (const kid of Array.from(el.children)) {
					if (kid.tagName.toUpperCase() === 'LI') {
						const t = (kid.textContent || '').trim();
						if (t) specs.push(t);
					} else {
						extraMarkup = true;
					}
				}
			} else if (tag === 'P' && !kit && /^\s*Komplekt[āa]cija:/i.test(el.textContent || '')) {
				kit = (el.textContent || '').replace(/^\s*Komplekt[āa]cija:\s*/i, '').trim();
			} else {
				extraMarkup = true;
				const txt = (el.textContent || '').trim();
				if (txt) {
					for (const line of txt.split('\n')) {
						const tl = line.trim();
						if (tl) specs.push(tl);
					}
				}
			}
		}
		if (!bodyKids.length && (doc.body.textContent || '').trim()) {
			extraMarkup = true;
			for (const line of (doc.body.textContent || '').split('\n')) {
				const tl = line.trim();
				if (tl) specs.push(tl);
			}
		}
		return { clean: !extraMarkup, specs, kit };
	};

	async function api(path, opts = {}) {
		const headers = Object.assign({ 'X-WP-Nonce': cfg.nonce || '' }, opts.headers || {});
		if (!(opts.body instanceof FormData) && opts.body !== undefined && typeof opts.body !== 'string') {
			headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(opts.body);
		}
		const res = await fetch((cfg.rest || '') + path, Object.assign({}, opts, { headers, credentials: 'same-origin' }));
		const txt = await res.text();
		let json = {};
		try { json = txt ? JSON.parse(txt) : {}; } catch (e) { json = { message: txt }; }
		if (!res.ok) {
			throw new Error(json.message || json.code || ('Ошибка HTTP ' + res.status));
		}
		return json;
	}

	function toast(msg, type = 'ok') {
		const id = Date.now() + Math.random();
		state.toasts.push({ id, msg, type });
		renderToasts();
		setTimeout(() => {
			state.toasts = state.toasts.filter((t) => t.id !== id);
			renderToasts();
		}, 3800);
	}

	function renderToasts() {
		let wrap = document.querySelector('.ic-toasts');
		if (!wrap) {
			wrap = document.createElement('div');
			wrap.className = 'ic-toasts';
			document.body.appendChild(wrap);
		}
		wrap.innerHTML = state.toasts.map((t) => `<div class="ic-toast ${esc(t.type)}">${esc(t.msg)}</div>`).join('');
	}

	function catName(id) {
		const c = state.categories.find((x) => x.id === id);
		return c ? (c.ru || c.name) : '';
	}

	function counts() {
		let all = 0, inst = 0, kits = 0, pub = 0, drf = 0, noph = 0, tr = 0;
		for (const p of state.products) {
			if (p.status === 'trash') { tr++; continue; }
			all++;
			if (p.is_kit) kits++; else inst++;
			if (p.status === 'publish') pub++; else drf++;
			if (!p.thumb_id) noph++;
		}
		return { all, inst, kits, pub, drf, noph, tr };
	}

	function filteredProducts() {
		const q = state.search.trim().toLowerCase();
		const list = state.products.filter((p) => {
			if (state.filter === 'trash') {
				if (p.status !== 'trash') return false;
			} else {
				if (p.status === 'trash') return false;
				if (state.filter === 'instruments' && p.is_kit) return false;
				if (state.filter === 'kits' && !p.is_kit) return false;
				if (state.filter === 'publish' && p.status !== 'publish') return false;
				if (state.filter === 'draft' && p.status === 'publish') return false;
				if (state.filter === 'nophoto' && p.thumb_id) return false;
			}
			if (state.catId && !(p.cat_ids || []).includes(state.catId)) return false;
			if (q) {
				const hay = `${p.title} ${p.sku} ${p.kit_items || ''}`.toLowerCase();
				if (!hay.includes(q)) return false;
			}
			return true;
		});
		list.sort((a, b) => {
			if (state.sort === 'sku') return (a.sku || '').localeCompare(b.sku || '', 'ru', { numeric: true });
			if (state.sort === 'price_desc') return num(b.price_first) - num(a.price_first);
			if (state.sort === 'price_asc') return num(a.price_first) - num(b.price_first);
			if (state.sort === 'status') return (a.status === b.status ? a.title.localeCompare(b.title, 'ru') : (a.status === 'publish' ? 1 : -1));
			return a.title.localeCompare(b.title, 'ru');
		});
		return list;
	}

	/* ---------- Главный рендер ---------- */
	function render() {
		const c = counts();
		const rows = filteredProducts();
		const dirtyCount = Object.keys(state.dirtyBulk).length;

		root.innerHTML = `
		<div class="ic-wrap">
			<div class="ic-head">
				<div class="ic-brand">
					<span class="ic-logo">IVANCOV<i>S</i></span>
					<span class="ic-badge">Каталог аренды</span>
					${cfg.isDev ? '<span class="ic-badge dev">ТЕСТОВЫЙ САЙТ (STAGING)</span>' : ''}
				</div>
				<div class="ic-nav">
					<button type="button" class="ic-btn sm" data-act="all-bookings">📅 Календарь броней</button>
					<a class="ic-btn sm" href="${esc(cfg.ordersUrl || '#')}">Заказы</a>
					<a class="ic-btn sm" href="${esc(cfg.daysUrl || '#')}">Выходные</a>
					<a class="ic-btn sm" href="${esc(cfg.tgUrl || '#')}">Telegram</a>
					<a class="ic-btn sm" href="${esc(cfg.siteUrl || '/')}" target="_blank" rel="noopener">Открыть сайт ↗</a>
					<button type="button" class="ic-btn sm" data-act="toggle-fs">${state.fullscreen ? 'Обычный вид' : 'Во весь экран'}</button>
					<button type="button" class="ic-btn soft" data-act="new-kit">+ Комплект</button>
					<button type="button" class="ic-btn primary" data-act="new-inst">+ Новый прибор</button>
				</div>
			</div>

			<div class="ic-stats">
				${statBtn('all', 'Всего в каталоге', c.all)}
				${statBtn('publish', 'На сайте', c.pub, 'ok')}
				${statBtn('instruments', 'Приборы', c.inst)}
				${statBtn('kits', 'Комплекты', c.kits)}
				${statBtn('draft', 'Скрытые', c.drf)}
				${statBtn('nophoto', 'Без фото', c.noph, c.noph ? 'warn' : '')}
				${c.tr ? statBtn('trash', 'Корзина', c.tr) : ''}
			</div>

			<div class="ic-bar">
				<div class="ic-search-wrap">
					<input id="ic-search" type="search" value="${esc(state.search)}" placeholder="Поиск по названию, артикулу (IVS, KIT) или составу…">
					${state.search ? '<button type="button" class="ic-search-clr" data-act="clear-search" title="Очистить">×</button>' : ''}
				</div>
				<select class="ic-select" data-act="filter-cat">
					<option value="0">Все категории</option>
					${state.categories.map((cat) => `<option value="${cat.id}" ${state.catId === cat.id ? 'selected' : ''}>${cat.is_kit ? 'Комплекты · ' : ''}${esc(cat.ru)}</option>`).join('')}
				</select>
				<select class="ic-select" data-act="sort">
					<option value="title" ${state.sort === 'title' ? 'selected' : ''}>По названию А–Я</option>
					<option value="sku" ${state.sort === 'sku' ? 'selected' : ''}>По артикулу</option>
					<option value="price_desc" ${state.sort === 'price_desc' ? 'selected' : ''}>Сначала дорогие</option>
					<option value="price_asc" ${state.sort === 'price_asc' ? 'selected' : ''}>Сначала дешёвые</option>
					<option value="status" ${state.sort === 'status' ? 'selected' : ''}>Сначала скрытые</option>
				</select>
				<label class="ic-toggle-pill ${state.bulkMode ? 'on' : ''}">
					<input type="checkbox" data-act="toggle-bulk" ${state.bulkMode ? 'checked' : ''} style="margin:0">
					Быстрая правка цен
				</label>
			</div>

			<div class="ic-card">
				<div class="ic-table-wrap">
					${rows.length ? renderTable(rows) : '<div class="ic-empty">По вашему фильтру ничего не найдено.</div>'}
				</div>
			</div>
		</div>

		${dirtyCount ? `
			<div class="ic-bulk-bar">
				<span>Изменено позиций: <b>${dirtyCount}</b></span>
				<button type="button" class="ic-btn sm" data-act="bulk-cancel">Отменить</button>
				<button type="button" class="ic-btn primary sm" data-act="bulk-save">Сохранить все цены</button>
			</div>` : ''}
		`;

		renderDrawer();
		renderMediaModal();
		renderBookingsModal();
	}

	function statBtn(key, label, val, cls = '') {
		return `<button type="button" class="ic-stat ${cls} ${state.filter === key ? 'on' : ''}" data-act="filter" data-val="${key}">
			<div class="k">${esc(label)}</div>
			<div class="v">${val}</div>
		</button>`;
	}

	function renderTable(rows) {
		if (state.bulkMode && state.filter !== 'trash') {
			return `<table class="ic-table ic-bulk-table">
				<thead><tr>
					<th>Товар</th>
					<th>Виден</th>
					<th>1-й д. €</th>
					<th>След. €</th>
					<th>Нед. €</th>
					<th>Мес. €</th>
					<th></th>
					<th>Залог €</th>
					<th>Шт.</th>
				</tr></thead>
				<tbody>${rows.map(renderBulkRow).join('')}</tbody>
			</table>`;
		}
		return `<table class="ic-table">
			<thead><tr>
				<th>Прибор / Комплект</th>
				<th>Статус</th>
				<th>1-й / след. день</th>
				<th>Неделя / месяц</th>
				<th>Залог</th>
				<th>Штук</th>
				<th style="text-align:right">Действия</th>
			</tr></thead>
			<tbody>${rows.map(renderRow).join('')}</tbody>
		</table>`;
	}

	function renderProductCell(p) {
		const cats = (p.cat_ids || []).map(catName).filter(Boolean).slice(0, 2);
		return `<div class="ic-prod-cell">
			<div class="ic-thumb ${p.thumb_url ? '' : 'no-img'}" data-act="edit" data-id="${p.id}">
				${p.thumb_url ? `<img src="${esc(p.thumb_url)}" alt="" loading="lazy">` : 'Нет фото'}
			</div>
			<div>
				<div class="ic-title" data-act="edit" data-id="${p.id}">${esc(p.title)}</div>
				<div class="ic-meta-line">
					${p.sku ? `<span class="ic-pill">${esc(p.sku)}</span>` : ''}
					${p.is_kit ? '<span class="ic-pill kit">Комплект</span>' : ''}
					${cats.map((c) => `<span>${esc(c)}</span>`).join(' · ')}
					${p.bookings > 0 ? `<button type="button" class="ic-pill book" data-act="bookings" data-id="${p.id}" title="Календарь и брони">${p.bookings} брон.</button>` : ''}
				</div>
			</div>
		</div>`;
	}

	function renderRow(p) {
		const isPub = p.status === 'publish';
		const isTrash = p.status === 'trash';
		return `<tr>
			<td>${renderProductCell(p)}</td>
			<td>
				${isTrash
					? '<span class="ic-pill draft">В корзине</span>'
					: `<label class="ic-switch">
						<input type="checkbox" data-act="quick-status" data-id="${p.id}" ${isPub ? 'checked' : ''}>
						<span class="ic-slider"></span>
						<span class="ic-sw-lbl">${isPub ? 'На сайте' : 'Скрыт'}</span>
					</label>`}
			</td>
			<td>
				<div class="ic-price-main">${fmtEur(p.price_first)} / ${fmtEur(p.price_next)}</div>
				<div class="ic-price-sub">без PVN</div>
			</td>
			<td>
				<div class="ic-price-main">${p.price_week > 0 ? fmtEur(p.price_week) : '—'}</div>
				<div class="ic-price-sub">мес: ${p.price_month > 0 ? fmtEur(p.price_month) : '—'}</div>
			</td>
			<td>${p.deposit > 0 ? `<span class="ic-pill">${fmtEur(p.deposit)}</span>` : '<span class="ic-price-sub">нет</span>'}</td>
			<td><b>${p.is_kit ? (p.total_units || p.units) : p.units}</b> шт.</td>
			<td>
				<div class="ic-actions">
					${isTrash
						? `<button type="button" class="ic-btn sm" data-act="restore" data-id="${p.id}">Восстановить</button>
						   <button type="button" class="ic-btn sm danger" data-act="purge" data-id="${p.id}">Удалить навсегда</button>`
						: `<button type="button" class="ic-btn sm soft" data-act="edit" data-id="${p.id}">Изменить</button>
						   <button type="button" class="ic-btn sm icon" data-act="bookings" data-id="${p.id}" title="Календарь и брони">📅</button>
						   <button type="button" class="ic-btn sm icon" data-act="duplicate" data-id="${p.id}" title="Создать копию">⧉</button>
						   ${isPub && p.permalink ? `<a class="ic-btn sm icon" href="${esc(p.permalink)}" target="_blank" rel="noopener" title="Открыть на сайте">↗</a>` : ''}
						   <button type="button" class="ic-btn sm icon danger" data-act="trash" data-id="${p.id}" title="В корзину">🗑</button>`}
				</div>
			</td>
		</tr>`;
	}

	function renderBulkRow(p) {
		const d = state.dirtyBulk[p.id] || p;
		const isDirty = Boolean(state.dirtyBulk[p.id]);
		return `<tr class="${isDirty ? 'dirty' : ''}" data-bulk-id="${p.id}">
			<td>${renderProductCell(p)}</td>
			<td>
				<label class="ic-switch">
					<input type="checkbox" data-bulk="status" data-id="${p.id}" ${d.status === 'publish' ? 'checked' : ''}>
					<span class="ic-slider"></span>
				</label>
			</td>
			<td><input class="ic-num-in" type="number" step="0.5" min="0" data-bulk="price_first" data-id="${p.id}" value="${esc(d.price_first)}"></td>
			<td><input class="ic-num-in" type="number" step="0.5" min="0" data-bulk="price_next" data-id="${p.id}" value="${esc(d.price_next)}"></td>
			<td><input class="ic-num-in" type="number" step="0.5" min="0" data-bulk="price_week" data-id="${p.id}" value="${esc(d.price_week)}"></td>
			<td><input class="ic-num-in" type="number" step="0.5" min="0" data-bulk="price_month" data-id="${p.id}" value="${esc(d.price_month)}"></td>
			<td><button type="button" class="ic-btn sm" data-act="bulk-calc" data-id="${p.id}" title="Неделя = 4×след., Месяц = 16×след.">×4/×16</button></td>
			<td><input class="ic-num-in" type="number" step="1" min="0" data-bulk="deposit" data-id="${p.id}" value="${esc(d.deposit)}"></td>
			<td><input class="ic-num-in" type="number" step="1" min="1" style="width:50px" data-bulk="units" data-id="${p.id}" value="${esc(d.units)}"></td>
		</tr>`;
	}

	/* ---------- Редактор (правая панель) ---------- */
	function blankProduct(isKit) {
		return {
			id: 0,
			title: '',
			slug: '',
			status: 'publish',
			sku: isKit ? state.nextSku.kit : state.nextSku.instrument,
			is_kit: isKit,
			kit_items: '',
			kit_discount: 0,
			price_first: 20,
			price_next: 10,
			price_week: 40,
			price_month: 160,
			deposit: 0,
			units: 1,
			cat_ids: [],
			thumb_id: 0,
			main_image: null,
			gallery: [],
			bookings: 0,
			in_kits: [],
			permalink: '',
			lv_content: { mode: 'lines', specs: [], kit: '', html: '' },
			i18n: {
				lv: { label: '', overview: '', short: '', usage_intro: '', usage_points: [], field_notes: '', faqs: [] },
				ru: { label: '', overview: '', short: '', specs: [], kit: '', raw_desc: '', usage_intro: '', usage_points: [], field_notes: '', faqs: [] },
				en: { label: '', overview: '', short: '', specs: [], kit: '', raw_desc: '', usage_intro: '', usage_points: [], field_notes: '', faqs: [] },
			},
		};
	}

	async function openEditor(id, isKit = false) {
		if (!id) {
			state.drawer = {
				data: blankProduct(isKit),
				langTab: 'lv',
				dirty: false,
				loading: false,
				saving: false,
				seoOpen: false,
				lvHtmlMode: false,
				buyPrice: '',
			};
			renderDrawer();
			return;
		}
		const preview = state.products.find((x) => x.id === id) || blankProduct(false);
		state.drawer = {
			data: JSON.parse(JSON.stringify(Object.assign(blankProduct(preview.is_kit), preview))),
			langTab: 'lv',
			dirty: false,
			loading: true,
			saving: false,
			seoOpen: false,
			lvHtmlMode: false,
			buyPrice: '',
		};
		renderDrawer();
		try {
			const full = await api('/products/' + id);
			if (state.drawer && state.drawer.data.id === id) {
				state.drawer.data = full;
				state.drawer.loading = false;
				state.drawer.lvHtmlMode = full.lv_content && full.lv_content.mode === 'html';
				renderDrawer();
			}
		} catch (e) {
			toast(e.message, 'err');
			if (state.drawer) {
				state.drawer.loading = false;
				renderDrawer();
			}
		}
	}

	function closeDrawer(force = false) {
		if (!state.drawer) return;
		if (!force && state.drawer.dirty && !confirm('Есть несохранённые изменения. Закрыть без сохранения?')) {
			return;
		}
		state.drawer = null;
		renderDrawer();
	}

	function parseKitItems(str) {
		if (!str || !str.trim()) return [];
		return str.split(',').map((part) => {
			let s = part.trim();
			let qty = 1;
			const m = s.match(/^(\d+)\s*[×x]\s*(.+)$/i);
			if (m) {
				qty = Math.max(1, parseInt(m[1], 10));
				s = m[2].trim();
			}
			return { title: s, qty };
		}).filter((x) => x.title);
	}

	function serializeKitItems(list) {
		return list.map((x) => (x.qty > 1 ? `${x.qty}× ${x.title}` : x.title)).join(', ');
	}

	function renderDrawer() {
		let backdrop = document.getElementById('ic-drawer-backdrop');
		if (!state.drawer) {
			if (backdrop) backdrop.remove();
			return;
		}
		if (!backdrop) {
			backdrop = document.createElement('div');
			backdrop.id = 'ic-drawer-backdrop';
			backdrop.className = 'ic-backdrop';
			document.body.appendChild(backdrop);
		}
		const dr = state.drawer;
		const p = dr.data;
		const allPhotos = [];
		if (p.main_image && p.main_image.id) {
			allPhotos.push({ id: p.main_image.id, url: p.main_image.url, main: true });
		}
		for (const g of (p.gallery || [])) {
			if (g.id && (!p.main_image || g.id !== p.main_image.id)) {
				allPhotos.push({ id: g.id, url: g.url, main: false });
			}
		}

		const instrumentsList = state.products.filter((x) => !x.is_kit && x.status !== 'trash' && !String(x.title || '').startsWith('(Без названия'));
		const kitParts = parseKitItems(p.kit_items);
		let kitSumFirst = 0, kitSumNext = 0;
		const kitPartsRich = kitParts.map((kp, idx) => {
			const found = instrumentsList.find((inst) => inst.title.toLowerCase() === kp.title.toLowerCase());
			if (found) {
				kitSumFirst += kp.qty * num(found.price_first);
				kitSumNext += kp.qty * num(found.price_next);
			}
			return { idx, title: kp.title, qty: kp.qty, found };
		});

		const ex1 = calcRentPrice(p, 1);
		const ex3 = calcRentPrice(p, 3);
		const ex7 = calcRentPrice(p, 7);

		const catsFiltered = state.categories.filter((c) => (p.is_kit ? c.is_kit : !c.is_kit));
		const prevBody = backdrop.querySelector('.ic-d-body');
		const prevScroll = prevBody && backdrop.dataset.pid === String(p.id) ? prevBody.scrollTop : 0;
		backdrop.dataset.pid = String(p.id);

		backdrop.innerHTML = `
		<div class="ic-drawer">
			<div class="ic-d-head">
				<div>
					<h2 class="ic-d-title">${p.id ? esc(p.title || 'Редактирование') : (p.is_kit ? 'Новый комплект' : 'Новый прибор')}</h2>
					<div class="ic-meta-line">
						${p.sku ? `<span class="ic-pill">${esc(p.sku)}</span>` : ''}
						<span>${p.is_kit ? 'Комплект' : 'Отдельный прибор'}</span>
						${dr.loading ? '<span>· Загрузка деталей…</span>' : ''}
					</div>
				</div>
				<div class="ic-nav">
					${p.id && p.status !== 'trash' ? `<button type="button" class="ic-btn sm" data-dact="open-bookings">📅 Брони${p.bookings ? ` (${p.bookings})` : ''}</button>` : ''}
					${p.id && p.permalink ? `<a class="ic-btn sm" href="${esc(p.permalink)}" target="_blank" rel="noopener">На сайте ↗</a>` : ''}
					<button type="button" class="ic-btn primary" data-dact="save" ${dr.saving ? 'disabled' : ''}>${dr.saving ? 'Сохранение…' : 'Сохранить'}</button>
					<button type="button" class="ic-btn icon" data-dact="close" title="Закрыть">✕</button>
				</div>
			</div>

			<div class="ic-d-body">
				${p.bookings > 0 ? `<div class="ic-alert info">📅 Сейчас по этому товару есть активных/будущих броней: <b>${p.bookings}</b>. Цены и описания менять можно — существующие заказы не изменятся.</div>` : ''}
				${(p.in_kits && p.in_kits.length) ? `<div class="ic-alert ${p.status !== 'publish' && p.in_kits.some((k) => k.status === 'publish') ? 'warn' : 'info'}">🧩 Входит в комплекты: ${p.in_kits.map((k) => `<b>${esc(k.title)}</b>`).join(', ')}. При переименовании прибора комплекты обновятся автоматически.${p.status !== 'publish' && p.in_kits.some((k) => k.status === 'publish') ? ' Прибор скрыт, но опубликованные комплекты с ним всё ещё учитывают его наличие.' : ''}</div>` : ''}

				<!-- 1. Фотографии -->
				<div class="ic-sec">
					<div class="ic-sec-h">
						<span>1. Фотографии</span>
						<div class="ic-nav">
							<button type="button" class="ic-btn sm" data-dact="open-media">Из загруженных на сайте</button>
							<label class="ic-btn sm soft" style="cursor:pointer">
								+ Загрузить с компьютера
								<input type="file" id="ic-file-input" accept="image/*" multiple style="display:none">
							</label>
						</div>
					</div>
					<div id="ic-dropzone" class="ic-dropzone">
						Перетащите фото сюда (JPG, PNG, WebP) — первое фото станет главным на карточке
					</div>
					${allPhotos.length ? `
					<div class="ic-photos">
						${allPhotos.map((ph, idx) => `
							<div class="ic-ph-card ${ph.main ? 'main' : ''}">
								<div class="ic-ph-img">
									<img src="${esc(ph.url)}" alt="">
									${ph.main ? '<span class="ic-ph-tag">Главное</span>' : ''}
								</div>
								<div class="ic-ph-acts">
									${ph.main ? '<span class="ic-hint" style="padding:2px 4px">На обложке</span>' : `<button type="button" class="ic-btn sm" data-dact="ph-main" data-ph="${ph.id}" title="Сделать главным">★ Главн.</button>`}
									<div>
										${!ph.main && idx > 1 ? `<button type="button" class="ic-btn sm icon" data-dact="ph-left" data-ph="${ph.id}">←</button>` : ''}
										<button type="button" class="ic-btn sm icon danger" data-dact="ph-del" data-ph="${ph.id}" title="Убрать фото">✕</button>
									</div>
								</div>
							</div>`).join('')}
					</div>` : '<p class="ic-hint" style="margin:10px 0 0">Пока нет ни одного фото.</p>'}
				</div>

				<!-- 2. Основное -->
				<div class="ic-sec">
					<div class="ic-sec-h">
						<span>2. Основное и наличие</span>
						<label class="ic-switch">
							<input type="checkbox" data-df="status" ${p.status === 'publish' ? 'checked' : ''}>
							<span class="ic-slider"></span>
							<span class="ic-sw-lbl">${p.status === 'publish' ? 'Виден на сайте' : 'Скрыт (черновик)'}</span>
						</label>
					</div>
					<div class="ic-grid-2">
						<div class="ic-field">
							<label>Название (основное / LV) *</label>
							<input type="text" data-df="title" value="${esc(p.title)}" placeholder="Например: Testo 420">
						</div>
						<div class="ic-grid-2">
							<div class="ic-field">
								<label>Артикул (SKU)</label>
								<input type="text" data-df="sku" value="${esc(p.sku)}" placeholder="IVS-47">
							</div>
							<div class="ic-field">
								<label>Количество (шт. на складе)</label>
								${p.is_kit
									? `<input type="text" value="${esc(String(p.total_units || p.units) + ' шт. (по приборам)')}" disabled style="background:#f8fafc;color:var(--ic-mut)">
									   <span class="ic-hint">Для комплекта считается автоматически по входящим приборам</span>`
									: `<input type="number" min="1" step="1" data-df="units" value="${esc(p.units)}">
									   <span class="ic-hint">Сколько параллельных броней доступно</span>`}
							</div>
						</div>
					</div>
					<div class="ic-field" style="margin-top:12px">
						<label>Категории</label>
						<div class="ic-cats-box">
							${catsFiltered.map((c) => {
								const on = (p.cat_ids || []).includes(c.id);
								return `<label class="ic-cat-chk ${on ? 'on' : ''}">
									<input type="checkbox" data-dcat="${c.id}" ${on ? 'checked' : ''}>
									${esc(c.ru)}
								</label>`;
							}).join('')}
						</div>
					</div>
					<details style="margin-top:10px">
						<summary class="ic-hint" style="cursor:pointer">Адрес страницы (URL-слаг): <code>${esc(p.slug || 'создастся автоматически')}</code></summary>
						<div class="ic-field" style="margin-top:8px">
							<label>URL-слаг (лучше не менять у старых приборов, чтобы не терять ссылки в Google)</label>
							<input type="text" data-df="slug" value="${esc(p.slug)}" placeholder="testo-420">
						</div>
					</details>
				</div>

				${p.is_kit ? renderKitSection(instrumentsList, kitPartsRich, kitSumFirst, kitSumNext, p) : ''}

				<!-- 3. Цены и залог -->
				<div class="ic-sec">
					<div class="ic-sec-h">
						<span>${p.is_kit ? '4' : '3'}. Цены аренды (без PVN) и залог</span>
						<button type="button" class="ic-btn sm soft" data-dact="calc-week-month">Посчитать неделю (×4) и месяц (×16)</button>
					</div>
					<div class="ic-grid-4">
						<div class="ic-field">
							<label>1-й день (€)</label>
							<input type="number" step="0.5" min="0" data-df="price_first" value="${esc(p.price_first)}">
						</div>
						<div class="ic-field">
							<label>След. день (€)</label>
							<input type="number" step="0.5" min="0" data-df="price_next" value="${esc(p.price_next)}">
						</div>
						<div class="ic-field">
							<label>Неделя 7 дн. (€)</label>
							<input type="number" step="0.5" min="0" data-df="price_week" value="${esc(p.price_week)}">
						</div>
						<div class="ic-field">
							<label>Месяц 30 дн. (€)</label>
							<input type="number" step="0.5" min="0" data-df="price_month" value="${esc(p.price_month)}">
						</div>
					</div>
					<div class="ic-grid-2" style="margin-top:12px">
						<div class="ic-field">
							<label>Залог (€, 0 = без залога)</label>
							<input type="number" step="5" min="0" data-df="deposit" value="${esc(p.deposit)}">
						</div>
						<div class="ic-field">
							<label>Помощник расчёта залога (закупка € → 15%, макс 200 €)</label>
							<div style="display:flex;gap:6px">
								<input type="number" min="0" step="10" data-df="buyPrice" value="${esc(dr.buyPrice)}" placeholder="Цена закупки €">
								<button type="button" class="ic-btn sm" data-dact="calc-deposit">Посчитать</button>
							</div>
						</div>
					</div>
					<div class="ic-hint ic-price-preview" style="margin-top:10px">
						Клиент увидит (без PVN / с PVN 21%): 1 день — <b>${fmtEur(ex1)}</b> (${fmtEur(round2(ex1 * 1.21))}) ·
						3 дня — <b>${fmtEur(ex3)}</b> (${fmtEur(round2(ex3 * 1.21))}) ·
						7 дней — <b>${fmtEur(ex7)}</b> (${fmtEur(round2(ex7 * 1.21))})
					</div>
				</div>

				<!-- Описания и переводы -->
				${renderI18nSection(dr)}

				${p.id ? `
				<div class="ic-sec" style="border-color:#f5d0d0">
					<div class="ic-sec-h" style="color:var(--ic-err)"><span>Удаление</span></div>
					${p.status === 'trash'
						? `<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
							<button type="button" class="ic-btn" data-dact="restore">Восстановить в черновики</button>
							<button type="button" class="ic-btn danger" data-dact="purge">Удалить навсегда</button>
						   </div>`
						: `<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
							<span class="ic-hint">Если прибор временно не сдаётся, лучше просто выключить «Виден на сайте» выше.</span>
							<button type="button" class="ic-btn danger" data-dact="trash">Переместить в корзину</button>
						   </div>`}
				</div>` : ''}
			</div>

			<div class="ic-d-foot">
				<span class="ic-hint ic-d-dirty">${dr.dirty ? '● Есть несохранённые правки' : 'Все изменения сохранены'}</span>
				<div class="ic-nav">
					<button type="button" class="ic-btn" data-dact="close">Закрыть</button>
					<button type="button" class="ic-btn primary" data-dact="save" ${dr.saving ? 'disabled' : ''}>${dr.saving ? 'Сохранение…' : 'Сохранить изменения'}</button>
				</div>
			</div>
		</div>`;
		const newBody = backdrop.querySelector('.ic-d-body');
		if (newBody && prevScroll) newBody.scrollTop = prevScroll;
	}

	function renderKitSection(instrumentsList, kitPartsRich, sumFirst, sumNext, p) {
		return `<div class="ic-sec">
			<div class="ic-sec-h">
				<span>3. Состав комплекта</span>
				<button type="button" class="ic-btn sm soft" data-dact="calc-kit-price">Рассчитать цену (−10%)</button>
			</div>
			${kitPartsRich.length ? kitPartsRich.map((kp) => `
				<div class="ic-kit-row">
					<b>${esc(kp.title)} ${kp.found ? `<span class="ic-hint">(${fmtEur(kp.found.price_first)} / ${fmtEur(kp.found.price_next)})${kp.found.status !== 'publish' ? ' · скрыт' : ''}</span>` : '<span style="color:var(--ic-err)">· не найден в каталоге</span>'}</b>
					<button type="button" class="ic-btn sm icon" data-dact="kit-qty" data-idx="${kp.idx}" data-delta="-1">−</button>
					<span style="min-width:26px;text-align:center;font-weight:700">${kp.qty}×</span>
					<button type="button" class="ic-btn sm icon" data-dact="kit-qty" data-idx="${kp.idx}" data-delta="1">+</button>
					<button type="button" class="ic-btn sm icon danger" data-dact="kit-rm" data-idx="${kp.idx}">✕</button>
				</div>`).join('') : '<p class="ic-hint">Добавьте приборы, которые входят в комплект:</p>'}
			<div style="display:flex;gap:8px;margin-top:10px">
				<select id="ic-kit-add-sel" class="ic-select" style="max-width:none;flex:1">
					<option value="">— Выберите прибор для добавления —</option>
					${instrumentsList.map((inst) => `<option value="${esc(inst.title)}">${esc(inst.title)} (${fmtEur(inst.price_first)} / ${fmtEur(inst.price_next)})</option>`).join('')}
				</select>
				<button type="button" class="ic-btn" data-dact="kit-add">+ Добавить</button>
			</div>
			<div class="ic-grid-2" style="margin-top:10px">
				<div class="ic-hint" style="align-self:center">
					Сумма по отдельности: 1-й день <b>${fmtEur(sumFirst)}</b>, след. <b>${fmtEur(sumNext)}</b>
				</div>
				<div class="ic-field">
					<label>Плашка скидки комплекта (€, 0 = не показывать)</label>
					<input type="number" step="0.5" min="0" data-df="kit_discount" value="${esc(p.kit_discount)}">
				</div>
			</div>
		</div>`;
	}

	function renderI18nSection(dr) {
		const p = dr.data;
		const l = dr.langTab;
		const i18n = p.i18n || {};
		const cur = i18n[l] || {};
		const hasLv = Boolean((i18n.lv && (i18n.lv.short || i18n.lv.overview)) || (p.lv_content && ((p.lv_content.specs || []).length || p.lv_content.html)));
		const hasRu = Boolean(i18n.ru && (i18n.ru.short || i18n.ru.overview || (i18n.ru.specs || []).length));
		const hasEn = Boolean(i18n.en && (i18n.en.short || i18n.en.overview || (i18n.en.specs || []).length));

		const specsText = l === 'lv'
			? ((p.lv_content && p.lv_content.specs) || []).join('\n')
			: ((cur.specs) || []).join('\n');
		const kitText = l === 'lv'
			? ((p.lv_content && p.lv_content.kit) || '')
			: (cur.kit || '');

		return `<div class="ic-sec">
			<div class="ic-sec-h"><span>${p.is_kit ? '5' : '4'}. Описания, характеристики и переводы</span></div>
			<div class="ic-tabs">
				<button type="button" class="ic-tab ${l === 'lv' ? 'on' : ''}" data-dact="lang" data-lang="lv">🇱🇻 LV ${hasLv ? '✓' : ''}</button>
				<button type="button" class="ic-tab ${l === 'ru' ? 'on' : ''}" data-dact="lang" data-lang="ru">🇷🇺 RU ${hasRu ? '✓' : ''}</button>
				<button type="button" class="ic-tab ${l === 'en' ? 'on' : ''}" data-dact="lang" data-lang="en">🇬🇧 EN ${hasEn ? '✓' : ''}</button>
			</div>

			<div class="ic-field" style="margin-bottom:12px">
				<label>Короткое описание («Для чего нужен» — на карточке и вверху страницы)</label>
				<textarea rows="3" data-di18n="short" placeholder="1–2 предложения: что измеряет и для каких задач нужен">${esc(cur.short || cur.overview || '')}</textarea>
			</div>

			${l === 'lv' && dr.lvHtmlMode
				? `<div class="ic-field" style="margin-bottom:12px">
					<div style="display:flex;justify-content:space-between;align-items:center">
						<label>Технические данные и описание (HTML)</label>
						<button type="button" class="ic-btn sm" data-dact="toggle-lv-mode">Переключить на список строк</button>
					</div>
					<textarea rows="7" data-dlv="html">${esc((p.lv_content && p.lv_content.html) || '')}</textarea>
				   </div>`
				: `<div class="ic-field" style="margin-bottom:12px">
					<div style="display:flex;justify-content:space-between;align-items:center">
						<label>Технические характеристики (каждая строка — отдельный пункт списка)</label>
						${l === 'lv' ? '<button type="button" class="ic-btn sm" data-dact="toggle-lv-mode">Редактировать HTML</button>' : ''}
					</div>
					<textarea rows="6" data-dspecs="1" placeholder="Диапазон: 0…10 000 ppm&#10;Точность: ±(50 ppm + 3%)">${esc(specsText)}</textarea>
				   </div>
				   <div class="ic-field" style="margin-bottom:12px">
					<label>Комплектация (что входит при выдаче)</label>
					<input type="text" data-dkit="1" value="${esc(kitText)}" placeholder="Прибор, кейс, батареи, протокол калибровки">
				   </div>`}

			<details ${dr.seoOpen ? 'open' : ''} data-dact="seo-details">
				<summary class="ic-hint" style="cursor:pointer;font-weight:600">Дополнительно: заголовок для Google (SEO), «Где применяют» и частые вопросы (FAQ)</summary>
				<div style="margin-top:12px;display:flex;flex-direction:column;gap:12px">
					<div class="ic-field">
						<label>Родовой заголовок на странице (например «Тепловизор TOOLTOP», можно оставить пустым)</label>
						<input type="text" data-di18n="label" value="${esc(cur.label || '')}">
					</div>
					<div class="ic-field">
						<label>Блок «Где применяют» — вводный абзац</label>
						<textarea rows="2" data-di18n="usage_intro">${esc(cur.usage_intro || '')}</textarea>
					</div>
					<div class="ic-field">
						<label>Блок «Где применяют» — пункты (каждый с новой строки)</label>
						<textarea rows="4" data-di18n="usage_points">${esc((cur.usage_points || []).join('\n'))}</textarea>
					</div>
					<div class="ic-field">
						<label>Практика на объекте (совет специалиста)</label>
						<textarea rows="2" data-di18n="field_notes">${esc(cur.field_notes || '')}</textarea>
					</div>
					<div>
						<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
							<label style="font-size:12px;font-weight:600;color:var(--ic-mut)">Частые вопросы (FAQ)</label>
							<button type="button" class="ic-btn sm" data-dact="faq-add">+ Добавить вопрос</button>
						</div>
						${(cur.faqs || []).map((qa, idx) => `
							<div style="border:1px solid var(--ic-line);border-radius:8px;padding:8px;margin-bottom:8px;background:#f9fbfd">
								<div style="display:flex;gap:6px;margin-bottom:6px">
									<input type="text" data-dfaq-q="${idx}" value="${esc(qa[0] || '')}" placeholder="Вопрос" style="flex:1;padding:6px 8px;border:1px solid var(--ic-line);border-radius:6px">
									<button type="button" class="ic-btn sm danger" data-dact="faq-rm" data-idx="${idx}">✕</button>
								</div>
								<textarea rows="2" data-dfaq-a="${idx}" placeholder="Ответ" style="width:100%;padding:6px 8px;border:1px solid var(--ic-line);border-radius:6px">${esc(qa[1] || '')}</textarea>
							</div>`).join('')}
					</div>
				</div>
			</details>
		</div>`;
	}

	/* ---------- Модалка медиатеки ---------- */
	async function openMediaModal() {
		state.mediaModal = { loading: true, items: [], search: '', page: 1, pages: 1 };
		renderMediaModal();
		await loadMedia(1);
	}

	async function loadMedia(page = 1) {
		if (!state.mediaModal) return;
		state.mediaModal.loading = true;
		state.mediaModal.page = page;
		renderMediaModal();
		try {
			const q = encodeURIComponent(state.mediaModal.search || '');
			const res = await api(`/media?page=${page}&s=${q}`);
			if (state.mediaModal) {
				state.mediaModal.items = res.items || [];
				state.mediaModal.pages = res.pages || 1;
				state.mediaModal.loading = false;
				renderMediaModal();
			}
		} catch (e) {
			toast(e.message, 'err');
			if (state.mediaModal) {
				state.mediaModal.loading = false;
				renderMediaModal();
			}
		}
	}

	function renderMediaModal() {
		let el = document.getElementById('ic-media-backdrop');
		if (!state.mediaModal) {
			if (el) el.remove();
			return;
		}
		if (!el) {
			el = document.createElement('div');
			el.id = 'ic-media-backdrop';
			el.className = 'ic-backdrop';
			el.style.zIndex = '100200';
			document.body.appendChild(el);
		}
		const m = state.mediaModal;
		el.innerHTML = `<div class="ic-modal">
			<div class="ic-d-head">
				<h3 class="ic-d-title">Выбор фото с сайта</h3>
				<div class="ic-nav">
					<input id="ic-media-q" type="search" value="${esc(m.search)}" placeholder="Поиск по имени файла…" style="padding:6px 10px;border:1px solid var(--ic-line);border-radius:7px">
					<button type="button" class="ic-btn sm" data-mact="search">Найти</button>
					<button type="button" class="ic-btn icon" data-mact="close">✕</button>
				</div>
			</div>
			${m.loading
				? '<div class="ic-empty">Загрузка фотографий…</div>'
				: `<div class="ic-media-grid">
					${m.items.length ? m.items.map((it) => `
						<div class="ic-media-item" data-mact="pick" data-id="${it.id}" data-url="${esc(it.url)}">
							<img src="${esc(it.thumb)}" alt="" loading="lazy">
							<span>${esc(it.title || ('#' + it.id))}</span>
						</div>`).join('') : '<div class="ic-empty" style="grid-column:1/-1">Ничего не найдено</div>'}
				   </div>`}
			${m.pages > 1 ? `<div class="ic-d-foot">
				<button type="button" class="ic-btn sm" data-mact="prev" ${m.page <= 1 ? 'disabled' : ''}>← Назад</button>
				<span class="ic-hint">Страница ${m.page} из ${m.pages}</span>
				<button type="button" class="ic-btn sm" data-mact="next" ${m.page >= m.pages ? 'disabled' : ''}>Дальше →</button>
			</div>` : ''}
		</div>`;
	}

	/* ---------- Модалка календаря и броней ---------- */
	const RU_MONTHS = ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'];
	const RU_WD = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];

	function timeSelectOptions(selected) {
		const opts = [];
		for (let m = 9 * 60; m <= 18 * 60; m += 30) {
			const v = `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
			opts.push(`<option value="${v}" ${v === selected ? 'selected' : ''}>${v}</option>`);
		}
		return opts.join('');
	}

	function applyBookingCounts(countsMap) {
		if (!countsMap) return;
		for (const p of state.products) {
			p.bookings = countsMap[p.id] ? parseInt(countsMap[p.id], 10) : 0;
		}
		if (state.drawer && state.drawer.data && state.drawer.data.id) {
			const cid = state.drawer.data.id;
			state.drawer.data.bookings = countsMap[cid] ? parseInt(countsMap[cid], 10) : 0;
		}
	}

	async function openBookingsModal(productId = 0) {
		const prod = productId ? state.products.find((x) => x.id === productId) : null;
		const nowYm = new Date().toISOString().slice(0, 7);
		state.bookingsModal = {
			productId: productId || 0,
			title: prod ? prod.title : 'Все активные брони',
			loading: true,
			saving: false,
			month: nowYm,
			selectedDate: '',
			pickStep: 0,
			data: null,
			form: {
				qty: prod ? Math.max(1, prod.units || 1) : 1,
				date_from: '',
				date_to: '',
				t_from: '09:00',
				t_to: '18:00',
			},
		};
		renderBookingsModal();
		try {
			const res = await api('/bookings' + (productId ? ('?product_id=' + productId) : ''));
			if (state.bookingsModal && state.bookingsModal.productId === (productId || 0)) {
				state.bookingsModal.loading = false;
				state.bookingsModal.data = res;
				if (res.today) {
					state.bookingsModal.month = res.today.slice(0, 7);
					state.bookingsModal.form.date_from = res.today;
					state.bookingsModal.form.date_to = res.today;
				}
				renderBookingsModal();
			}
		} catch (e) {
			toast(e.message, 'err');
			if (state.bookingsModal) {
				state.bookingsModal.loading = false;
				renderBookingsModal();
			}
		}
	}

	function shiftYm(ym, delta) {
		let y = parseInt(ym.slice(0, 4), 10);
		let m = parseInt(ym.slice(5, 7), 10) + delta;
		if (m < 1) { m = 12; y--; }
		else if (m > 12) { m = 1; y++; }
		return `${y}-${String(m).padStart(2, '0')}`;
	}

	function renderBookingsCalendar(m) {
		const d = m.data;
		const cal = d && d.calendar;
		if (!cal) return '';
		const ym = m.month || d.today.slice(0, 7);
		const y = parseInt(ym.slice(0, 4), 10);
		const mo = parseInt(ym.slice(5, 7), 10);
		const daysInMonth = new Date(Date.UTC(y, mo, 0)).getUTCDate();
		const firstDow = (new Date(Date.UTC(y, mo - 1, 1)).getUTCDay() + 6) % 7;
		const max = Math.max(1, cal.max || 1);
		const freeMap = cal.free || {};
		const retSet = new Set(cal.ret || []);
		const openSet = new Set((d.special_days && d.special_days.open) || []);
		const closedSet = new Set((d.special_days && d.special_days.closed) || []);

		let cells = '';
		for (let i = 0; i < firstDow; i++) cells += '<span></span>';
		for (let day = 1; day <= daysInMonth; day++) {
			const ymd = `${ym}-${String(day).padStart(2, '0')}`;
			const isPast = ymd < d.today;
			const dow = (new Date(Date.UTC(y, mo - 1, day)).getUTCDay() + 6) % 7;
			const isClosed = closedSet.has(ymd) || (dow >= 5 && !openSet.has(ymd));
			const free = Object.prototype.hasOwnProperty.call(freeMap, ymd) ? freeMap[ymd] : max;
			const isRet = retSet.has(ymd);
			let cls = 'ic-cal-day';
			if (isPast) cls += ' past';
			else if (free <= 0) cls += ' full';
			else if (free < max) cls += ' part';
			else if (isClosed) cls += ' we';
			if (m.selectedDate === ymd) cls += ' sel';
			const freeLbl = isPast ? '' : (max > 1 ? `${free}/${max}` : (free > 0 ? 'своб.' : 'занят'));
			cells += `<button type="button" class="${cls}" data-bact="cal-day" data-date="${ymd}" ${isPast ? 'disabled' : ''} title="${esc(ymd + (isRet ? ' · утренний возврат (выдача с 13:00)' : ''))}">
				${isRet && !isPast ? '<span class="ret-dot">↩</span>' : ''}
				<span class="dn">${day}</span>
				<span class="df">${freeLbl}</span>
			</button>`;
		}

		return `<div class="ic-cal-box">
			<div class="ic-cal-head">
				<button type="button" class="ic-btn sm icon" data-bact="cal-prev">‹</button>
				<b>${RU_MONTHS[mo - 1]} ${y}</b>
				<button type="button" class="ic-btn sm icon" data-bact="cal-next">›</button>
			</div>
			<div class="ic-cal-weekdays">${RU_WD.map((w) => `<span>${w}</span>`).join('')}</div>
			<div class="ic-cal-days">${cells}</div>
			<div class="ic-cal-legend">
				<span><i style="background:#fff"></i>Свободно</span>
				<span><i style="background:var(--ic-warn-soft)"></i>Частично</span>
				<span><i style="background:var(--ic-err-soft)"></i>Занято</span>
				<span><i style="background:#f1f5f9"></i>Выходной</span>
				<span><b style="color:var(--ic-acc)">↩</b> Возврат утром</span>
			</div>
		</div>`;
	}

	function renderBookingCard(b, showProdTitle) {
		const timeIn = b.t_from ? ` ${b.t_from}` : '';
		const timeOut = b.t_to ? ` ${b.t_to}` : '';
		const range = `${fmtDateRu(b.date_from)}${timeIn} → ${fmtDateRu(b.date_to)}${timeOut}`;
		if (b.is_block) {
			return `<div class="ic-book-card block">
				<div class="ic-book-top">
					<div>
						<span class="ic-pill warn">Снято вручную</span>
						${showProdTitle || b.via_component ? `<b>${esc(b.product_title)}</b>` : ''}
						<span class="ic-pill">${b.qty} шт.</span>
					</div>
					<button type="button" class="ic-btn sm" data-bact="unblock" data-id="${b.id}">↩ Вернуть на сайт</button>
				</div>
				<div class="ic-hint" style="color:var(--ic-ink);font-weight:600">${esc(range)}</div>
				${b.via_component ? `<div class="ic-hint">Закрывает комплект через входящий прибор</div>` : ''}
			</div>`;
		}
		const stCls = (b.returned_at || b.order_status === 'completed') ? 'ok' : (b.issued_at ? 'book' : 'warn');
		return `<div class="ic-book-card order">
			<div class="ic-book-top">
				<div>
					<span class="ic-pill ${stCls}">Заказ №${b.order_id} · ${esc(b.order_status_label || b.order_status || '')}</span>
					${showProdTitle || b.via_component ? `<b>${esc(b.product_title)}</b>` : ''}
					<span class="ic-pill">${b.qty} шт.</span>
				</div>
				<div class="ic-nav">
					${b.invoice_url ? `<a class="ic-btn sm" href="${esc(b.invoice_url)}" target="_blank" rel="noopener">Счёт ↗</a>` : ''}
					${b.order_url ? `<a class="ic-btn sm soft" href="${esc(b.order_url)}" target="_blank" rel="noopener">Открыть заказ ↗</a>` : ''}
				</div>
			</div>
			<div class="ic-hint" style="color:var(--ic-ink);font-weight:600">${esc(range)}</div>
			<div class="ic-hint">
				${b.pickup_name ? `Заберёт: <b>${esc(b.pickup_name)}</b> · ` : ''}
				${b.customer_phone ? `${esc(b.customer_phone)} · ` : ''}
				${b.customer_email ? esc(b.customer_email) : ''}
				${b.total ? ` · <b>${fmtEur(b.total)}</b>` : ''}
			</div>
			${b.via_component ? `<div class="ic-hint">Влияет через компонент: ${esc((b.components || []).join(', '))}</div>` : ''}
		</div>`;
	}

	function renderBookingsModal() {
		let el = document.getElementById('ic-bookings-backdrop');
		if (!state.bookingsModal) {
			if (el) el.remove();
			return;
		}
		if (!el) {
			el = document.createElement('div');
			el.id = 'ic-bookings-backdrop';
			el.className = 'ic-backdrop';
			el.style.zIndex = '100220';
			document.body.appendChild(el);
		}
		const prevBody = el.querySelector('.ic-book-body');
		const prevScroll = prevBody && el.dataset.pid === String(state.bookingsModal.productId) ? prevBody.scrollTop : 0;
		el.dataset.pid = String(state.bookingsModal.productId);

		const m = state.bookingsModal;
		const d = m.data;
		const cal = d && d.calendar;
		const allBookings = (d && d.bookings) || [];
		const list = m.selectedDate
			? allBookings.filter((b) => b.date_from <= m.selectedDate && b.date_to >= m.selectedDate)
			: allBookings;

		let bodyHtml = '<div class="ic-empty">Загрузка календаря и броней…</div>';
		if (!m.loading && d) {
			const showProd = !m.productId;
			const listHtml = `<div>
				<div class="ic-sec-h" style="margin-bottom:8px">
					<span>${m.selectedDate ? `Брони на ${fmtDateRu(m.selectedDate)}` : `Активные и будущие брони (${list.length})`}</span>
					${m.selectedDate ? '<button type="button" class="ic-btn sm" data-bact="clear-date">Показать все</button>' : ''}
				</div>
				<div class="ic-book-list">
					${list.length ? list.map((b) => renderBookingCard(b, showProd)).join('') : '<div class="ic-sec ic-empty" style="padding:22px">Броней и снятий нет.</div>'}
				</div>
			</div>`;

			if (cal) {
				const prod = state.products.find((x) => x.id === m.productId);
				const maxUnits = prod ? Math.max(1, prod.units || 1) : Math.max(1, cal.max || 1);
				const blockFormHtml = cal.is_kit
					? `<div class="ic-alert info">🧩 Это комплект. Чтобы закрыть даты вручную, снимите с сайта нужный прибор из состава: ${(cal.components || []).map((c) => `<b>${esc(c.title)}</b> (${c.need} из ${c.units} шт.)`).join(', ') || 'компоненты'}.</div>`
					: `<div class="ic-sec">
						<div class="ic-sec-h" style="margin-bottom:10px">
							<span>Снять прибор с сайта вручную</span>
							<span class="ic-hint">Видно в Telegram в «Снятые»</span>
						</div>
						<div class="ic-block-form">
							<div class="ic-field">
								<label>Штук (макс ${maxUnits})</label>
								<input type="number" min="1" max="${maxUnits}" step="1" data-bf="qty" value="${esc(m.form.qty)}">
							</div>
							<div class="ic-field">
								<label>С даты</label>
								<input type="date" min="${esc(d.today)}" data-bf="date_from" value="${esc(m.form.date_from)}">
							</div>
							<div class="ic-field">
								<label>Время с</label>
								<select data-bf="t_from">${timeSelectOptions(m.form.t_from)}</select>
							</div>
							<div class="ic-field">
								<label>По дату</label>
								<input type="date" min="${esc(m.form.date_from || d.today)}" data-bf="date_to" value="${esc(m.form.date_to)}">
							</div>
							<div class="ic-field">
								<label>Время до</label>
								<select data-bf="t_to">${timeSelectOptions(m.form.t_to)}</select>
							</div>
						</div>
						<div style="margin-top:10px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
							<span class="ic-hint">Нажмите дату в календаре слева или выберите период вручную</span>
							<button type="button" class="ic-btn primary sm" data-bact="add-block" ${m.saving ? 'disabled' : ''}>${m.saving ? 'Сохраняю…' : 'Снять с сайта'}</button>
						</div>
					</div>`;

				bodyHtml = `${blockFormHtml}
				<div class="ic-book-grid">
					${renderBookingsCalendar(m)}
					${listHtml}
				</div>`;
			} else {
				bodyHtml = listHtml;
			}
		}

		el.innerHTML = `<div class="ic-book-modal">
			<div class="ic-d-head">
				<div>
					<h3 class="ic-d-title">${m.productId ? `📅 Календарь и брони: ${esc(m.title)}` : '📅 Все активные брони и снятия'}</h3>
					${cal ? `<div class="ic-meta-line"><span>Доступно максимум: <b>${cal.max}</b> шт.</span>${cal.is_kit ? '<span class="ic-pill kit">Комплект</span>' : ''}</div>` : ''}
				</div>
				<div class="ic-nav">
					<button type="button" class="ic-btn sm" data-bact="refresh">🔄 Обновить</button>
					<button type="button" class="ic-btn icon" data-bact="close" title="Закрыть">✕</button>
				</div>
			</div>
			<div class="ic-book-body">${bodyHtml}</div>
		</div>`;
		const newBody = el.querySelector('.ic-book-body');
		if (newBody && prevScroll) newBody.scrollTop = prevScroll;
	}

	async function createBlock() {
		const m = state.bookingsModal;
		if (!m || m.saving) return;
		m.saving = true;
		renderBookingsModal();
		try {
			const res = await api('/blocks', {
				method: 'POST',
				body: {
					product_id: m.productId,
					view_product_id: m.productId,
					qty: parseInt(m.form.qty, 10) || 1,
					date_from: m.form.date_from,
					date_to: m.form.date_to,
					t_from: m.form.t_from,
					t_to: m.form.t_to,
				},
			});
			m.data = res;
			m.saving = false;
			applyBookingCounts(res.booking_counts);
			render();
			toast('Прибор снят с сайта на выбранные даты', 'ok');
		} catch (e) {
			m.saving = false;
			renderBookingsModal();
			toast(e.message, 'err');
		}
	}

	async function deleteBlock(blockId) {
		const m = state.bookingsModal;
		if (!m) return;
		try {
			const res = await api('/blocks/' + blockId + '/delete', {
				method: 'POST',
				body: { product_id: m.productId },
			});
			m.data = res;
			applyBookingCounts(res.booking_counts);
			render();
			toast('Снятие отменено — прибор снова на сайте', 'ok');
		} catch (e) {
			toast(e.message, 'err');
		}
	}

	function attachPhotoToDrawer(id, url) {
		if (!state.drawer) return;
		const p = state.drawer.data;
		if (!p.thumb_id || !p.main_image) {
			p.thumb_id = id;
			p.main_image = { id, url };
		} else if (p.main_image.id !== id && !(p.gallery || []).some((g) => g.id === id)) {
			p.gallery = (p.gallery || []).concat([{ id, url }]);
		}
		state.drawer.dirty = true;
	}

	async function uploadFiles(files) {
		if (!files || !files.length || !state.drawer) return;
		for (const f of files) {
			const fd = new FormData();
			fd.append('file', f);
			try {
				toast('Загружаю ' + f.name + '…', 'ok');
				const res = await api('/upload', { method: 'POST', body: fd });
				attachPhotoToDrawer(res.id, res.url || res.thumb);
				renderDrawer();
				toast('Фото загружено: ' + f.name, 'ok');
			} catch (e) {
				toast(e.message, 'err');
			}
		}
	}

	/* ---------- Сохранение и действия ---------- */
	async function saveDrawer() {
		if (!state.drawer || state.drawer.saving) return;
		const p = state.drawer.data;
		if (!p.title || !p.title.trim()) {
			toast('Укажите название прибора или комплекта', 'err');
			return;
		}
		state.drawer.saving = true;
		renderDrawer();
		try {
			const payload = {
				title: p.title,
				slug: p.slug,
				sku: p.sku,
				status: p.status,
				is_kit: p.is_kit,
				kit_items: p.kit_items,
				kit_discount: num(p.kit_discount),
				price_first: num(p.price_first),
				price_next: num(p.price_next),
				price_week: num(p.price_week),
				price_month: num(p.price_month),
				deposit: num(p.deposit),
				units: Math.max(1, parseInt(p.units, 10) || 1),
				cat_ids: p.cat_ids || [],
				thumb_id: p.main_image ? p.main_image.id : (p.thumb_id || 0),
				gallery_ids: (p.gallery || []).map((g) => g.id),
				lv_content: p.lv_content,
				i18n: p.i18n,
			};
			const saved = p.id
				? await api('/products/' + p.id, { method: 'POST', body: payload })
				: await api('/products', { method: 'POST', body: payload });

			const idx = state.products.findIndex((x) => x.id === saved.id);
			if (idx >= 0) state.products[idx] = saved;
			else state.products.unshift(saved);

			if (!p.id) {
				// Обновим подсказку следующего SKU
				bootstrap(true);
			}
			state.drawer.data = saved;
			state.drawer.dirty = false;
			state.drawer.saving = false;
			render();
			toast('Сохранено и обновлено на сайте', 'ok');
		} catch (e) {
			state.drawer.saving = false;
			renderDrawer();
			toast(e.message, 'err');
		}
	}

	async function quickStatus(id, checked) {
		const p = state.products.find((x) => x.id === id);
		if (!p) return;
		const prev = p.status;
		p.status = checked ? 'publish' : 'draft';
		render();
		try {
			const updated = await api('/products/' + id, {
				method: 'POST',
				body: { title: p.title, status: p.status, quick_status_only: true },
			});
			const idx = state.products.findIndex((x) => x.id === id);
			if (idx >= 0) state.products[idx] = updated;
			render();
			toast(checked ? 'Опубликован на сайте' : 'Скрыт с сайта', 'ok');
		} catch (e) {
			p.status = prev;
			render();
			toast(e.message, 'err');
		}
	}

	async function saveBulk() {
		const items = Object.entries(state.dirtyBulk).map(([id, d]) => Object.assign({ id: parseInt(id, 10) }, d));
		if (!items.length) return;
		try {
			const res = await api('/bulk-prices', { method: 'POST', body: { items } });
			if (Array.isArray(res.products) && res.products.length) {
				for (const srv of res.products) {
					const idx = state.products.findIndex((x) => x.id === srv.id);
					if (idx >= 0) state.products[idx] = srv;
				}
			} else {
				for (const it of items) {
					const p = state.products.find((x) => x.id === it.id);
					if (p) Object.assign(p, it);
				}
			}
			state.dirtyBulk = {};
			render();
			toast('Цены обновлены (' + items.length + ' поз.)', 'ok');
		} catch (e) {
			toast(e.message, 'err');
		}
	}

	async function duplicateProduct(id) {
		try {
			const created = await api('/products/' + id + '/duplicate', { method: 'POST' });
			state.products.unshift(created);
			render();
			toast('Создана копия (в черновиках)', 'ok');
			openEditor(created.id, created.is_kit);
		} catch (e) {
			toast(e.message, 'err');
		}
	}

	async function trashProduct(id) {
		const p = state.products.find((x) => x.id === id);
		if (!p) return;
		let warn = `Переместить «${p.title}» в корзину?\nТовар исчезнет с сайта, при необходимости его можно восстановить.`;
		if (p.in_kits && p.in_kits.length) {
			warn += `\n\nВнимание: прибор входит в комплекты (${p.in_kits.map((k) => k.title).join(', ')}).`;
		}
		if (!confirm(warn)) return;
		try {
			await api('/products/' + id + '/trash', { method: 'POST' });
			p.status = 'trash';
			if (state.drawer && state.drawer.data.id === id) state.drawer = null;
			render();
			toast('Перемещено в корзину', 'ok');
		} catch (e) {
			toast(e.message, 'err');
		}
	}

	async function restoreProduct(id) {
		try {
			await api('/products/' + id + '/restore', { method: 'POST' });
			const p = state.products.find((x) => x.id === id);
			if (p) p.status = 'draft';
			if (state.drawer && state.drawer.data.id === id) state.drawer.data.status = 'draft';
			render();
			toast('Восстановлено в черновики', 'ok');
		} catch (e) {
			toast(e.message, 'err');
		}
	}

	async function purgeProduct(id) {
		const p = state.products.find((x) => x.id === id);
		if (!confirm(`Удалить «${p ? p.title : id}» навсегда? Отменить это действие нельзя.`)) return;
		try {
			await api('/products/' + id + '/purge', { method: 'POST' });
			state.products = state.products.filter((x) => x.id !== id);
			if (state.drawer && state.drawer.data.id === id) state.drawer = null;
			render();
			toast('Товар удалён навсегда', 'ok');
		} catch (e) {
			toast(e.message, 'err');
		}
	}

	/* ---------- Обработчики событий ---------- */
	root.addEventListener('click', (e) => {
		const btn = e.target.closest('[data-act]');
		if (!btn) return;
		const act = btn.dataset.act;
		const id = parseInt(btn.dataset.id || '0', 10);
		if (act === 'filter') { state.filter = btn.dataset.val; render(); }
		else if (act === 'clear-search') { state.search = ''; render(); document.getElementById('ic-search')?.focus(); }
		else if (act === 'toggle-fs') {
			state.fullscreen = !state.fullscreen;
			document.body.classList.toggle('ivs-cat-fs', state.fullscreen);
			localStorage.setItem('ivs_cat_fs', state.fullscreen ? '1' : '0');
			render();
		}
		else if (act === 'new-inst') openEditor(0, false);
		else if (act === 'new-kit') openEditor(0, true);
		else if (act === 'edit') openEditor(id);
		else if (act === 'bookings') openBookingsModal(id);
		else if (act === 'all-bookings') openBookingsModal(0);
		else if (act === 'duplicate') duplicateProduct(id);
		else if (act === 'trash') trashProduct(id);
		else if (act === 'restore') restoreProduct(id);
		else if (act === 'purge') purgeProduct(id);
		else if (act === 'bulk-cancel') { state.dirtyBulk = {}; render(); }
		else if (act === 'bulk-save') saveBulk();
		else if (act === 'bulk-calc') {
			const p = state.products.find((x) => x.id === id);
			if (!p) return;
			const cur = Object.assign({}, p, state.dirtyBulk[id] || {});
			const nxt = num(cur.price_next);
			cur.price_week = round2(4 * nxt);
			cur.price_month = round2(16 * nxt);
			state.dirtyBulk[id] = cur;
			render();
		}
	});

	root.addEventListener('input', (e) => {
		if (e.target.id === 'ic-search') {
			state.search = e.target.value;
			const pos = e.target.selectionStart;
			render();
			const inp = document.getElementById('ic-search');
			if (inp) { inp.focus(); inp.setSelectionRange(pos, pos); }
			return;
		}
		if (e.target.dataset.bulk) {
			const id = parseInt(e.target.dataset.id, 10);
			const field = e.target.dataset.bulk;
			const p = state.products.find((x) => x.id === id);
			if (!p) return;
			const cur = Object.assign({}, state.dirtyBulk[id] || {
				price_first: p.price_first, price_next: p.price_next,
				price_week: p.price_week, price_month: p.price_month,
				deposit: p.deposit, units: p.units, status: p.status,
			});
			cur[field] = e.target.type === 'checkbox' ? (e.target.checked ? 'publish' : 'draft') : e.target.value;
			state.dirtyBulk[id] = cur;
			const tr = e.target.closest('tr');
			if (tr) tr.classList.add('dirty');
			// Обновляем плавающую кнопку без полного перерендера (чтобы фокус не терялся)
			let bar = root.querySelector('.ic-bulk-bar');
			const cnt = Object.keys(state.dirtyBulk).length;
			if (!bar) render();
			else bar.querySelector('b').textContent = String(cnt);
		}
	});

	root.addEventListener('change', (e) => {
		const act = e.target.dataset.act;
		if (act === 'filter-cat') { state.catId = parseInt(e.target.value, 10) || 0; render(); }
		else if (act === 'sort') { state.sort = e.target.value; render(); }
		else if (act === 'toggle-bulk') { state.bulkMode = e.target.checked; render(); }
		else if (act === 'quick-status') quickStatus(parseInt(e.target.dataset.id, 10), e.target.checked);
		else if (e.target.dataset.bulk === 'status') {
			const id = parseInt(e.target.dataset.id, 10);
			const p = state.products.find((x) => x.id === id);
			if (!p) return;
			const cur = Object.assign({}, state.dirtyBulk[id] || {
				price_first: p.price_first, price_next: p.price_next,
				price_week: p.price_week, price_month: p.price_month,
				deposit: p.deposit, units: p.units, status: p.status,
			});
			cur.status = e.target.checked ? 'publish' : 'draft';
			state.dirtyBulk[id] = cur;
			render();
		}
	});

	/* События внутри Drawer, Media Modal и Bookings Modal (на document.body) */
	document.body.addEventListener('click', (e) => {
		// Закрытие по клику на фон
		if (e.target.id === 'ic-drawer-backdrop') { closeDrawer(); return; }
		if (e.target.id === 'ic-media-backdrop') { state.mediaModal = null; renderMediaModal(); return; }
		if (e.target.id === 'ic-bookings-backdrop') { state.bookingsModal = null; renderBookingsModal(); return; }

		const bbtn = e.target.closest('[data-bact]');
		if (bbtn && state.bookingsModal) {
			const ba = bbtn.dataset.bact;
			const bm = state.bookingsModal;
			if (ba === 'close') { state.bookingsModal = null; renderBookingsModal(); }
			else if (ba === 'refresh') openBookingsModal(bm.productId);
			else if (ba === 'cal-prev') { bm.month = shiftYm(bm.month, -1); renderBookingsModal(); }
			else if (ba === 'cal-next') { bm.month = shiftYm(bm.month, 1); renderBookingsModal(); }
			else if (ba === 'clear-date') { bm.selectedDate = ''; renderBookingsModal(); }
			else if (ba === 'add-block') createBlock();
			else if (ba === 'unblock') deleteBlock(parseInt(bbtn.dataset.id, 10));
			else if (ba === 'cal-day') {
				const dt = bbtn.dataset.date;
				bm.selectedDate = bm.selectedDate === dt ? '' : dt;
				if (bm.data && bm.data.calendar && !bm.data.calendar.is_kit) {
					if (!bm.pickStep || dt < bm.form.date_from) {
						bm.form.date_from = dt;
						bm.form.date_to = dt;
						bm.pickStep = 1;
					} else {
						bm.form.date_to = dt;
						bm.pickStep = 0;
					}
				}
				renderBookingsModal();
			}
			return;
		}

		const mbtn = e.target.closest('[data-mact]');
		if (mbtn && state.mediaModal) {
			const ma = mbtn.dataset.mact;
			if (ma === 'close') { state.mediaModal = null; renderMediaModal(); }
			else if (ma === 'search') { state.mediaModal.search = (document.getElementById('ic-media-q')?.value || ''); loadMedia(1); }
			else if (ma === 'prev') loadMedia(state.mediaModal.page - 1);
			else if (ma === 'next') loadMedia(state.mediaModal.page + 1);
			else if (ma === 'pick') {
				attachPhotoToDrawer(parseInt(mbtn.dataset.id, 10), mbtn.dataset.url);
				state.mediaModal = null;
				renderMediaModal();
				renderDrawer();
			}
			return;
		}

		const dbtn = e.target.closest('[data-dact]');
		if (!dbtn || !state.drawer) return;
		const da = dbtn.dataset.dact;
		const p = state.drawer.data;
		const l = state.drawer.langTab;

		if (da === 'close') closeDrawer();
		else if (da === 'save') saveDrawer();
		else if (da === 'open-bookings') openBookingsModal(p.id);
		else if (da === 'open-media') openMediaModal();
		else if (da === 'lang') { state.drawer.langTab = dbtn.dataset.lang; renderDrawer(); }
		else if (da === 'toggle-lv-mode') {
			if (!state.drawer.lvHtmlMode) {
				p.lv_content.html = buildLvHtml(p.lv_content.specs, p.lv_content.kit);
				state.drawer.lvHtmlMode = true;
				p.lv_content.mode = 'html';
			} else {
				const parsed = parseLvHtml(p.lv_content.html);
				if (!parsed.clean && !confirm('В HTML есть нестандартные теги. При переключении на список строк разметка упростится. Продолжить?')) {
					return;
				}
				p.lv_content.specs = parsed.specs;
				p.lv_content.kit = parsed.kit;
				state.drawer.lvHtmlMode = false;
				p.lv_content.mode = 'lines';
			}
			renderDrawer();
		}
		else if (da === 'calc-week-month') {
			const nxt = num(p.price_next);
			p.price_week = round2(4 * nxt);
			p.price_month = round2(16 * nxt);
			state.drawer.dirty = true;
			renderDrawer();
			toast('Неделя (×4) и месяц (×16) рассчитаны', 'ok');
		}
		else if (da === 'calc-deposit') {
			const buy = num(state.drawer.buyPrice);
			p.deposit = buy >= 500 ? Math.min(200, Math.round(buy * 0.15)) : 0;
			state.drawer.dirty = true;
			renderDrawer();
		}
		else if (da === 'calc-kit-price') {
			const parts = parseKitItems(p.kit_items);
			let sumF = 0, sumN = 0;
			for (const kp of parts) {
				const found = state.products.find((x) => !x.is_kit && x.title.toLowerCase() === kp.title.toLowerCase());
				if (found) { sumF += kp.qty * num(found.price_first); sumN += kp.qty * num(found.price_next); }
			}
			if (sumF <= 0) { toast('Сначала добавьте приборы в комплект', 'err'); return; }
			p.price_first = roundHalf(sumF * 0.9);
			p.price_next = roundHalf(sumN * 0.9);
			p.price_week = round2(4 * p.price_next);
			p.price_month = round2(16 * p.price_next);
			p.kit_discount = round2(Math.max(0, sumF - p.price_first));
			state.drawer.dirty = true;
			renderDrawer();
			toast('Цена комплекта рассчитана (−10%)', 'ok');
		}
		else if (da === 'kit-add') {
			const sel = document.getElementById('ic-kit-add-sel');
			const val = sel ? sel.value : '';
			if (!val) return;
			const parts = parseKitItems(p.kit_items);
			const ex = parts.find((x) => x.title.toLowerCase() === val.toLowerCase());
			if (ex) ex.qty++; else parts.push({ title: val, qty: 1 });
			p.kit_items = serializeKitItems(parts);
			state.drawer.dirty = true;
			renderDrawer();
		}
		else if (da === 'kit-qty') {
			const idx = parseInt(dbtn.dataset.idx, 10);
			const delta = parseInt(dbtn.dataset.delta, 10);
			const parts = parseKitItems(p.kit_items);
			if (parts[idx]) {
				parts[idx].qty = Math.max(1, parts[idx].qty + delta);
				p.kit_items = serializeKitItems(parts);
				state.drawer.dirty = true;
				renderDrawer();
			}
		}
		else if (da === 'kit-rm') {
			const idx = parseInt(dbtn.dataset.idx, 10);
			const parts = parseKitItems(p.kit_items);
			parts.splice(idx, 1);
			p.kit_items = serializeKitItems(parts);
			state.drawer.dirty = true;
			renderDrawer();
		}
		else if (da === 'ph-main') {
			const pid = parseInt(dbtn.dataset.ph, 10);
			const picked = (p.gallery || []).find((g) => g.id === pid);
			if (picked) {
				const oldMain = p.main_image;
				p.gallery = (p.gallery || []).filter((g) => g.id !== pid);
				if (oldMain && oldMain.id) p.gallery.unshift(oldMain);
				p.main_image = { id: picked.id, url: picked.url };
				p.thumb_id = picked.id;
				state.drawer.dirty = true;
				renderDrawer();
			}
		}
		else if (da === 'ph-left') {
			const pid = parseInt(dbtn.dataset.ph, 10);
			const idx = (p.gallery || []).findIndex((g) => g.id === pid);
			if (idx > 0) {
				const tmp = p.gallery[idx - 1];
				p.gallery[idx - 1] = p.gallery[idx];
				p.gallery[idx] = tmp;
				state.drawer.dirty = true;
				renderDrawer();
			}
		}
		else if (da === 'ph-del') {
			const pid = parseInt(dbtn.dataset.ph, 10);
			if (p.main_image && p.main_image.id === pid) {
				const next = (p.gallery || []).shift();
				p.main_image = next ? { id: next.id, url: next.url } : null;
				p.thumb_id = next ? next.id : 0;
			} else {
				p.gallery = (p.gallery || []).filter((g) => g.id !== pid);
			}
			state.drawer.dirty = true;
			renderDrawer();
		}
		else if (da === 'faq-add') {
			p.i18n[l].faqs = (p.i18n[l].faqs || []).concat([['', '']]);
			state.drawer.dirty = true;
			state.drawer.seoOpen = true;
			renderDrawer();
		}
		else if (da === 'faq-rm') {
			const idx = parseInt(dbtn.dataset.idx, 10);
			p.i18n[l].faqs.splice(idx, 1);
			state.drawer.dirty = true;
			state.drawer.seoOpen = true;
			renderDrawer();
		}
		else if (da === 'trash') trashProduct(p.id);
		else if (da === 'restore') restoreProduct(p.id);
		else if (da === 'purge') purgeProduct(p.id);
	});

	function syncDrawerLiveUi() {
		if (!state.drawer) return;
		const p = state.drawer.data;
		const dirtyEl = document.querySelector('#ic-drawer-backdrop .ic-d-dirty');
		if (dirtyEl) dirtyEl.textContent = state.drawer.dirty ? '● Есть несохранённые правки' : 'Все изменения сохранены';
		const prevEl = document.querySelector('#ic-drawer-backdrop .ic-price-preview');
		if (prevEl) {
			const ex1 = calcRentPrice(p, 1);
			const ex3 = calcRentPrice(p, 3);
			const ex7 = calcRentPrice(p, 7);
			prevEl.innerHTML = `Клиент увидит (без PVN / с PVN 21%): 1 день — <b>${fmtEur(ex1)}</b> (${fmtEur(round2(ex1 * 1.21))}) · 3 дня — <b>${fmtEur(ex3)}</b> (${fmtEur(round2(ex3 * 1.21))}) · 7 дней — <b>${fmtEur(ex7)}</b> (${fmtEur(round2(ex7 * 1.21))})`;
		}
	}

	document.body.addEventListener('input', (e) => {
		const el = e.target;
		if (el.dataset && el.dataset.bf && state.bookingsModal) {
			state.bookingsModal.form[el.dataset.bf] = el.value;
			if (el.dataset.bf === 'date_from') {
				const toInp = document.querySelector('#ic-bookings-backdrop [data-bf="date_to"]');
				if (toInp) toInp.min = el.value;
				if (state.bookingsModal.form.date_to < el.value) {
					state.bookingsModal.form.date_to = el.value;
					if (toInp) toInp.value = el.value;
				}
			}
			return;
		}
		if (!state.drawer) return;
		const p = state.drawer.data;
		const l = state.drawer.langTab;
		if (el.dataset.df) {
			const k = el.dataset.df;
			if (k === 'buyPrice') { state.drawer.buyPrice = el.value; return; }
			p[k] = el.value;
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		} else if (el.dataset.di18n) {
			const k = el.dataset.di18n;
			if (k === 'usage_points') p.i18n[l][k] = el.value.split('\n');
			else {
				p.i18n[l][k] = el.value;
				if (k === 'short') p.i18n[l].overview = el.value;
			}
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		} else if (el.dataset.dspecs) {
			const lines = el.value.split('\n');
			if (l === 'lv') p.lv_content.specs = lines;
			else p.i18n[l].specs = lines;
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		} else if (el.dataset.dkit) {
			if (l === 'lv') p.lv_content.kit = el.value;
			else p.i18n[l].kit = el.value;
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		} else if (el.dataset.dlv === 'html') {
			p.lv_content.html = el.value;
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		} else if (el.dataset.dfaqQ !== undefined) {
			const i = parseInt(el.dataset.dfaqQ, 10);
			p.i18n[l].faqs[i][0] = el.value;
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		} else if (el.dataset.dfaqA !== undefined) {
			const i = parseInt(el.dataset.dfaqA, 10);
			p.i18n[l].faqs[i][1] = el.value;
			state.drawer.dirty = true;
			syncDrawerLiveUi();
		}
	});

	document.body.addEventListener('change', (e) => {
		const el = e.target;
		if (el.dataset && el.dataset.bf && state.bookingsModal) {
			state.bookingsModal.form[el.dataset.bf] = el.value;
			if (el.dataset.bf === 'date_from') {
				const toInp = document.querySelector('#ic-bookings-backdrop [data-bf="date_to"]');
				if (toInp) toInp.min = el.value;
				if (state.bookingsModal.form.date_to < el.value) {
					state.bookingsModal.form.date_to = el.value;
					if (toInp) toInp.value = el.value;
				}
			}
			return;
		}
		if (el.id === 'ic-file-input') {
			uploadFiles(Array.from(el.files || []));
			el.value = '';
			return;
		}
		if (!state.drawer) return;
		const p = state.drawer.data;
		if (el.dataset.df === 'status') {
			p.status = el.checked ? 'publish' : 'draft';
			state.drawer.dirty = true;
			renderDrawer();
		} else if (el.dataset.dcat) {
			const cid = parseInt(el.dataset.dcat, 10);
			p.cat_ids = p.cat_ids || [];
			if (el.checked && !p.cat_ids.includes(cid)) p.cat_ids.push(cid);
			if (!el.checked) p.cat_ids = p.cat_ids.filter((x) => x !== cid);
			state.drawer.dirty = true;
			renderDrawer();
		}
	});

	document.body.addEventListener('toggle', (e) => {
		if (e.target.dataset && e.target.dataset.dact === 'seo-details' && state.drawer) {
			state.drawer.seoOpen = e.target.open;
		}
	}, true);

	// Drag & drop фото прямо на зону в редакторе
	document.body.addEventListener('dragover', (e) => {
		const dz = e.target.closest('#ic-dropzone');
		if (dz) { e.preventDefault(); dz.classList.add('over'); }
	});
	document.body.addEventListener('dragleave', (e) => {
		const dz = e.target.closest('#ic-dropzone');
		if (dz) dz.classList.remove('over');
	});
	document.body.addEventListener('drop', (e) => {
		const dz = e.target.closest('#ic-dropzone');
		if (dz) {
			e.preventDefault();
			dz.classList.remove('over');
			uploadFiles(Array.from(e.dataTransfer.files || []));
		}
	});

	// Горячие клавиши: Esc закрывает окно, / ставит фокус на поиск, Enter в поиске медиатеки запускает поиск
	document.addEventListener('keydown', (e) => {
		if (e.key === 'Enter' && e.target && e.target.id === 'ic-media-q' && state.mediaModal) {
			e.preventDefault();
			state.mediaModal.search = e.target.value || '';
			loadMedia(1);
			return;
		}
		if (e.key === 'Escape') {
			if (state.mediaModal) { state.mediaModal = null; renderMediaModal(); }
			else if (state.bookingsModal) { state.bookingsModal = null; renderBookingsModal(); }
			else if (state.drawer) closeDrawer();
		} else if (e.key === '/' && !state.drawer && !state.mediaModal && !state.bookingsModal && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
			e.preventDefault();
			document.getElementById('ic-search')?.focus();
		}
	});

	/* ---------- Инициализация ---------- */
	async function bootstrap(silent = false) {
		try {
			const res = await api('/bootstrap');
			state.products = res.products || [];
			state.categories = res.categories || [];
			state.nextSku = res.next_sku || state.nextSku;
			if (!silent) render();
		} catch (e) {
			if (!silent) {
				root.innerHTML = `<div class="ivs-cat-boot" style="color:var(--ic-err)">Не удалось загрузить каталог: ${esc(e.message)}</div>`;
			}
		}
	}

	bootstrap();
})();
