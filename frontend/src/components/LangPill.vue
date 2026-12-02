<script setup>
// Štítek jazyka s vlajkou (jako Backoffice\Shell\Flags v Latte).
defineProps({ code: { type: String, required: true } });
</script>

<template>
	<span class="bo-lang">
		<svg v-if="code === 'cs'" width="18" height="12" viewBox="0 0 30 20" aria-hidden="true"><rect width="30" height="10" fill="#fff" /><rect y="10" width="30" height="10" fill="#d7141a" /><path d="M0 0 15 10 0 20Z" fill="#11457e" /><rect x=".5" y=".5" width="29" height="19" fill="none" stroke="rgba(0,0,0,.18)" /></svg>
		<svg v-else-if="code === 'en'" width="18" height="12" viewBox="0 0 60 40" aria-hidden="true"><rect width="60" height="40" fill="#012169" /><path d="M0 0 60 40M60 0 0 40" stroke="#fff" stroke-width="8" /><path d="M0 0 60 40M60 0 0 40" stroke="#c8102e" stroke-width="3" /><path d="M30 0v40M0 20h60" stroke="#fff" stroke-width="12" /><path d="M30 0v40M0 20h60" stroke="#c8102e" stroke-width="7" /></svg>
		{{ code.toUpperCase() }}
	</span>
</template>
