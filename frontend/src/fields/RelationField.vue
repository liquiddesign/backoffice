<script setup>
// Vazba s hledáním (Field::TYPE_RELATION) a víc vazeb (TYPE_RELATIONS): napsat část názvu, vybrat
// ze seznamu (signál lookup! presenteru vrací [{id, label}]). Skryté pole drží klíč, u víc vazeb
// klíče oddělené čárkou — stejně jako Latte varianta, server je zpracuje beze změny.
import { computed, inject, ref } from 'vue';

const props = defineProps({ field: { type: Object, required: true } });
const model = inject('model');
const touch = inject('touch');

const multi = computed(() => props.field.type === 'relations');
const chips = ref([...(props.field.chips ?? [])]);
const text = ref(multi.value ? '' : props.field.selectedLabel ?? '');
let selectedLabel = text.value;
const items = ref([]);
const open = ref(false);
const active = ref(-1);
const loading = ref(false);
const listId = props.field.id + '-list';
let timer = null;
let request = 0;

function setValue(value) {
	model[props.field.name] = value;
	touch();
}

async function search() {
	if (!props.field.lookupUrl) {
		return;
	}

	const id = ++request;
	const url = new URL(props.field.lookupUrl, window.location.href);
	url.searchParams.set('q', text.value);
	loading.value = true;

	try {
		const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
		const data = response.ok ? await response.json() : [];

		if (id !== request) {
			return;
		}

		const chosen = new Set(chips.value.map((chip) => chip.id));
		items.value = (Array.isArray(data) ? data : []).filter((item) => !chosen.has(item.id));
	} catch {
		items.value = [];
	} finally {
		loading.value = false;
	}

	open.value = true;
	active.value = items.value.length ? 0 : -1;
}

function onInput() {
	if (!multi.value && text.value === '' && model[props.field.name]) {
		selectedLabel = '';
		setValue('');
	}

	clearTimeout(timer);
	timer = setTimeout(search, 200);
}

function choose(item) {
	if (multi.value) {
		if (!chips.value.some((chip) => chip.id === item.id)) {
			chips.value.push({ id: item.id, label: item.label });
			setValue(chips.value.map((chip) => chip.id).join(','));
		}

		text.value = '';
	} else {
		text.value = item.label;
		selectedLabel = item.label;
		setValue(item.id);
	}

	close();
}

function removeChip(chip) {
	chips.value = chips.value.filter((one) => one.id !== chip.id);
	setValue(chips.value.map((one) => one.id).join(','));
}

function close() {
	open.value = false;
	active.value = -1;
}

function onKey(event) {
	if (event.key === 'ArrowDown') {
		event.preventDefault();
		open.value ? (active.value = Math.min(active.value + 1, items.value.length - 1)) : search();
	} else if (event.key === 'ArrowUp') {
		event.preventDefault();
		active.value = Math.max(active.value - 1, 0);
	} else if (event.key === 'Enter' && open.value) {
		event.preventDefault();

		if (items.value[active.value]) {
			choose(items.value[active.value]);
		}
	} else if (event.key === 'Escape') {
		close();
	} else if (event.key === 'Backspace' && multi.value && text.value === '' && chips.value.length) {
		removeChip(chips.value[chips.value.length - 1]);
	}
}

function onBlur() {
	close();

	// Napsaný text bez výběru ze seznamu se nepočítá — vrátit vybranou položku.
	if (!multi.value && text.value !== selectedLabel) {
		text.value = selectedLabel;
	}
}
</script>

<template>
	<div class="bo-field">
		<label :for="field.id + '-search'">{{ field.label }} <span v-if="field.required" class="bo-req" aria-hidden="true">*</span></label>
		<div :class="['bo-lookup', { 'bo-lookup-multi': multi, 'is-invalid': multi && field.errors.length }]">
			<input type="hidden" :name="field.name" :value="model[field.name] ?? ''">
			<ul v-if="multi" class="bo-chips" aria-label="Vybráno">
				<li v-for="chip in chips" :key="chip.id" class="bo-chip">
					<span>{{ chip.label }}</span>
					<button v-if="!field.disabled" type="button" class="bo-chip-remove" :aria-label="'Odebrat ' + chip.label" title="Odebrat" @click="removeChip(chip)">&times;</button>
				</li>
			</ul>
			<input v-if="!(multi && field.disabled)" v-model="text" type="text" :id="field.id + '-search'"
				:class="['bo-input', { 'is-invalid': !multi && field.errors.length }]" :disabled="field.disabled"
				:placeholder="multi ? 'Začněte psát a přidejte ze seznamu' : 'Začněte psát a vyberte ze seznamu'" autocomplete="off"
				role="combobox" :aria-expanded="open ? 'true' : 'false'" aria-autocomplete="list" :aria-controls="listId"
				:aria-activedescendant="open && active >= 0 ? listId + '-' + active : null"
				@input="onInput" @focus="open || search()" @keydown="onKey" @blur="onBlur">
			<ul v-show="open" :id="listId" class="bo-lookup-list" role="listbox">
				<li v-if="!items.length" class="is-empty">{{ loading ? 'Hledám…' : 'Nic nenalezeno' }}</li>
				<li v-for="(item, index) in items" :id="listId + '-' + index" :key="item.id" role="option"
					:aria-selected="index === active ? 'true' : 'false'" @mousedown.prevent="choose(item)" @mouseenter="active = index">{{ item.label }}</li>
			</ul>
		</div>
		<span v-if="field.errors.length" class="bo-field-error">{{ field.errors.join(' ') }}</span>
		<p v-if="field.description" class="bo-help">{{ field.description }}</p>
	</div>
</template>
