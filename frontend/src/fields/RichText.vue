<script setup>
// Textarea formátovaného textu; editor (RichTextEditor aplikace) se nad ní spustí po připojení.
// Hodnotu drží textarea (editor do ní zapisuje sám), Vue ji jen jednou naplní — jinak by
// překreslení přepsalo rozepsaný text.
import { inject, onBeforeUnmount, onMounted, ref } from 'vue';
import { destroyEditor, loadEditor } from '../richText.js';

const props = defineProps({
	control: { type: Object, required: true },
	scripts: { type: Array, default: () => [] },
	required: Boolean,
});
const model = inject('model');
const touch = inject('touch');
const textarea = ref(null);
let alive = true;

function changed() {
	model[props.control.name] = textarea.value.value;
	touch();
}

onMounted(async () => {
	textarea.value.value = model[props.control.name] ?? '';

	if (!props.scripts.length || props.control.disabled) {
		return;
	}

	try {
		const editor = await loadEditor(props.scripts);

		if (editor && alive) {
			// Kopie nastavení — editor si do něj zapisuje (callbacky), props jsou jen pro čtení.
			editor.init(textarea.value, { ...props.control.editor }, changed);
		}
	} catch (error) {
		// Editor se nenačetl: zůstane pole s HTML, aby šlo text aspoň uložit.
		console.error(error);
	}
});

onBeforeUnmount(() => {
	alive = false;
	destroyEditor(textarea.value);
});
</script>

<template>
	<textarea ref="textarea" :id="control.id" :name="control.name" :class="['bo-input', 'bo-richtext', { 'is-invalid': control.errors.length }]"
		:required="required" :disabled="control.disabled" @input="changed"></textarea>
</template>
