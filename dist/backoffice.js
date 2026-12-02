/*
 * liquiddesign/backoffice — chování shellu bez závislostí. Ručně psané, dokud nepřijde build.
 */
(function () {
	'use strict';

	var STORAGE_KEY = 'backoffice.sideCollapsed';
	var root = document.documentElement;
	var mobile = window.matchMedia('(max-width: 960px)');

	function readCollapsed() {
		try {
			return window.localStorage.getItem(STORAGE_KEY) === '1';
		} catch (e) {
			return false;
		}
	}

	function writeCollapsed(value) {
		try {
			window.localStorage.setItem(STORAGE_KEY, value ? '1' : '0');
		} catch (e) {
			// Bez úložiště se jen nepamatuje volba.
		}
	}

	if (readCollapsed()) {
		root.classList.add('bo-side-collapsed');
	}

	document.addEventListener('click', function (event) {
		var toggle = event.target.closest('[data-bo-toggle-side]');

		if (toggle) {
			if (mobile.matches) {
				root.classList.toggle('bo-side-open');
			} else {
				var collapsed = root.classList.toggle('bo-side-collapsed');
				writeCollapsed(collapsed);
				toggle.setAttribute('aria-label', collapsed ? 'Rozbalit menu' : 'Sbalit menu');
			}

			return;
		}

		var dismiss = event.target.closest('[data-bo-dismiss]');

		if (dismiss && dismiss.parentElement) {
			dismiss.parentElement.remove();

			return;
		}

		// Na mobilu zavřít vysunuté menu kliknutím mimo něj.
		if (root.classList.contains('bo-side-open') && !event.target.closest('.bo-side')) {
			root.classList.remove('bo-side-open');
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			root.classList.remove('bo-side-open');
		}
	});
	// Potvrzení před odesláním (mazání) — z tlačítka, nebo z formuláře.
	document.addEventListener('submit', function (event) {
		var form = event.target;
		var submitter = event.submitter;
		var message = (submitter && submitter.dataset.boConfirm) || (form instanceof HTMLFormElement && form.dataset.boConfirm);

		if (message && !window.confirm(message)) {
			event.preventDefault();
		}
	}, true);

	// Výběr ve filtru a „Na stránce“ odešle formulář hned.
	document.addEventListener('change', function (event) {
		var el = event.target;

		if (el.matches && el.matches('[data-bo-autosubmit]') && el.form) {
			el.form.requestSubmit();
		}
	});

	// Kalendář: klik na volný den zapíše datum do pole (data-bo-pick-target = id pole).
	// Pole může mít data-bo-weekend-warning — text, který se ukáže u víkendového dne.
	// Druhý klik na týž den nebo tlačítko data-bo-pick-reset (v kartě data-bo-pick-card) výběr zruší.
	function pickReset(input) {
		document.querySelectorAll('.bo-cal-day.is-picked').forEach(function (el) {
			el.classList.remove('is-picked');
		});

		var card = input ? input.closest('[data-bo-pick-card]') : document.querySelector('[data-bo-pick-card]');

		if (card) {
			card.classList.remove('is-picked');
			card.querySelectorAll('.bo-input.is-picked').forEach(function (el) {
				el.classList.remove('is-picked');
			});
			card.querySelectorAll('[data-bo-pick-reset]').forEach(function (el) {
				el.hidden = true;
			});
		}

		if (input) {
			input.value = '';
			input.dispatchEvent(new Event('input', { bubbles: true }));

			var warn = document.getElementById(input.id + '-warn');

			if (warn) {
				warn.textContent = '';
			}
		}
	}

	document.addEventListener('click', function (event) {
		var reset = event.target.closest('[data-bo-pick-reset]');

		if (reset) {
			var cal = document.querySelector('[data-bo-cal-target]');
			pickReset(cal ? document.getElementById(cal.dataset.boCalTarget) : null);

			return;
		}

		var day = event.target.closest('[data-bo-pick]');

		if (!day) {
			return;
		}

		var input = document.getElementById(day.dataset.boPickTarget);

		if (!input) {
			return;
		}

		if (day.classList.contains('is-picked')) {
			pickReset(input);

			return;
		}

		input.value = day.dataset.boPick;
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.dispatchEvent(new Event('change', { bubbles: true }));

		document.querySelectorAll('.bo-cal-day.is-picked').forEach(function (el) {
			el.classList.remove('is-picked');
		});
		day.classList.add('is-picked');

		var warn = document.getElementById(input.id + '-warn');

		if (warn) {
			warn.textContent = day.hasAttribute('data-bo-weekend') ? (input.dataset.boWeekendWarning || '') : '';
		}

		// Formulář, do kterého se datum zapsalo, se zvýrazní (karta s data-bo-pick-card a jeho pole).
		var card = input.closest('[data-bo-pick-card]');

		if (card) {
			card.classList.add('is-picked');
			card.querySelectorAll('.bo-input').forEach(function (el) {
				el.classList.add('is-picked');
			});
			card.querySelectorAll('[data-bo-pick-reset]').forEach(function (el) {
				el.hidden = false;
			});
		}

		var next = input.form && Array.prototype.find.call(input.form.elements, function (el) {
			return el !== input && el.matches('input:not([type=hidden]), textarea') && el.value === '';
		});

		(next || input).focus();
	});

	// Kalendář: datum z jiného roku zadané do pole přepne kalendář na ten rok (data-bo-cal-url
	// s místy __YEAR__ a __DATE__); datum zůstane vybrané.
	document.addEventListener('change', function (event) {
		var input = event.target;

		if (!input.id) {
			return;
		}

		var cal = document.querySelector('[data-bo-cal-target="' + input.id + '"][data-bo-cal-url]');
		var match = cal && /^(\d{4})-\d{2}-\d{2}$/.exec(input.value || '');

		if (!match || match[1] === cal.dataset.boCalYear) {
			return;
		}

		window.location.href = cal.dataset.boCalUrl.replace('__YEAR__', match[1]).replace('__DATE__', input.value);
	});

	// Návrh dnů v kalendáři (data-bo-proposal): klik den vyřadí nebo vrátí, formulář potvrzení
	// (data-bo-proposal-form) pošle vyřazené jako excluded[]; počet je v [data-bo-proposal-count].
	// Tlačítko data-bo-proposal-hide návrh schová, data-bo-proposal-show ho vrátí.
	function proposalForm() {
		return document.querySelector('[data-bo-proposal-form]');
	}

	function proposalSync() {
		var form = proposalForm();

		if (!form) {
			return;
		}

		form.querySelectorAll('input[name="excluded[]"]').forEach(function (el) {
			el.remove();
		});

		var count = 0;

		document.querySelectorAll('[data-bo-proposal]').forEach(function (day) {
			if (day.classList.contains('is-excluded')) {
				var hidden = document.createElement('input');
				hidden.type = 'hidden';
				hidden.name = 'excluded[]';
				hidden.value = day.dataset.boProposal;
				form.appendChild(hidden);
			} else {
				count++;
			}
		});

		document.querySelectorAll('[data-bo-proposal-count]').forEach(function (el) {
			el.textContent = String(count);
		});

		var submit = form.querySelector('[type=submit]');

		if (submit) {
			submit.disabled = count === 0;
		}
	}

	document.addEventListener('click', function (event) {
		var day = event.target.closest('[data-bo-proposal]');

		if (day && !day.classList.contains('is-off')) {
			var excluded = day.classList.toggle('is-excluded');
			day.setAttribute('aria-pressed', excluded ? 'false' : 'true');
			proposalSync();

			return;
		}

		var toggle = event.target.closest('[data-bo-proposal-hide], [data-bo-proposal-show]');

		if (!toggle) {
			return;
		}

		var show = toggle.hasAttribute('data-bo-proposal-show');
		document.querySelectorAll('[data-bo-proposal-strip]').forEach(function (el) {
			el.hidden = !show;
		});
		document.querySelectorAll('[data-bo-proposal-quiet]').forEach(function (el) {
			el.hidden = show;
		});
		// Schovaný návrh: dny se chovají jako ostatní volné dny (klik je zapíše do formuláře).
		var target = document.querySelector('[data-bo-cal-target]');
		document.querySelectorAll('[data-bo-proposal]').forEach(function (el) {
			el.classList.toggle('is-off', !show);
			el.removeAttribute('aria-pressed');

			if (!show && target) {
				el.setAttribute('data-bo-pick', el.dataset.boProposal);
				el.setAttribute('data-bo-pick-target', target.dataset.boCalTarget);
			} else {
				el.removeAttribute('data-bo-pick');
				el.removeAttribute('data-bo-pick-target');
				el.setAttribute('aria-pressed', el.classList.contains('is-excluded') ? 'false' : 'true');
			}
		});
	});

	// Formátovaný text: skripty editoru (RichTextEditor::scripts()) se načtou jednou, pak se nad každou
	// textarea[data-bo-richtext] zavolá window.BackofficeRichText.init(textarea, config, changed).
	// Bez editoru zůstane textarea s HTML.
	var richTexts = document.querySelectorAll('textarea[data-bo-richtext]');

	if (richTexts.length) {
		var loadedScripts = {};
		var loadScript = function (src) {
			if (!loadedScripts[src]) {
				loadedScripts[src] = new Promise(function (resolve, reject) {
					var script = document.createElement('script');
					var nonce = document.querySelector('script[nonce]');
					script.src = src;
					script.async = false;

					if (nonce && nonce.nonce) {
						script.nonce = nonce.nonce;
					}

					script.onload = resolve;
					script.onerror = function () { reject(new Error('Nenačetl se skript editoru: ' + src)); };
					document.head.appendChild(script);
				});
			}

			return loadedScripts[src];
		};
		var parseJson = function (value, fallback) {
			try {
				return value ? JSON.parse(value) : fallback;
			} catch (e) {
				return fallback;
			}
		};

		richTexts.forEach(function (textarea) {
			var scripts = parseJson(textarea.getAttribute('data-bo-richtext-scripts'), []);
			var config = parseJson(textarea.getAttribute('data-bo-richtext'), {});
			var changed = function () {
				textarea.dispatchEvent(new Event('input', { bubbles: true }));
			};

			scripts.reduce(function (chain, src) {
				return chain.then(function () { return loadScript(src); });
			}, Promise.resolve()).then(function () {
				if (window.BackofficeRichText && !textarea.disabled && !textarea.readOnly) {
					window.BackofficeRichText.init(textarea, config, changed);
				}
			}).catch(function (error) {
				// Editor se nenačetl: zůstane pole s HTML, aby šlo text aspoň uložit.
				if (window.console) {
					window.console.error(error);
				}
			});
		});

		// Obsah editorů zpátky do textarea před odesláním (zachytává se dřív než ostatní posluchače).
		document.addEventListener('submit', function () {
			if (window.BackofficeRichText && typeof window.BackofficeRichText.save === 'function') {
				window.BackofficeRichText.save();
			}
		}, true);
	}

	// Počítadlo znaků (Field::counter): „42 / 70“ pod polem, přes doporučenou délku červeně.
	document.querySelectorAll('[data-bo-counter]').forEach(function (input) {
		var limit = parseInt(input.getAttribute('data-bo-counter'), 10);
		var counter = document.createElement('span');
		counter.className = 'bo-counter';
		counter.setAttribute('aria-live', 'polite');
		var anchor = input.parentNode.classList.contains('bo-input-group') ? input.parentNode : input;
		anchor.insertAdjacentElement('afterend', counter);
		var update = function () {
			var length = Array.from(input.value).length;
			counter.textContent = length + ' / ' + limit;
			counter.classList.toggle('is-over', length > limit);
			counter.title = length > limit ? 'Delší než doporučených ' + limit + ' znaků — vyhledávač text zkrátí.' : '';
		};
		input.addEventListener('input', update);
		update();
	});

	// Formulář agendy: neuložené změny, Ctrl S, varování při odchodu.
	var form = document.querySelector('[data-bo-form]');

	if (form) {
		var savebar = form.querySelector('[data-bo-savebar]');
		var label = form.querySelector('[data-bo-dirty-label]');
		var dirty = false;
		var submitting = false;

		var markDirty = function () {
			if (dirty) {
				return;
			}

			dirty = true;

			if (savebar) {
				savebar.classList.add('is-dirty');
			}

			if (label) {
				label.textContent = 'Neuložené změny';
			}
		};

		form.addEventListener('input', markDirty);
		form.addEventListener('change', markDirty);
		// Odeslání kteréhokoli formuláře na stránce (uložení i smazání z lišty) nemá varovat.
		document.addEventListener('submit', function (event) {
			if (!event.defaultPrevented) {
				submitting = true;
			}
		});

		window.addEventListener('beforeunload', function (event) {
			if (dirty && !submitting) {
				event.preventDefault();
				event.returnValue = '';
			}
		});

		var discard = form.querySelector('[data-bo-discard]');

		if (discard) {
			discard.addEventListener('click', function () {
				dirty = false;
			});
		}

		document.addEventListener('keydown', function (event) {
			if ((event.ctrlKey || event.metaKey) && (event.key === 's' || event.key === 'S')) {
				event.preventDefault();
				var save = form.querySelector('[data-bo-save]');

				if (save) {
					form.requestSubmit(save);
				}
			}
		});
	}

	// Seznam agendy: výběr řádků, úpravy v řádku + „Uložit vše“, pořadí přetažením.
	document.querySelectorAll('[data-bo-list]').forEach(function (list) {
		var bar = list.querySelector('.bo-listbar');
		var selectAll = list.querySelector('[data-bo-select-all]');
		var selectLabel = list.querySelector('[data-bo-select-label]');
		var stateLabel = list.querySelector('[data-bo-list-state]');
		var saveButton = list.querySelector('[data-bo-list-save]');
		var dirty = false;
		var submitting = false;

		var boxes = function () {
			return Array.prototype.slice.call(list.querySelectorAll('[data-bo-select]'));
		};

		var updateSelection = function () {
			var all = boxes();
			var count = all.filter(function (box) { return box.checked; }).length;

			if (selectLabel) {
				selectLabel.textContent = count === 0 ? 'Nic nevybráno' : 'Vybráno: ' + count;
			}

			if (selectAll) {
				selectAll.checked = count > 0 && count === all.length;
				selectAll.indeterminate = count > 0 && count < all.length;
			}

			list.querySelectorAll('[data-bo-bulk]').forEach(function (button) {
				button.disabled = count === 0;
			});
		};

		var markDirty = function (row) {
			if (row) {
				row.classList.add('is-changed');
			}

			if (dirty) {
				return;
			}

			dirty = true;

			if (bar) {
				bar.classList.add('is-dirty');
			}

			if (stateLabel) {
				stateLabel.textContent = 'Neuložené změny';
			}

			if (saveButton) {
				saveButton.disabled = false;
			}
		};

		if (selectAll) {
			selectAll.addEventListener('change', function () {
				boxes().forEach(function (box) { box.checked = selectAll.checked; });
				updateSelection();
			});
		}

		list.addEventListener('change', function (event) {
			if (event.target.matches('[data-bo-select]')) {
				updateSelection();
			}
		});

		var onEdit = function (event) {
			if (event.target.matches('[data-bo-edit]')) {
				markDirty(event.target.closest('tr'));
			}
		};

		list.addEventListener('input', onEdit);
		list.addEventListener('change', onEdit);

		// Enter v poli řádku = Uložit vše (výchozí tlačítko formuláře by bylo mazání prvního řádku).
		list.addEventListener('keydown', function (event) {
			if (event.key !== 'Enter' || !event.target.matches('input[data-bo-edit]')) {
				return;
			}

			event.preventDefault();

			if (dirty && saveButton) {
				list.requestSubmit(saveButton);
			}
		});

		list.addEventListener('submit', function (event) {
			var submitter = event.submitter;

			// Hromadná akce nebo smazání by neuložené úpravy v řádcích zahodily.
			if (dirty && submitter && submitter.value !== 'save' && !window.confirm('Neuložené změny v řádcích se zahodí. Pokračovat?')) {
				event.preventDefault();

				return;
			}

			if (!event.defaultPrevented) {
				submitting = true;
			}
		});

		window.addEventListener('beforeunload', function (event) {
			if (dirty && !submitting) {
				event.preventDefault();
				event.returnValue = '';
			}
		});

		document.addEventListener('keydown', function (event) {
			if (dirty && saveButton && (event.ctrlKey || event.metaKey) && (event.key === 's' || event.key === 'S')) {
				event.preventDefault();
				list.requestSubmit(saveButton);
			}
		});

		updateSelection();

		// Pořadí: přetažení za úchyt (nebo šipky na úchytu) přeskládá řádky a přečísluje pole pořadí
		// hodnotami, které řádky na stránce už měly — ostatní stránky se tím nerozhodí.
		var body = list.querySelector('[data-bo-sortable]');

		if (!body) {
			return;
		}

		var rows = function () {
			return Array.prototype.slice.call(body.querySelectorAll('tr[data-bo-row]'));
		};

		var original = rows().map(function (row) {
			var input = row.querySelector('[data-bo-priority]');

			return input ? parseInt(input.value, 10) || 0 : 0;
		}).sort(function (a, b) { return a - b; });

		var unique = original.every(function (value, index) { return index === 0 || value !== original[index - 1]; });

		var renumber = function () {
			rows().forEach(function (row, index) {
				var input = row.querySelector('[data-bo-priority]');

				if (!input) {
					return;
				}

				var value = String(unique ? original[index] : original[0] + index);

				if (input.value !== value) {
					input.value = value;
					markDirty(row);
				}
			});
		};

		var dragged = null;

		body.addEventListener('pointerdown', function (event) {
			var grip = event.target.closest('[data-bo-grip]');

			if (grip) {
				grip.closest('tr').draggable = true;
			}
		});

		body.addEventListener('dragstart', function (event) {
			dragged = event.target.closest('tr');

			if (!dragged) {
				return;
			}

			dragged.classList.add('is-dragging');
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', '');
		});

		body.addEventListener('dragover', function (event) {
			if (!dragged) {
				return;
			}

			event.preventDefault();
			var target = event.target.closest('tr[data-bo-row]');

			if (!target || target === dragged) {
				return;
			}

			var rect = target.getBoundingClientRect();
			body.insertBefore(dragged, event.clientY > rect.top + rect.height / 2 ? target.nextSibling : target);
		});

		body.addEventListener('dragend', function () {
			if (!dragged) {
				return;
			}

			dragged.classList.remove('is-dragging');
			dragged.draggable = false;
			dragged = null;
			renumber();
		});

		body.addEventListener('keydown', function (event) {
			var grip = event.target.closest('[data-bo-grip]');

			if (!grip || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
				return;
			}

			event.preventDefault();
			var row = grip.closest('tr');
			var sibling = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;

			if (!sibling || !sibling.matches('tr[data-bo-row]')) {
				return;
			}

			body.insertBefore(row, event.key === 'ArrowUp' ? sibling : sibling.nextSibling);
			grip.focus();
			renumber();
		});
	});

	// Vnořený seznam ve formuláři (FormBuilder::rows()->rowsSortableBy()): přetažení za úchyt nebo šipky
	// na úchytu přeskládají řádky a přečíslují pole pořadí hodnotami, které řádky už měly (při shodě
	// od nejmenší po jedné). Uloží se s formulářem; událost input ho označí za změněný.
	document.querySelectorAll('[data-bo-rows-sortable]').forEach(function (body) {
		var rows = function () {
			return Array.prototype.slice.call(body.querySelectorAll('tr[data-bo-row]'));
		};

		var original = rows().map(function (row) {
			var input = row.querySelector('[data-bo-rows-priority]');

			return input ? parseInt(input.value, 10) || 0 : 0;
		}).sort(function (a, b) { return a - b; });

		var unique = original.every(function (value, index) { return index === 0 || value !== original[index - 1]; });

		var renumber = function () {
			rows().forEach(function (row, index) {
				var input = row.querySelector('[data-bo-rows-priority]');
				var value = String(unique ? original[index] : original[0] + index);

				if (input && input.value !== value) {
					input.value = value;
					input.dispatchEvent(new Event('input', { bubbles: true }));
				}
			});
		};

		var dragged = null;

		body.addEventListener('pointerdown', function (event) {
			var grip = event.target.closest('[data-bo-grip]');

			if (grip) {
				grip.closest('tr').draggable = true;
			}
		});

		body.addEventListener('dragstart', function (event) {
			dragged = event.target.closest('tr');

			if (dragged) {
				dragged.classList.add('is-dragging');
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData('text/plain', '');
			}
		});

		body.addEventListener('dragover', function (event) {
			if (!dragged) {
				return;
			}

			event.preventDefault();
			var target = event.target.closest('tr[data-bo-row]');

			if (target && target !== dragged) {
				var rect = target.getBoundingClientRect();
				body.insertBefore(dragged, event.clientY > rect.top + rect.height / 2 ? target.nextSibling : target);
			}
		});

		body.addEventListener('dragend', function () {
			if (dragged) {
				dragged.classList.remove('is-dragging');
				dragged.draggable = false;
				dragged = null;
				renumber();
			}
		});

		body.addEventListener('keydown', function (event) {
			var grip = event.target.closest('[data-bo-grip]');

			if (!grip || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
				return;
			}

			event.preventDefault();
			var row = grip.closest('tr');
			var sibling = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;

			if (sibling && sibling.matches('tr[data-bo-row]')) {
				body.insertBefore(row, event.key === 'ArrowUp' ? sibling : sibling.nextSibling);
				grip.focus();
				renumber();
			}
		});
	});

	// Obrázek ve formuláři: náhled vybraného souboru, zvýraznění při přetahování.
	document.querySelectorAll('[data-bo-image], [data-bo-file]').forEach(function (box) {
		var input = box.querySelector('input[type=file]');
		var preview = box.querySelector('[data-bo-image-preview]');
		var empty = box.querySelector('[data-bo-image-empty]');
		var text = box.querySelector('[data-bo-image-text]');

		if (!input) {
			return;
		}

		['dragenter', 'dragover'].forEach(function (type) {
			input.addEventListener(type, function () { box.classList.add('is-dragover'); });
		});
		['dragleave', 'drop'].forEach(function (type) {
			input.addEventListener(type, function () { box.classList.remove('is-dragover'); });
		});

		input.addEventListener('change', function () {
			var file = input.files && input.files[0];

			if (!file) {
				return;
			}

			// Víc souborů (FormBuilder::uploads()): počet a jména; přes limit PHP by se zbytek tiše ztratil.
			if (input.multiple) {
				var max = parseInt(input.dataset.boMaxFiles || '0', 10);
				var names = Array.prototype.map.call(input.files, function (one) { return one.name; });
				var files = function (n) { return n + (n >= 2 && n <= 4 ? ' soubory' : ' souborů'); };

				if (max > 0 && input.files.length > max) {
					input.value = '';
					box.classList.add('is-invalid');

					if (text) {
						text.textContent = 'Vybráno ' + files(names.length) + ', najednou jde nahrát nejvýš ' + max + '. Vyberte méně a zbytek nahrajte po uložení.';
					}

					return;
				}

				box.classList.remove('is-invalid');

				if (text) {
					text.textContent = (names.length === 1 ? names[0] : files(names.length) + ': ' + names.slice(0, 5).join(', ') + (names.length > 5 ? ' …' : '')) + ' — uloží se s formulářem';
				}

				return;
			}

			if (text) {
				text.textContent = file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' kB — uloží se s formulářem';
			}

			if (preview && /^image\//.test(file.type)) {
				preview.src = URL.createObjectURL(file);
				preview.hidden = false;

				if (empty) {
					empty.hidden = true;
				}
			}

			var remove = input.form && input.form.querySelector('[name="' + input.name + '__remove"]');

			if (remove) {
				remove.checked = false;
			}
		});
	});

	// Pole vidět jen při určité hodnotě jiného pole (Field::visibleWhen()).
	document.querySelectorAll('[data-bo-when]').forEach(function (wrap) {
		var form = wrap.closest('form');
		var values = JSON.parse(wrap.dataset.boWhenValues || '[]');
		var source = form && form.elements.namedItem(wrap.dataset.boWhen);

		if (!source) {
			return;
		}

		var update = function () {
			var value = source instanceof RadioNodeList ? source.value : source.value;
			wrap.hidden = values.indexOf(value) === -1;
		};

		form.addEventListener('change', function (event) {
			if (event.target.name === wrap.dataset.boWhen) {
				update();
			}
		});
		update();
	});

	// Vazba s hledáním (FormBuilder::relation()): napsat část názvu, vybrat ze seznamu.
	// Víc vazeb (FormBuilder::relations(), data-bo-lookup-multi): výběr přidá štítek, × ho odebere;
	// skryté pole drží klíče oddělené čárkou.
	document.querySelectorAll('[data-bo-lookup]').forEach(function (box) {
		var url = box.dataset.boLookup;
		var input = box.querySelector('[data-bo-lookup-input]');
		var hidden = box.querySelector('[data-bo-lookup-value]');
		var list = box.querySelector('[data-bo-lookup-list]');
		var multi = box.hasAttribute('data-bo-lookup-multi');
		var chips = box.querySelector('[data-bo-chips]');
		var timer = null;
		var items = [];
		var active = -1;

		var keys = function () {
			return hidden.value.split(',').filter(function (key) { return key !== ''; });
		};

		if (multi && chips) {
			chips.addEventListener('click', function (event) {
				var remove = event.target.closest('[data-bo-chip-remove]');

				if (!remove) {
					return;
				}

				var chip = remove.closest('[data-bo-chip]');
				hidden.value = keys().filter(function (key) { return key !== chip.dataset.boChip; }).join(',');
				chip.remove();
				hidden.dispatchEvent(new Event('change', { bubbles: true }));

				if (input) {
					input.focus();
				}
			});
		}

		if (!input) {
			return;
		}

		var selectedLabel = multi ? '' : input.value;

		var close = function () {
			list.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			active = -1;
		};

		var highlight = function (index) {
			var nodes = list.querySelectorAll('li[role=option]');
			active = Math.max(-1, Math.min(index, nodes.length - 1));
			nodes.forEach(function (node, i) { node.setAttribute('aria-selected', i === active ? 'true' : 'false'); });

			if (active >= 0) {
				nodes[active].scrollIntoView({ block: 'nearest' });
				input.setAttribute('aria-activedescendant', nodes[active].id);
			}
		};

		var choose = function (item) {
			if (multi) {
				if (keys().indexOf(item.id) === -1) {
					hidden.value = keys().concat([item.id]).join(',');
					var chip = document.createElement('li');
					chip.className = 'bo-chip';
					chip.dataset.boChip = item.id;
					var text = document.createElement('span');
					text.textContent = item.label;
					var remove = document.createElement('button');
					remove.type = 'button';
					remove.className = 'bo-chip-remove';
					remove.setAttribute('data-bo-chip-remove', '');
					remove.setAttribute('aria-label', 'Odebrat ' + item.label);
					remove.title = 'Odebrat';
					remove.textContent = '\u00d7';
					chip.appendChild(text);
					chip.appendChild(remove);
					chips.appendChild(chip);
					hidden.dispatchEvent(new Event('change', { bubbles: true }));
				}

				input.value = '';
				close();

				return;
			}

			hidden.value = item.id;
			input.value = item.label;
			selectedLabel = item.label;
			close();
			hidden.dispatchEvent(new Event('change', { bubbles: true }));
		};

		var render = function () {
			list.innerHTML = '';

			if (items.length === 0) {
				var empty = document.createElement('li');
				empty.className = 'is-empty';
				empty.textContent = 'Nic nenalezeno';
				list.appendChild(empty);
			}

			items.forEach(function (item, i) {
				var li = document.createElement('li');
				li.setAttribute('role', 'option');
				li.id = list.id + '-' + i;
				li.textContent = item.label;
				li.addEventListener('mousedown', function (event) {
					event.preventDefault();
					choose(item);
				});
				list.appendChild(li);
			});

			list.hidden = false;
			input.setAttribute('aria-expanded', 'true');
			highlight(items.length ? 0 : -1);
		};

		var search = function () {
			var sep = url.indexOf('?') === -1 ? '?' : '&';
			fetch(url + sep + 'q=' + encodeURIComponent(input.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
				.then(function (response) { return response.ok ? response.json() : []; })
				.then(function (data) { items = Array.isArray(data) ? data : []; render(); })
				.catch(function () { items = []; render(); });
		};

		input.addEventListener('input', function () {
			if (input.value === '' && !multi) {
				hidden.value = '';
				hidden.dispatchEvent(new Event('change', { bubbles: true }));
			}

			clearTimeout(timer);
			timer = setTimeout(search, 200);
		});

		input.addEventListener('focus', function () {
			if (list.hidden) {
				search();
			}
		});

		input.addEventListener('keydown', function (event) {
			if (event.key === 'ArrowDown') {
				event.preventDefault();
				list.hidden ? search() : highlight(active + 1);
			} else if (event.key === 'ArrowUp') {
				event.preventDefault();
				highlight(active - 1);
			} else if (event.key === 'Enter' && !list.hidden) {
				event.preventDefault();

				if (active >= 0 && items[active]) {
					choose(items[active]);
				}
			} else if (event.key === 'Escape') {
				close();
			}
		});

		input.addEventListener('blur', function () {
			close();

			// Napsaný text bez výběru ze seznamu se nepočítá — vrátit vybranou položku.
			if (input.value !== '' && input.value !== selectedLabel) {
				input.value = selectedLabel;
			}
		});
	});

	// Pořadí ve vlastní obrazovce (ListView::handleReorder): kontejner data-bo-reorder="<id formuláře>",
	// položky data-bo-reorder-item="<id záznamu>", úchyt data-bo-grip. Nové pořadí se odešle hned
	// (po šipkách s krátkým zpožděním, ať jde posunout o víc míst najednou).
	document.querySelectorAll('[data-bo-reorder]').forEach(function (box) {
		var form = document.getElementById(box.dataset.boReorder);
		var dragged = null;
		var timer = null;

		if (!form) {
			return;
		}

		var items = function () {
			return Array.prototype.slice.call(box.querySelectorAll('[data-bo-reorder-item]'));
		};

		var submit = function () {
			form.querySelectorAll('input[name="ids[]"]').forEach(function (input) { input.remove(); });
			items().forEach(function (item) {
				var input = document.createElement('input');
				input.type = 'hidden';
				input.name = 'ids[]';
				input.value = item.dataset.boReorderItem;
				form.appendChild(input);
			});
			box.classList.add('is-saving');
			form.requestSubmit();
		};

		box.addEventListener('pointerdown', function (event) {
			var grip = event.target.closest('[data-bo-grip]');

			if (grip) {
				grip.closest('[data-bo-reorder-item]').draggable = true;
			}
		});

		box.addEventListener('dragstart', function (event) {
			dragged = event.target.closest('[data-bo-reorder-item]');

			if (!dragged) {
				return;
			}

			dragged.classList.add('is-dragging');
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', '');
		});

		box.addEventListener('dragover', function (event) {
			if (!dragged) {
				return;
			}

			event.preventDefault();
			var target = event.target.closest('[data-bo-reorder-item]');

			if (!target || target === dragged) {
				return;
			}

			var rect = target.getBoundingClientRect();
			box.insertBefore(dragged, event.clientY > rect.top + rect.height / 2 ? target.nextSibling : target);
		});

		box.addEventListener('dragend', function () {
			if (!dragged) {
				return;
			}

			dragged.classList.remove('is-dragging');
			dragged.draggable = false;
			dragged = null;
			var order = items().map(function (item) { return item.dataset.boReorderItem; }).join(',');

			if (order !== box.dataset.boOrder) {
				submit();
			}
		});

		box.dataset.boOrder = items().map(function (item) { return item.dataset.boReorderItem; }).join(',');

		box.addEventListener('keydown', function (event) {
			var grip = event.target.closest('[data-bo-grip]');

			if (!grip || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) {
				return;
			}

			event.preventDefault();
			var item = grip.closest('[data-bo-reorder-item]');
			var sibling = event.key === 'ArrowUp' ? item.previousElementSibling : item.nextElementSibling;

			if (!sibling || !sibling.matches('[data-bo-reorder-item]')) {
				return;
			}

			box.insertBefore(item, event.key === 'ArrowUp' ? sibling : sibling.nextSibling);
			grip.focus();
			window.clearTimeout(timer);
			timer = window.setTimeout(submit, 700);
		});
	});
})();
