<script setup>
import { computed, watchEffect } from 'vue';
import { app, knownPages } from './router.js';
import Shell from './components/Shell.vue';
import ResourceList from './pages/ResourceList.vue';
import ResourceForm from './pages/ResourceForm.vue';
import CalendarView from './pages/CalendarView.vue';
import RowListView from './pages/RowListView.vue';

// Stránky podle jména komponenty, které posílá server (sendPage).
const pages = { ResourceList, ResourceForm, CalendarView, RowListView };
Object.keys(pages).forEach((name) => knownPages.add(name));
const page = computed(() => app.page);
const component = computed(() => pages[page.value.component] ?? null);

watchEffect(() => {
	const env = page.value.shell.environment;
	document.body.className = 'bo-body' + (env ? ' bo-env-' + env : '');
});
</script>

<template>
	<Shell :shell="page.shell" :flashes="page.flashes">
		<component :is="component" v-if="component" :key="app.version" v-bind="page.props" />
		<p v-else class="bo-empty">Stránku „{{ page.component }}“ aplikace nezná.</p>
	</Shell>
</template>
