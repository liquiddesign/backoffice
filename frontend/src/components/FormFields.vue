<script setup>
// Pole formuláře z FormProps (skrytá pole, chyby formuláře, pole všech sekcí) do vlastního <form>.
// Hodnoty jsou v $model (reaktivní objekt podle HTML jména), aby je obrazovka mohla měnit (kalendář).
import { provide } from 'vue';
import Field from '../fields/Field.vue';

const props = defineProps({
	form: { type: Object, required: true },
	model: { type: Object, required: true },
	onTouch: { type: Function, default: () => {} },
	// Úprava v seznamu: lokalizovaná pole vedle sebe, obrázek na jeden řádek.
	compact: Boolean,
});

provide('model', props.model);
provide('touch', () => props.onTouch());
provide('compact', props.compact);
</script>

<template>
	<input v-for="input in form.hidden" :key="input.name" type="hidden" :name="input.name" :value="input.value">
	<div v-for="error in form.errors" :key="error" class="bo-flash bo-flash-error" role="alert"><span>{{ error }}</span></div>
	<template v-for="section in form.sections" :key="section.title">
		<Field v-for="field in section.fields" :key="field.label" :field="field" />
	</template>
</template>
