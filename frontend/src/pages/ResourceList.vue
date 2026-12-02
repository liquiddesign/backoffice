<script setup>
// Seznam agendy (data: Backoffice\Resource\List\ListControl::pageProps). Akce jdou stejným
// formulářem jako v Latte: POST na submit! s action, ids[] a row[id][sloupec].
import { computed, reactive, ref } from 'vue';
import Icon from '../components/Icon.vue';

const props = defineProps({
	search: { type: Object, default: null },
	filters: { type: Array, default: () => [] },
	filterHidden: { type: Object, default: () => ({}) },
	filterAction: { type: String, required: true },
	activeFilters: { type: Array, default: () => [] },
	resetHref: { type: String, required: true },
	columns: { type: Array, required: true },
	rows: { type: Array, required: true },
	submitUrl: { type: String, required: true },
	selection: Boolean,
	editable: Boolean,
	canReorder: Boolean,
	bulkActions: { type: Array, default: () => [] },
	bulkDelete: Boolean,
	pager: { type: Object, required: true },
});

const selected = ref([]);
// Upravené hodnoty buněk podle jména pole (row[id][sloupec]). Bez nich by překreslení tabulky
// vrátilo do polí původní hodnoty ze serveru.
const edits = reactive({});

// Pořadí přetažením (canReorder): řádky se přeskládají a pole pořadí dostanou hodnoty, které
// řádky na stránce už měly (jako v Latte seznamu) — ostatní stránky se tím nerozhodí.
const rowsById = Object.fromEntries(props.rows.map((row) => [row.id, row]));
const order = ref(props.rows.map((row) => row.id));
const orderedRows = computed(() => order.value.map((id) => rowsById[id]));
const priorityIndex = props.columns.findIndex((column) => column.type === 'priority');
const priorities = priorityIndex < 0 ? [] : props.rows.map((row) => parseInt(row.cells[priorityIndex].value, 10) || 0).sort((a, b) => a - b);
const uniquePriorities = priorities.every((value, index) => index === 0 || value !== priorities[index - 1]);
const draggable = ref(null);
const dragging = ref(null);

function renumber() {
	order.value.forEach((id, index) => {
		const cell = rowsById[id].cells[priorityIndex];
		const value = String(uniquePriorities ? priorities[index] : priorities[0] + index);

		if ((edits[cell.name] ?? cell.value) !== value) {
			edits[cell.name] = value;
			changed.add(cell.name);
		}
	});
}

function move(id, offset) {
	const list = [...order.value];
	const from = list.indexOf(id);
	const to = from + offset;

	if (to < 0 || to >= list.length) {
		return;
	}

	list.splice(to, 0, list.splice(from, 1)[0]);
	order.value = list;
	renumber();
}

function onDragOver(event, id) {
	if (!dragging.value || dragging.value === id) {
		return;
	}

	const rect = event.currentTarget.getBoundingClientRect();
	const list = order.value.filter((item) => item !== dragging.value);
	const index = list.indexOf(id) + (event.clientY > rect.top + rect.height / 2 ? 1 : 0);
	list.splice(index, 0, dragging.value);
	order.value = list;
}

function onDragEnd() {
	dragging.value = null;
	draggable.value = null;
	renumber();
}
const changed = reactive(new Set());
const filterForm = ref(null);
const query = ref(props.search ? props.search.value : '');
const perPageForm = ref(null);

const allSelected = computed(() => props.rows.length > 0 && selected.value.length === props.rows.length);
const selectionLabel = computed(() => {
	const count = selected.value.length;

	if (count === 0) {
		return 'Nic nevybráno';
	}

	return 'Vybráno: ' + count;
});
const columnCount = computed(() => props.columns.length + 1 + (props.selection ? 1 : 0) + (props.canReorder ? 1 : 0));

function toggleAll(event) {
	selected.value = event.target.checked ? props.rows.map((row) => row.id) : [];
}

function edit(name, value) {
	edits[name] = value;
	changed.add(name);
}

function submitFilter() {
	filterForm.value.requestSubmit();
}

function submitPerPage() {
	perPageForm.value.requestSubmit();
}
</script>

