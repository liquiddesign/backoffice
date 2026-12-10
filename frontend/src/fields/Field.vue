<script setup>
// Jedno pole formuláře (data: Backoffice\Resource\Form\FormProps). Jméno, hodnota a chyby jsou
// z Nette formuláře, odesílá se jako běžný POST.
import { computed, inject } from 'vue';
import LangPill from '../components/LangPill.vue';
import FileField from './FileField.vue';
import ImageField from './ImageField.vue';
import RelationField from './RelationField.vue';
import RichText from './RichText.vue';
import RowsField from './RowsField.vue';

const props = defineProps({ field: { type: Object, required: true } });
const model = inject('model');
const touch = inject('touch');

const visible = computed(() => {
	const when = props.field.visibleWhen;

	return !when || when.values.includes(String(model[when.name] ?? ''));
});
const isText = (type) => ['text', 'integer', 'date', 'datetime'].includes(type);
const inputType = (control) => control.htmlType || (props.field.type === 'integer' ? 'number' : 'text');
const multiline = computed(() => ['textarea', 'localeTextarea'].includes(props.field.type));
const rich = computed(() => ['richText', 'localeRichText'].includes(props.field.type));

function update(control, value) {
	model[control.name] = value;
	touch();
}
</script>

<template>
	<fieldset v-if="visible && field.mutations" class="bo-field bo-field-locale">
		<legend>{{ field.label }} <span v-if="field.required" class="bo-req" aria-hidden="true">*</span></legend>
		<div :class="['bo-locale-grid', { 'is-stacked': rich }]">
			<div v-for="control in field.mutations" :key="control.code" class="bo-locale-item">
				<label :for="control.id" class="bo-locale-label"><LangPill :code="control.code" /></label>
				<div :class="{ 'bo-input-group': control.prefix }" style="flex: 1; min-width: 0">
					<span v-if="control.prefix" class="bo-input-prefix">{{ control.prefix }}</span>
					<RichText v-if="rich" :control="control" :scripts="field.editorScripts" :required="field.required" />
					<textarea v-else-if="multiline" :id="control.id" :name="control.name" :class="['bo-input', { 'is-invalid': control.errors.length, 'bo-code': field.code }]"
						:required="field.required" :disabled="control.disabled" :value="model[control.name]" @input="update(control, $event.target.value)"></textarea>
					<input v-else :id="control.id" :type="inputType(control)" :name="control.name" :class="['bo-input', { 'is-invalid': control.errors.length, 'bo-code': field.code }]"
						:required="field.required" :disabled="control.disabled" :value="model[control.name]" @input="update(control, $event.target.value)">
				</div>
				<span v-if="control.errors.length" class="bo-field-error">{{ control.errors.join(' ') }}</span>
				<span v-if="field.counter" class="bo-help">{{ String(model[control.name] ?? '').length }} / {{ field.counter }}</span>
			</div>
		</div>
		<p v-if="field.description" class="bo-help">{{ field.description }}</p>
	</fieldset>

	<div v-else-if="visible && field.type === 'checkbox'" class="bo-field">
		<label class="bo-check">
			<input type="checkbox" :id="field.id" :name="field.name" value="1" :checked="model[field.name]" :disabled="field.disabled"
				@change="update(field, $event.target.checked)"> {{ field.label }}
		</label>
		<span v-if="field.errors.length" class="bo-field-error">{{ field.errors.join(' ') }}</span>
		<p v-if="field.description" class="bo-help">{{ field.description }}</p>
	</div>

	<ImageField v-else-if="visible && field.type === 'image'" :field="field" />

	<FileField v-else-if="visible && ['file', 'uploads'].includes(field.type)" :field="field" />

	<RelationField v-else-if="visible && ['relation', 'relations'].includes(field.type)" :field="field" />

	<RowsField v-else-if="visible && field.type === 'rows'" :field="field" />

	<div v-else-if="visible" class="bo-field">
		<label :for="field.id">{{ field.label }} <span v-if="field.required" class="bo-req" aria-hidden="true">*</span></label>
		<select v-if="field.type === 'select'" :id="field.id" :name="field.name" :class="['bo-input', { 'is-invalid': field.errors.length }]"
			:required="field.required" :disabled="field.disabled" :value="model[field.name]" @change="update(field, $event.target.value)">
			<option v-if="field.prompt !== null" value="">{{ field.prompt }}</option>
			<option v-for="item in field.items" :key="item.value" :value="item.value">{{ item.label }}</option>
		</select>
		<RichText v-else-if="rich" :control="field" :scripts="field.editorScripts" :required="field.required" />
		<textarea v-else-if="field.type === 'textarea'" :id="field.id" :name="field.name" :class="['bo-input', { 'is-invalid': field.errors.length, 'bo-code': field.code }]"
			:required="field.required" :disabled="field.disabled" :value="model[field.name]" @input="update(field, $event.target.value)"></textarea>
		<div v-else-if="isText(field.type)" :class="{ 'bo-input-group': field.prefix }">
			<span v-if="field.prefix" class="bo-input-prefix">{{ field.prefix }}</span>
			<input :id="field.id" :type="inputType(field)" :name="field.name"
				:class="['bo-input', { 'is-invalid': field.errors.length, 'bo-input-date': ['date', 'datetime'].includes(field.type), 'bo-code': field.code }]"
				:required="field.required" :disabled="field.disabled" :value="model[field.name]" @input="update(field, $event.target.value)">
		</div>
		<span v-if="field.errors.length" class="bo-field-error">{{ field.errors.join(' ') }}</span>
		<span v-if="field.counter" class="bo-help">{{ String(model[field.name] ?? '').length }} / {{ field.counter }}</span>
		<p v-if="field.description" class="bo-help">{{ field.description }}</p>
	</div>
</template>
