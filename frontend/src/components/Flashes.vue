<script setup>
// Zprávy po akci (flashMessage); „Vrátit“ je POST formulář jako v Latte layoutu.
import { ref, watch } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({ flashes: { type: Array, default: () => [] } });
const shown = ref([...props.flashes]);

watch(() => props.flashes, (value) => {
	shown.value = [...value];
});
</script>

<template>
	<div v-if="shown.length" class="bo-flashes" role="status">
		<div v-for="(flash, index) in shown" :key="index" :class="['bo-flash', 'bo-flash-' + flash.type]">
			<span>{{ flash.message }}</span>
			<form v-if="flash.undo" method="post" :action="flash.undo" class="bo-flash-undo"><button type="submit">Vrátit</button></form>
			<button type="button" class="bo-flash-close" aria-label="Zavřít" @click="shown.splice(index, 1)"><Icon name="close" :size="14" /></button>
		</div>
	</div>
</template>
