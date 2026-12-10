// Editor formátovaného textu dodaný aplikací (Backoffice\Resource\Form\RichTextEditor): skripty se
// načtou jednou za celou aplikaci, poslední nastaví window.BackofficeRichText = { init, save, destroy? }.
const loaded = {};

function loadScript(src) {
	loaded[src] ??= new Promise((resolve, reject) => {
		const script = document.createElement('script');
		const nonce = document.querySelector('script[nonce]');
		script.src = src;
		script.async = false;

		if (nonce?.nonce) {
			script.nonce = nonce.nonce;
		}

		script.onload = resolve;
		script.onerror = () => reject(new Error('Nenačetl se skript editoru: ' + src));
		document.head.appendChild(script);
	});

	return loaded[src];
}

export async function loadEditor(scripts) {
	for (const src of scripts) {
		await loadScript(src);
	}

	return window.BackofficeRichText ?? null;
}

// Obsah všech editorů zpátky do textarea (před odesláním formuláře).
export function saveEditors() {
	window.BackofficeRichText?.save?.();
}

// Editor nad textarea zrušit, když Vue pole zahodí (přechod na jinou stránku, nová data po uložení).
export function destroyEditor(textarea) {
	const api = window.BackofficeRichText;

	if (typeof api?.destroy === 'function') {
		api.destroy(textarea);
	} else if (textarea.id && window.tinymce?.get(textarea.id)) {
		window.tinymce.get(textarea.id).remove();
	}
}
