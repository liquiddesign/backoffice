<script setup>
// Pole obrázku (Field::TYPE_IMAGE). Soubor se odesílá v běžném <input type="file"> s formulářem,
// náhled vybraného souboru je jen v prohlížeči. Odstranění = zaškrtávátko <jméno>__remove, smaže
// se až po uložení. Kompaktní varianta (provide 'compact') je jeden řádek pro úpravu v seznamu.
import { computed, inject, onBeforeUnmount, ref } from 'vue';
import Icon from '../components/Icon.vue';

const props = defineProps({ field: { type: Object, required: true } });
const touch = inject('touch');
const compact = inject('compact', false);

const input = ref(null);
const picked = ref(null);
const remove = ref(Boolean(props.field.remove?.value));
const dragover = ref(false);

const preview = computed(() => picked.value?.url ?? (remove.value ? null : props.field.imageUrl));
const hasCurrent = computed(() => Boolean(props.field.imageUrl));

// Adresu náhledu uvolnit až po překreslení, jinak by <img> ještě sáhl na zrušený blob.
function release() {
	if (picked.value) {
		const { url } = picked.value;
		setTimeout(() => URL.revokeObjectURL(url), 1000);
	}
}

function pick(files) {
	const file = files?.[0];

	if (!file) {
		return;
	}

	release();
	picked.value = { url: URL.createObjectURL(file), name: file.name };
	remove.value = false;
	touch();
}

function onDrop(event) {
	dragover.value = false;
	const file = event.dataTransfer?.files?.[0];

	if (!file || props.field.disabled) {
		return;
	}

	// Přetažený soubor do skutečného pole, ať odejde s formulářem.
	const transfer = new DataTransfer();
	transfer.items.add(file);
	input.value.files = transfer.files;
	pick(transfer.files);
}

function clear() {
	if (picked.value) {
		release();
		picked.value = null;
		input.value.value = '';
	} else {
		remove.value = true;
	}

	touch();
}

function undoRemove() {
	remove.value = false;
	touch();
}

onBeforeUnmount(release);
</script>

<template>
	<div :class="['bo-field', { 'bo-field-image-compact': compact }]">
		<label v-if="!compact" :for="field.id">{{ field.label }} <span v-if="field.required" class="bo-req" aria-hidden="true">*</span></label>
		<input v-if="remove" type="hidden" :name="field.remove.name" value="1">

		<div v-if="compact" :class="['bo-image-compact', { 'is-dragover': dragover, 'is-invalid': field.errors.length }]"
			@dragover.prevent="dragover = true" @dragleave="dragover = false" @drop.prevent="onDrop">
			<span class="bo-image-compact-label">{{ field.label }} <span v-if="field.required" class="bo-req" aria-hidden="true">*</span></span>
			<span class="bo-image-compact-thumb">
				<img v-if="preview" :src="preview" alt="">
				<Icon v-else name="image" :size="18" />
			</span>
			<label class="bo-btn bo-btn-outline bo-btn-sm bo-image-pick">
				<input ref="input" :id="field.id" type="file" :name="field.name" :accept="field.accept" :disabled="field.disabled"
					class="bo-sr-only" @change="pick($event.target.files)">
				{{ preview ? 'Změnit obrázek' : 'Vybrat obrázek' }}
			</label>
			<button v-if="preview && !field.required" type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="clear">{{ picked && hasCurrent ? 'Vrátit původní' : 'Odebrat' }}</button>
			<button v-if="remove && !picked" type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="undoRemove">Vrátit obrázek</button>
			<span class="bo-help bo-ellipsis" :title="field.description">{{ picked ? picked.name : (remove ? 'Obrázek se po uložení smaže.' : field.description) }}</span>
		</div>

		<template v-else>
			<div :class="['bo-image', { 'has-image': preview, 'is-invalid': field.errors.length, 'is-dragover': dragover }]"
				@dragover.prevent="dragover = true" @dragleave="dragover = false" @drop.prevent="onDrop">
				<div class="bo-image-thumb">
					<img v-if="preview" :src="preview" alt="">
					<span v-else class="bo-image-empty">Bez obrázku</span>
				</div>
				<div class="bo-image-drop">
					<input ref="input" :id="field.id" type="file" :name="field.name" :accept="field.accept" :disabled="field.disabled"
						class="bo-image-input" @change="pick($event.target.files)">
					<span class="bo-image-text">
						<template v-if="picked">{{ picked.name }} — <u>vybrat jiný</u></template>
						<template v-else>{{ preview ? 'Přetáhněte nový obrázek, nebo ' : 'Přetáhněte obrázek, nebo ' }}<u>vyberte</u></template>
					</span>
					<span class="bo-help">JPG, PNG, GIF nebo WebP; na webu se použije i WebP verze</span>
				</div>
			</div>
			<div v-if="(preview || remove) && !field.required" class="bo-image-actions">
				<button v-if="preview" type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="clear">
					<Icon name="trash" :size="14" /> {{ picked ? (hasCurrent ? 'Vrátit původní obrázek' : 'Zrušit výběr') : 'Odstranit obrázek' }}
				</button>
				<template v-if="remove && !picked">
					<span class="bo-help">Obrázek se po uložení smaže.</span>
					<button type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="undoRemove">Vrátit</button>
				</template>
			</div>
		</template>

		<span v-if="field.errors.length" class="bo-field-error">{{ field.errors.join(' ') }}</span>
		<p v-if="field.description && !compact" class="bo-help">{{ field.description }}</p>
	</div>
</template>
