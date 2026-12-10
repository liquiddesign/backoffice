<script setup>
// Soubor (Field::TYPE_FILE) a víc souborů najednou (Field::TYPE_UPLOADS). Soubory odcházejí
// v běžném <input type="file"> s formulářem. Současný soubor záznamu se dá odstranit
// (zaškrtávátko <jméno>__remove, smaže se po uložení). U víc souborů hlídá limit PHP
// (max_file_uploads) — co je přes, by server tiše zahodil.
import { computed, inject, ref } from 'vue';
import Icon from '../components/Icon.vue';

const props = defineProps({ field: { type: Object, required: true } });
const touch = inject('touch');

const multiple = computed(() => props.field.type === 'uploads');
const input = ref(null);
const picked = ref([]);
const tooMany = ref(0);
const remove = ref(Boolean(props.field.remove?.value));
const dragover = ref(false);

const current = computed(() => (remove.value || picked.value.length ? null : props.field.file));

function count(n) {
	return n + (n === 1 ? ' soubor' : n >= 2 && n <= 4 ? ' soubory' : ' souborů');
}

function size(bytes) {
	if (bytes === null || bytes === undefined) {
		return '';
	}

	if (bytes < 1024 * 1024) {
		return Math.max(1, Math.round(bytes / 1024)) + ' kB';
	}

	return (bytes / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
}

function pick(files) {
	const list = Array.from(files ?? []);
	tooMany.value = 0;

	if (multiple.value && props.field.maxFiles && list.length > props.field.maxFiles) {
		tooMany.value = list.length;
		input.value.value = '';
		picked.value = [];

		return;
	}

	picked.value = list.map((file) => ({ name: file.name, size: file.size }));

	if (list.length) {
		remove.value = false;
		touch();
	}
}

function onDrop(event) {
	dragover.value = false;
	const files = Array.from(event.dataTransfer?.files ?? []);

	if (!files.length || props.field.disabled) {
		return;
	}

	// Přetažené soubory do skutečného pole, ať odejdou s formulářem.
	const transfer = new DataTransfer();

	for (const file of multiple.value ? files : files.slice(0, 1)) {
		transfer.items.add(file);
	}

	input.value.files = transfer.files;
	pick(transfer.files);
}

function clearPicked() {
	input.value.value = '';
	picked.value = [];
	touch();
}

function toggleRemove(value) {
	remove.value = value;
	touch();
}
</script>

<template>
	<div class="bo-field">
		<label :for="field.id">{{ field.label }} <span v-if="field.required" class="bo-req" aria-hidden="true">*</span></label>
		<input v-if="remove" type="hidden" :name="field.remove.name" value="1">

		<div v-if="current" class="bo-file-current">
			<Icon name="file" :size="16" />
			<a v-if="current.url" :href="current.url" target="_blank" rel="noopener">{{ current.name }}</a>
			<template v-else><span>{{ current.name }}</span> <span class="bo-field-warn">soubor na disku chybí</span></template>
			<span v-if="current.size !== null" class="bo-muted">{{ size(current.size) }}</span>
		</div>

		<div :class="['bo-image-drop', 'bo-file-drop', { 'is-invalid': field.errors.length || tooMany, 'is-dragover': dragover }]"
			@dragover.prevent="dragover = true" @dragleave="dragover = false" @drop.prevent="onDrop">
			<input ref="input" :id="field.id" type="file" :name="field.name" :accept="field.accept || null" :multiple="multiple"
				:disabled="field.disabled" class="bo-image-input" @change="pick($event.target.files)">
			<span class="bo-image-text">
				<template v-if="tooMany">Vybráno {{ count(tooMany) }}, najednou jde nahrát nejvýš {{ field.maxFiles }}. Vyberte méně a zbytek nahrajte po uložení.</template>
				<template v-else-if="picked.length === 1">{{ picked[0].name }} · {{ size(picked[0].size) }} — uloží se s formulářem</template>
				<template v-else-if="picked.length">{{ count(picked.length) }}: {{ picked.slice(0, 5).map((file) => file.name).join(', ') }}{{ picked.length > 5 ? ' …' : '' }} — uloží se s formulářem</template>
				<template v-else-if="multiple">Přetáhněte soubory, nebo <u>vyberte</u> — najednou nejvýš {{ field.maxFiles }}</template>
				<template v-else-if="field.file && !remove">Přetáhněte nový soubor, nebo <u>vyberte</u> — nahradí současný</template>
				<template v-else>Přetáhněte soubor, nebo <u>vyberte</u></template>
			</span>
		</div>

		<div v-if="picked.length || (field.remove && field.file && !field.required)" class="bo-image-actions">
			<button v-if="picked.length" type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="clearPicked">Zrušit výběr</button>
			<template v-else-if="!remove">
				<button type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="toggleRemove(true)"><Icon name="trash" :size="14" /> Odstranit soubor</button>
			</template>
			<template v-else>
				<span class="bo-help">Soubor {{ field.file.name }} se po uložení smaže.</span>
				<button type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="toggleRemove(false)">Vrátit</button>
			</template>
		</div>

		<span v-if="field.errors.length" class="bo-field-error">{{ field.errors.join(' ') }}</span>
		<p v-if="field.description" class="bo-help">{{ field.description }}</p>
	</div>
</template>