<template>
	<section v-if="search || filters.length" class="bo-card bo-filter" aria-label="Filtr">
		<form ref="filterForm" method="get" :action="filterAction" class="bo-filter-row" role="search">
			<input v-for="(value, name) in filterHidden" :key="name" type="hidden" :name="name" :value="value">
			<div v-if="search" class="bo-filter-item bo-filter-search">
				<label class="bo-filter-label" for="bo-list-q">Hledat</label>
				<div class="bo-search-input">
					<Icon name="search" :size="16" />
					<input id="bo-list-q" class="bo-input" type="search" :name="search.name" v-model="query" :placeholder="search.placeholder">
				</div>
			</div>
			<div v-for="filter in filters" :key="filter.name" class="bo-filter-item">
				<label class="bo-filter-label" :for="'bo-list-' + filter.name">{{ filter.label }}</label>
				<select :id="'bo-list-' + filter.name" class="bo-input" :name="filter.name" @change="submitFilter">
					<option v-if="filter.prompt !== null" value="">{{ filter.prompt }}</option>
					<option v-for="item in filter.items" :key="item.value" :value="item.value" :selected="item.value === filter.value">{{ item.label }}</option>
				</select>
			</div>
			<button type="submit" class="bo-btn bo-btn-primary">Filtrovat</button>
		</form>
		<div v-if="activeFilters.length" class="bo-active-filters">
			<span class="bo-muted">Aktivní filtry:</span>
			<span v-for="active in activeFilters" :key="active.label" class="bo-pill bo-pill-brand bo-pill-removable">
				{{ active.label }}<a :href="active.href" :aria-label="'Odebrat filtr ' + active.label">×</a>
			</span>
			<a :href="resetHref" class="bo-active-filters-reset">Zrušit vše</a>
		</div>
	</section>

	<section class="bo-card bo-list" aria-label="Seznam">
		<form method="post" :action="submitUrl">
			<!-- Výchozí tlačítko (Enter v poli): uložit, ne smazat první řádek. -->
			<button type="submit" name="action" value="save" class="bo-sr-only" tabindex="-1" aria-hidden="true"></button>
			<div class="bo-table-wrap">
				<table class="bo-table bo-list-table">
					<thead>
						<tr>
							<th v-if="selection" class="bo-th-check"><input type="checkbox" class="bo-chk" aria-label="Vybrat vše" :checked="allSelected" @change="toggleAll"></th>
							<th v-if="canReorder" class="bo-th-grip"><span class="bo-sr-only">Přetáhnout</span></th>
							<th v-for="column in columns" :key="column.key" :class="{ 'bo-th-narrow': column.narrow }">
								<a v-if="column.sortHref" :href="column.sortHref" :class="['bo-th-sort', { 'is-active': column.sorted }]">
									{{ column.label }}
									<Icon v-if="column.sorted" :name="column.sorted === 'ASC' ? 'chevron-up' : 'chevron-down'" :size="14" />
								</a>
								<template v-else>{{ column.label }}</template>
							</th>
							<th class="bo-th-actions"><span class="bo-sr-only">Akce</span></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in orderedRows" :key="row.id" :draggable="draggable === row.id" :class="{ 'is-dragging': dragging === row.id }"
							@dragstart="dragging = row.id" @dragover.prevent="onDragOver($event, row.id)" @dragend="onDragEnd">
							<td v-if="selection" class="bo-td-check"><input v-model="selected" type="checkbox" class="bo-chk" name="ids[]" :value="row.id" aria-label="Vybrat řádek"></td>
							<td v-if="canReorder" class="bo-td-grip">
								<button type="button" class="bo-grip" aria-label="Přesunout (šipky nahoru a dolů)" title="Přetažením změníte pořadí"
									@pointerdown="draggable = row.id" @keydown.up.prevent="move(row.id, -1)" @keydown.down.prevent="move(row.id, 1)"><Icon name="grip" :size="16" /></button>
							</td>
							<td v-for="(cell, index) in row.cells" :key="columns[index].key" :class="{ 'bo-mono': columns[index].mono }">
								<span v-if="cell.kind === 'mutations'" class="bo-pills">
									<span v-for="pill in cell.pills" :key="pill.code" :class="['bo-pill', { 'bo-pill-brand': pill.filled }]" :title="pill.filled ? 'vyplněno' : 'nevyplněno'">{{ pill.code.toUpperCase() }}</span>
								</span>
								<template v-else-if="cell.kind === 'image'">
									<img v-if="cell.src" :src="cell.src" alt="" class="bo-cell-image" loading="lazy">
									<span v-else class="bo-cell-image bo-cell-image-empty" aria-label="bez obrázku"></span>
								</template>
								<template v-else-if="cell.kind === 'file'">
									<a v-if="cell.href" :href="cell.href" target="_blank" rel="noopener" class="bo-nowrap"><Icon name="file" :size="14" /> {{ cell.filename }}</a>
									<span v-else class="bo-muted">{{ cell.filename || '—' }}</span>
								</template>
								<template v-else-if="cell.kind === 'usage'">
									<a v-if="cell.count" :href="cell.href" title="Kde se používá">{{ cell.count }}×</a>
									<span v-else class="bo-muted" title="Nikde se nepoužívá">—</span>
								</template>
								<span v-else-if="cell.kind === 'status' && cell.label" :class="['bo-pill', 'bo-pill-' + cell.variant]">{{ cell.label }}</span>
								<template v-else-if="cell.kind === 'checkbox'">
									<template v-if="cell.name">
										<input type="hidden" :name="cell.name" value="0">
										<input type="checkbox" role="switch" class="bo-switch" :name="cell.name" value="1" :checked="edits[cell.name] ?? cell.checked" :aria-label="columns[index].label" @change="edit(cell.name, $event.target.checked)">
									</template>
									<template v-else-if="cell.checked"><Icon name="check" :size="16" /><span class="bo-sr-only">ano</span></template>
									<span v-else class="bo-muted">—</span>
								</template>
								<input v-else-if="cell.kind === 'input'" :type="cell.input" :step="cell.input === 'number' ? 1 : null"
									:class="['bo-input', 'bo-cell-input', { 'bo-cell-number': cell.input === 'number' }]" :name="cell.name" :value="edits[cell.name] ?? cell.value"
									:aria-label="columns[index].label" @input="edit(cell.name, $event.target.value)">
								<template v-else>
									<span v-if="cell.indent" class="bo-tree-indent" aria-hidden="true">{{ '— '.repeat(cell.indent) }}</span>
									<a v-if="cell.editHref" class="bo-cell-link" :href="cell.editHref">{{ cell.text === '' ? '(bez názvu)' : cell.text }}</a>
									<span v-else-if="cell.text === ''" class="bo-muted">—</span>
									<a v-else-if="cell.url" :href="cell.url" target="_blank" rel="noopener">{{ cell.text }} <Icon name="external" :size="12" /></a>
									<template v-else>{{ cell.text }}</template>
								</template>
							</td>
							<td class="bo-td-actions">
								<div class="bo-row-actions">
									<a v-if="row.editHref" class="bo-btn bo-btn-ghost bo-btn-icon" :href="row.editHref" aria-label="Upravit" title="Upravit"><Icon name="edit" :size="16" /></a>
									<span v-if="row.locked" class="bo-muted bo-lock" :title="row.locked" :aria-label="row.locked"><Icon name="lock" :size="15" /></span>
									<span v-if="row.deleteBlocked" class="bo-btn bo-btn-ghost bo-btn-icon bo-muted" :title="row.deleteBlocked" :aria-label="row.deleteBlocked" aria-disabled="true"><Icon name="trash" :size="16" /></span>
									<a v-if="row.deleteUsageHref" class="bo-btn bo-btn-ghost bo-btn-icon bo-btn-danger-text" :href="row.deleteUsageHref" aria-label="Smazat (používá se na stránkách)" title="Smazat — používá se na stránkách"><Icon name="trash" :size="16" /></a>
									<button v-if="row.canDelete" type="submit" name="action" :value="'delete-row:' + row.id" class="bo-btn bo-btn-ghost bo-btn-icon bo-btn-danger-text"
										aria-label="Smazat" title="Smazat" data-bo-confirm="Smazat záznam?"><Icon name="trash" :size="16" /></button>
								</div>
							</td>
						</tr>
						<tr v-if="!rows.length">
							<td :colspan="columnCount + 1" class="bo-empty">
								<template v-if="activeFilters.length">Filtru nic neodpovídá. <a :href="resetHref">Zrušit filtry</a></template>
								<template v-else>Zatím žádné záznamy.</template>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="bo-listbar">
				<template v-if="selection">
					<span class="bo-listbar-sel">{{ selectionLabel }}</span>
					<button v-for="action in bulkActions" :key="action.action" type="submit" name="action" :value="action.action" class="bo-btn bo-btn-outline bo-btn-sm" :disabled="!selected.length">{{ action.label }}</button>
					<button v-if="bulkDelete" type="submit" name="action" value="delete" class="bo-btn bo-btn-sm bo-btn-danger-outline" data-bo-confirm="Smazat vybrané záznamy?" :disabled="!selected.length">
						<Icon name="trash" :size="16" />Smazat
					</button>
				</template>
				<template v-if="editable && rows.length">
					<span class="bo-listbar-state">{{ changed.size ? 'Neuložené změny' : (canReorder ? 'Pořadí změníte přetažením za úchyt' : 'Hodnoty upravíte přímo v řádcích') }}</span>
					<button type="submit" name="action" value="save" class="bo-btn bo-btn-primary bo-btn-sm" :disabled="!changed.size">Uložit vše</button>
				</template>
				<span class="bo-spacer"></span>
				<span class="bo-muted bo-hide-sm"><template v-if="pager.total > 0">{{ pager.first }}–{{ pager.last }} z </template>{{ pager.total }}</span>
				<label v-if="pager.total > Math.min(...pager.perPageOptions)" class="bo-muted bo-hide-sm bo-listbar-perpage">Na stránce
					<select class="bo-input" :name="pager.perPageName" form="bo-list-perpage" @change="submitPerPage">
						<option v-for="option in pager.perPageOptions" :key="option" :value="option" :selected="option === pager.perPage">{{ option }}</option>
					</select>
				</label>
				<nav v-if="pager.pages > 1" class="bo-pages" aria-label="Stránkování">
					<a v-if="pager.prevHref" class="bo-pg" :href="pager.prevHref" aria-label="Předchozí stránka">‹</a>
					<template v-for="(number, index) in pager.numbers" :key="index">
						<span v-if="number === null" class="bo-muted bo-pg-gap">…</span>
						<span v-else-if="!number.href" class="bo-pg is-current" aria-current="page">{{ number.number }}</span>
						<a v-else class="bo-pg" :href="number.href">{{ number.number }}</a>
					</template>
					<a v-if="pager.nextHref" class="bo-pg" :href="pager.nextHref" aria-label="Další stránka">›</a>
				</nav>
			</div>
		</form>
		<form id="bo-list-perpage" ref="perPageForm" method="get" :action="pager.perPageAction" hidden></form>
	</section>
</template>
