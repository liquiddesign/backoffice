<script setup>
// Formulář záznamu (data: FormProps::build + presenter). Odesílá se jako běžný POST na action
// Nette formuláře; po uložení server přesměruje (JSON redirect), při chybě vrátí stránku s chybami.
import { onBeforeUnmount, onMounted, provide, reactive, ref } from 'vue';
import { app } from '../router.js';
import Field from '../fields/Field.vue';
import Icon from '../components/Icon.vue';

const props = defineProps({
	action: { type: String, required: true },
	hidden: { type: Array, default: () => [] },
	errors: { type: Array, default: () => [] },
	sections: { type: Array, required: true },
	isNew: Boolean,
	lockReason: { type: String, default: null },
	notices: { type: Array, default: () => [] },
	deleteUrl: { type: String, default: null },
	backHref: { type: String, required: true },
});

// Hodnoty polí podle HTML jména (kvůli podmíněným polím a hlídání změn).
const model = reactive({});

for (const section of props.sections) {
	for (const field of section.fields) {
		for (const control of field.mutations ?? [field]) {
			model[control.name] = control.value;
		}
	}
}

const dirty = ref(false);
const saveButton = ref(null);

provide('model', model);
provide('touch', () => {
	dirty.value = true;
	app.dirty = true;
});

function onKey(event) {
	if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's' && saveButton.value) {
		event.preventDefault();
		saveButton.value.click();
	}
}

function beforeSubmit() {
	app.dirty = false;
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
	document.removeEventListener('keydown', onKey);
	app.dirty = false;
});
</script>

<template>
	<form method="post" :action="action" enctype="multipart/form-data" class="bo-form" novalidate @submit="beforeSubmit">
		<input v-for="input in hidden" :key="input.name" type="hidden" :name="input.name" :value="input.value">
		<div v-for="error in errors" :key="error" class="bo-flash bo-flash-error" role="alert"><span>{{ error }}</span></div>
		<div v-if="lockReason" class="bo-notice bo-notice-warn" role="status"><Icon name="alert" /><span>{{ lockReason }}</span></div>
		<div v-for="notice in notices" :key="notice.text" :class="['bo-notice', notice.level === 'warn' ? 'bo-notice-warn' : 'bo-notice-info']" role="status">
			<Icon :name="notice.level === 'warn' ? 'alert' : 'info'" /><span>{{ notice.text }}</span>
		</div>

		<section v-for="section in sections" :key="section.title" class="bo-card">
			<div class="bo-card-head"><h2>{{ section.title }}</h2></div>
			<div class="bo-card-body">
				<Field v-for="field in section.fields" :key="field.label" :field="field" />
			</div>
		</section>

		<div v-if="!lockReason" class="bo-savebar">
			<button v-if="deleteUrl" type="submit" form="bo-delete-form" class="bo-btn bo-btn-ghost bo-btn-danger-text">Smazat</button>
			<span class="bo-savebar-state">{{ dirty ? 'Neuložené změny' : 'Všechny změny jsou uložené' }}</span>
			<span class="bo-spacer"></span>
			<a v-if="dirty" class="bo-btn bo-btn-ghost" :href="backHref" @click="app.dirty = false">Zahodit změny</a>
			<button type="submit" name="saveClose" value="Uložit a zavřít" class="bo-btn bo-btn-outline">Uložit a zavřít</button>
			<button ref="saveButton" type="submit" name="save" data-bo-save value="Uložit" class="bo-btn bo-btn-primary">Uložit <kbd class="bo-kbd bo-hide-sm">Ctrl S</kbd></button>
		</div>
	</form>

	<form v-if="deleteUrl" id="bo-delete-form" method="post" :action="deleteUrl" data-bo-confirm="Smazat záznam?"></form>
</template>
