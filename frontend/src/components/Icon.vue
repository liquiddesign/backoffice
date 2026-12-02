<script setup>
import { icons } from '../icons.js';

defineProps({
	name: { type: String, default: 'dot' },
	size: { type: Number, default: 18 },
});
</script>

<template>
	<svg class="bo-ic" :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
		stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" v-html="icons[name] || icons.dot"></svg>
</template>
