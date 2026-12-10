// Přechody bez znovunačtení stránky. Server (Nette) zůstává stejný: Vue pošle tentýž GET nebo POST
// na tutéž adresu, jen s hlavičkami X-Requested-With a X-Backoffice-Page. Odpovědí je stránka
// (komponenta + data + shell) nebo {redirect: url} po uložení; cokoli jiného (Latte agenda,
// chybová stránka, soubor) se otevře normálně.
import { saveEditors } from './richText.js';
import { reactive } from 'vue';

// Stránky, které tahle sestava aplikace umí (nastaví App.vue).
export const knownPages = new Set();

export const app = reactive({
	// Verze aplikace načtená v prohlížeči (ze serveru při prvním načtení).
	bootVersion: null,
	page: null,
	// Každá nová stránka ze serveru = nové vykreslení (data komponent se berou z props znovu).
	version: 0,
	loading: false,
	// Formulář s neuloženými změnami: před odchodem se zeptat.
	dirty: false,
});

const HEADERS = {
	'X-Requested-With': 'XMLHttpRequest',
	'X-Backoffice-Page': '1',
	Accept: 'application/json',
};

export function isAppUrl(url) {
	return url.origin === window.location.origin && /\/r\//.test(url.pathname);
}

function leaveConfirmed() {
	if (!app.dirty) {
		return true;
	}

	if (!window.confirm('Máte neuložené změny. Opravdu odejít?')) {
		return false;
	}

	app.dirty = false;

	return true;
}

export async function visit(href, { method = 'GET', body = null, replace = false, keepScroll = false } = {}) {
	const url = new URL(href, window.location.href);
	app.loading = true;
	let response;

	try {
		response = await fetch(url, { method, body, headers: HEADERS, credentials: 'same-origin' });
	} catch (error) {
		app.loading = false;
		window.alert('Server neodpověděl. Zkontrolujte připojení a zkuste to znovu.');

		return;
	}

	const type = response.headers.get('content-type') || '';

	if (!type.includes('application/json')) {
		// Chyba (403, 500) nebo stránka mimo Vue: otevřít ji normálně.
		window.location.href = response.url || url.href;

		return;
	}

	const data = await response.json();

	if (data.redirect) {
		app.dirty = false;
		await visit(data.redirect, { replace: replace && method === 'GET' });

		return;
	}

	// Bez komponenty (Latte agenda) nebo s jinou verzí aplikace (mezitím nasazeno): načíst celou stránku.
	if (!data.component || data.version !== app.bootVersion || !knownPages.has(data.component)) {
		app.dirty = false;
		window.location.href = response.url || url.href;

		return;
	}

	app.page = data;
	app.version++;
	app.loading = false;

	if (method === 'GET') {
		window.history[replace ? 'replaceState' : 'pushState']({ bo: true }, '', response.url);
	}

	if (!keepScroll && method === 'GET') {
		window.scrollTo(0, 0);
	}

	document.title = (data.shell.title ? data.shell.title + ' · ' : '') + data.shell.appTitle;
}

// Odkazy v aplikaci (i v HTML ze serveru, třeba tlačítka hlavičky) jdou přes visit().
document.addEventListener('click', (event) => {
	const link = event.target.closest('a[href]');

	if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
		return;
	}

	if (link.target && link.target !== '_self') {
		return;
	}

	if (link.hasAttribute('download') || link.hasAttribute('data-bo-native')) {
		return;
	}

	const url = new URL(link.href, window.location.href);

	if (!leaveConfirmed()) {
		event.preventDefault();

		return;
	}

	if (!isAppUrl(url)) {
		return;
	}

	event.preventDefault();
	// data-bo-keep-scroll: přechod uvnitř obrazovky (rozbalení řádku, přepnutí roku) — zůstat na místě.
	visit(url.href, { keepScroll: link.hasAttribute('data-bo-keep-scroll') });
});

// Formuláře: GET (filtr) = přechod na adresu s parametry, POST = odeslání bez znovunačtení.
// data-bo-confirm = potvrzení; formulář s data-bo-native se odešle normálně (soubory ke stažení).
document.addEventListener('submit', (event) => {
	const form = event.target;

	if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-bo-native')) {
		return;
	}

	const submitter = event.submitter;
	const confirmText = (submitter && submitter.dataset.boConfirm) || form.dataset.boConfirm;

	if (confirmText && !window.confirm(confirmText)) {
		event.preventDefault();

		return;
	}

	const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);

	if (!isAppUrl(url)) {
		return;
	}

	event.preventDefault();
	saveEditors();
	const data = new FormData(form, submitter || undefined);

	if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') {
		for (const [name, value] of data) {
			if (typeof value === 'string' && value !== '') {
				url.searchParams.set(name, value);
			}
		}

		visit(url.href);

		return;
	}

	visit(url.href, { method: 'POST', body: data, keepScroll: true });
});

window.addEventListener('popstate', () => {
	visit(window.location.href, { replace: true, keepScroll: true });
});

window.addEventListener('beforeunload', (event) => {
	if (app.dirty) {
		event.preventDefault();
		event.returnValue = '';
	}
});
