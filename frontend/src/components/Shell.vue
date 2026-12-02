<script setup>
// Rám administrace: menu vlevo, horní lišta, fialová hlavička stránky, zprávy. Stejné třídy jako
// Latte layout (Shell/templates/@layout.latte), takže vzhled dává dist/backoffice.css.
import { onMounted, ref } from 'vue';
import { app } from '../router.js';
import Icon from './Icon.vue';
import Flashes from './Flashes.vue';

defineProps({
	shell: { type: Object, required: true },
	flashes: { type: Array, default: () => [] },
});

const STORAGE_KEY = 'backoffice.sideCollapsed';
const root = document.documentElement;
const collapsed = ref(false);

onMounted(() => {
	try {
		collapsed.value = window.localStorage.getItem(STORAGE_KEY) === '1';
	} catch (e) {
		collapsed.value = false;
	}

	root.classList.toggle('bo-side-collapsed', collapsed.value);
});

function toggleSide() {
	if (window.matchMedia('(max-width: 960px)').matches) {
		root.classList.toggle('bo-side-open');

		return;
	}

	collapsed.value = !collapsed.value;
	root.classList.toggle('bo-side-collapsed', collapsed.value);

	try {
		window.localStorage.setItem(STORAGE_KEY, collapsed.value ? '1' : '0');
	} catch (e) {
		// Bez úložiště se volba jen nepamatuje.
	}
}
</script>

<template>
	<div class="bo-env-stripe" v-if="shell.environmentLabel"></div>
	<div class="bo-app" data-bo-app :aria-busy="app.loading ? 'true' : 'false'">
		<aside class="bo-side" id="bo-side" aria-label="Hlavní menu">
			<a class="bo-brand" :href="shell.dashboardHref || '#'">
				<span class="bo-brand-mark"><Icon name="logo" :size="20" /></span>
				<span class="bo-brand-text">
					<strong>{{ shell.appTitle }}</strong>
					<small v-if="shell.subtitle">{{ shell.subtitle }}</small>
				</span>
			</a>
			<nav class="bo-nav">
				<template v-for="group in shell.navigation" :key="group.title">
					<div class="bo-nav-group">{{ group.title }}</div>
					<a v-for="item in group.items" :key="item.label" :class="['bo-nav-a', { 'is-active': item.active }]" :href="item.href || '#'"
						:aria-current="item.active ? 'page' : null">
						<Icon :name="item.icon" />
						<span>{{ item.label }}</span>
					</a>
				</template>
			</nav>
		</aside>

		<div class="bo-main">
			<header class="bo-top">
				<button type="button" class="bo-btn bo-btn-ghost bo-btn-icon" aria-controls="bo-side" :aria-label="collapsed ? 'Rozbalit menu' : 'Sbalit menu'" @click="toggleSide">
					<Icon name="menu" />
				</button>
				<button type="button" class="bo-search" disabled title="Hledání připravujeme">
					<Icon name="search" :size="16" />
					<span>Hledat…</span>
					<kbd class="bo-kbd">Ctrl K</kbd>
				</button>
				<span v-if="shell.environmentLabel" class="bo-pill bo-env-pill"><span class="bo-env-dot"></span>{{ shell.environmentLabel }}</span>
				<span class="bo-spacer"></span>
				<a v-if="shell.webUrl" class="bo-btn bo-btn-ghost bo-hide-sm" :href="shell.webUrl" target="_blank" rel="noopener">
					<Icon name="external" :size="16" /> Web
				</a>
				<span v-if="shell.user" class="bo-user">
					<span class="bo-avatar" aria-hidden="true">{{ shell.userInitials }}</span>
					<span class="bo-hide-sm">{{ shell.user }}</span>
				</span>
				<a v-if="shell.signOutHref" class="bo-btn bo-btn-ghost bo-btn-icon" :href="shell.signOutHref" aria-label="Odhlásit" title="Odhlásit" data-bo-native>
					<Icon name="logout" />
				</a>
			</header>

			<main class="bo-page" id="bo-content">
				<div class="bo-page-head">
					<div class="bo-page-title">
						<nav v-if="shell.breadcrumbs.length" class="bo-crumbs" aria-label="Drobečková navigace">
							<template v-for="(crumb, index) in shell.breadcrumbs" :key="index">
								<a v-if="crumb.href && index < shell.breadcrumbs.length - 1" :href="crumb.href">{{ crumb.label }}</a>
								<span v-else>{{ crumb.label }}</span>
								<span v-if="index < shell.breadcrumbs.length - 1" class="bo-crumb-sep" aria-hidden="true">/</span>
							</template>
						</nav>
						<h1 v-if="shell.title">{{ shell.title }}</h1>
					</div>
					<!-- Tlačítka hlavičky skládá server (Html z presenteru, důvěryhodné). -->
					<div v-if="shell.buttons.length" class="bo-page-actions" v-html="shell.buttons.join('')"></div>
				</div>

				<Flashes :flashes="flashes" />

				<slot />
			</main>
		</div>
	</div>
</template>
