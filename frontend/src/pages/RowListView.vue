<script setup>
// Řádky s náhledem (data: Backoffice\Resource\View\RowListView::pageProps). Pořadí přetažením nebo
// šipkami na úchytu se uloží hned (po šipkách s krátkým zpožděním), přepínač Zobrazit na webu také;
// úprava rozbalená v řádku, nebo odkaz na stránku záznamu.
import { computed, ref } from 'vue';
import { visit } from '../router.js';
import { formModel } from '../formModel.js';
import FormFields from '../components/FormFields.vue';
import Icon from '../components/Icon.vue';

const props = defineProps({
	rows: { type: Array, default: () => [] },
	preview: { type: Object, default: null },
	hint: { type: String, required: true },
	hintReorder: { type: String, default: null },
	count: { type: String, default: null },
	canEdit: Boolean,
	canReorder: Boolean,
	inline: Boolean,
	isNew: Boolean,
	editForm: { type: Object, default: null },
	reorderUrl: { type: String, default: null },
	addHref: { type: String, default: null },
	closeHref: { type: String, required: true },
	layout: { type: String, default: 'rows' },
	wideImage: Boolean,
	numbered: Boolean,
	texts: { type: Object, required: true },
});

const editModel = formModel(props.editForm);

// Pořadí.
const rowsById = Object.fromEntries(props.rows.map((row) => [row.id, row]));
const initialOrder = props.rows.map((row) => row.id).join(',');
const order = ref(props.rows.map((row) => row.id));
const orderedRows = computed(() => order.value.map((id) => rowsById[id]));
const draggable = ref(null);
const dragging = ref(null);
const saving = ref(false);
let timer = null;

function saveOrder() {
	clearTimeout(timer);

	if (!props.reorderUrl || order.value.join(',') === initialOrder) {
		return;
	}

	const body = new FormData();
	order.value.forEach((id) => body.append('ids[]', id));
	saving.value = true;
	visit(props.reorderUrl, { method: 'POST', body, keepScroll: true });
}

function move(id, offset, event) {
	const list = [...order.value];
	const from = list.indexOf(id);
	const to = from + offset;

	if (to < 0 || to >= list.length) {
		return;
	}

	list.splice(from, 1);
	list.splice(to, 0, id);
	order.value = list;
	const grip = event.currentTarget;
	requestAnimationFrame(() => grip.focus());
	clearTimeout(timer);
	timer = setTimeout(saveOrder, 700);
}

function onDragOver(event, id) {
	if (!dragging.value || dragging.value === id) {
		return;
	}

	const rect = event.currentTarget.getBoundingClientRect();
	const list = order.value.filter((item) => item !== dragging.value);
	// Karty v mřížce: rozhoduje vodorovná poloha, řádky: svislá.
	const after = props.layout === 'cards' ? event.clientX > rect.left + rect.width / 2 : event.clientY > rect.top + rect.height / 2;
	const index = list.indexOf(id) + (after ? 1 : 0);
	list.splice(index, 0, dragging.value);
	order.value = list;
}

function onDragStart(event, id) {
	dragging.value = id;
	event.dataTransfer.effectAllowed = 'move';
	event.dataTransfer.setData('text/plain', '');
}

function onDragEnd() {
	dragging.value = null;
	draggable.value = null;
	saveOrder();
}

// Přepínač Zobrazit na webu: hidden = !zapnuto.
function toggle(row, shown) {
	const body = new FormData();
	body.append('value', shown ? '0' : '1');
	visit(row.switchUrl, { method: 'POST', body, keepScroll: true });
}

const rowLabel = (row, index) => row.title ?? String(index + 1);
const cards = props.layout === 'cards';
</script>

<template>
	<div v-if="cards" class="bo-stack">
		<div class="bo-cards-hint" role="status">
			<Icon name="info" :size="18" />
			<span class="bo-grow">{{ hint }}</span>
			<span v-if="hintReorder" class="bo-muted"><Icon name="grip" :size="14" /> {{ hintReorder }}</span>
			<span v-if="count" class="bo-muted">{{ count }}</span>
		</div>
		<div :class="['bo-cards', { 'is-saving': saving }]" :aria-label="texts.list">
			<article v-for="(row, index) in orderedRows" :id="'row-' + row.id" :key="row.id"
				:class="['bo-cards-item', { 'is-muted': !row.shown, 'is-dragging': dragging === row.id }]"
				:draggable="draggable === row.id" @dragstart="onDragStart($event, row.id)" @dragover.prevent="onDragOver($event, row.id)" @dragend="onDragEnd">
				<div class="bo-cards-media">
					<img v-if="row.image" :src="row.image" alt="" loading="lazy">
					<span v-if="numbered" class="bo-cards-num">{{ index + 1 }}</span>
					<strong class="bo-cards-title">{{ row.title ?? texts.untitled }}</strong>
				</div>
				<div class="bo-cards-body">
					<span v-if="row.pills.length || row.hidden" class="bo-pills">
						<span v-for="pill in row.pills" :key="pill.text" :class="['bo-pill', 'bo-pill-' + pill.tone]" :title="pill.title">{{ pill.text }}</span>
						<span v-if="row.hidden" class="bo-pill bo-pill-mute">{{ texts.hidden }}</span>
					</span>
					<span class="bo-mono bo-muted bo-ellipsis">{{ row.line ?? '—' }}</span>
					<div class="bo-cards-foot">
						<button v-if="canReorder" type="button" class="bo-grip" :aria-label="'Přesunout ' + rowLabel(row, index) + ' (šipky)'" title="Přetáhnout"
							@pointerdown="draggable = row.id" @keydown.up.prevent="move(row.id, -1, $event)" @keydown.left.prevent="move(row.id, -1, $event)"
							@keydown.down.prevent="move(row.id, 1, $event)" @keydown.right.prevent="move(row.id, 1, $event)"><Icon name="grip" :size="16" /></button>
						<label v-if="row.switchUrl" class="bo-cards-switch">
							<input type="checkbox" role="switch" class="bo-switch" :checked="!row.hidden" :title="texts.switch" @change="toggle(row, $event.target.checked)">
							{{ texts.switchShort }}
						</label>
						<span class="bo-grow"></span>
						<a class="bo-btn bo-btn-ghost bo-btn-sm" :href="row.editHref"><Icon name="edit" :size="14" /> {{ canEdit ? 'Upravit' : 'Zobrazit' }}</a>
					</div>
				</div>
			</article>
			<a v-if="addHref" class="bo-cards-add" :href="addHref">
				<Icon name="plus" :size="26" />
				{{ texts.add }}
				<span v-if="texts.addText" class="bo-muted">{{ texts.addText }}</span>
			</a>
			<div v-if="!rows.length && !addHref" class="bo-rowlist-empty">{{ texts.empty }}</div>
		</div>
	</div>

	<div v-else :class="{ 'bo-split': preview }">
		<section :class="['bo-card', { 'bo-split-main': preview }]" :aria-label="texts.list" style="overflow: hidden">
			<div class="bo-rowlist-hint">
				<Icon :name="canReorder ? 'grip' : 'info'" :size="14" />
				<span>{{ hint }}</span>
				<span v-if="hintReorder">{{ hintReorder }}</span>
				<span v-if="count">{{ count }}</span>
			</div>

			<div :class="['bo-rowlist', { 'is-saving': saving }]">
				<div v-for="(row, index) in orderedRows" :id="'row-' + row.id" :key="row.id"
					:class="['bo-rowlist-item', { 'is-open': row.open, 'is-muted': !row.shown, 'is-dragging': dragging === row.id }]"
					:draggable="draggable === row.id" @dragstart="onDragStart($event, row.id)" @dragover.prevent="onDragOver($event, row.id)" @dragend="onDragEnd">
					<div class="bo-rowlist-row">
						<button v-if="canReorder" type="button" class="bo-grip" :aria-label="'Přesunout ' + rowLabel(row, index) + ' (šipky nahoru a dolů)'" title="Přetáhnout"
							@pointerdown="draggable = row.id" @keydown.up.prevent="move(row.id, -1, $event)" @keydown.down.prevent="move(row.id, 1, $event)"><Icon name="grip" :size="16" /></button>
						<span v-if="numbered" class="bo-rowlist-num">{{ index + 1 }}</span>
						<span :class="['bo-rowlist-thumb', { 'is-wide': wideImage }]">
							<img v-if="row.image" :src="row.image" alt="" loading="lazy">
							<Icon v-else :name="row.icon" :size="18" />
						</span>
						<span class="bo-rowlist-main">
							<strong>{{ row.title ?? texts.untitled }}</strong>
							<small v-if="row.text">{{ row.text }}</small>
						</span>
						<span class="bo-rowlist-meta">
							<span v-if="row.pills.length || row.hidden" class="bo-pills">
								<span v-for="pill in row.pills" :key="pill.text" :class="['bo-pill', 'bo-pill-' + pill.tone]" :title="pill.title">{{ pill.text }}</span>
								<span v-if="row.hidden" class="bo-pill bo-pill-mute">{{ texts.hidden }}</span>
							</span>
							<span class="bo-mono">{{ row.line ?? '—' }}</span>
							<small v-if="row.note" :class="{ 'is-ok': row.note.tone === 'ok', 'is-warn': row.note.tone === 'warn' }">{{ row.note.text }}</small>
						</span>
						<span class="bo-rowlist-actions">
							<input v-if="row.switchUrl" type="checkbox" role="switch" class="bo-switch" :checked="!row.hidden"
								:aria-label="texts.switch + ': ' + rowLabel(row, index)" :title="texts.switch" @change="toggle(row, $event.target.checked)">
							<template v-if="inline">
								<a v-if="row.editHref" class="bo-btn bo-btn-ghost bo-btn-sm" :href="row.editHref" data-bo-keep-scroll
									:aria-expanded="row.open ? 'true' : 'false'">{{ row.open ? 'Zavřít' : 'Upravit' }}</a>
							</template>
							<a v-else class="bo-btn bo-btn-ghost bo-btn-sm" :href="row.editHref"><Icon name="edit" :size="14" /> {{ canEdit ? 'Upravit' : 'Zobrazit' }}</a>
						</span>
					</div>
					<div v-if="row.open && editForm" class="bo-rowlist-edit">
						<form method="post" :action="editForm.action" enctype="multipart/form-data" class="bo-form-stack bo-form-compact" novalidate>
							<FormFields :form="editForm" :model="editModel" compact />
							<div class="bo-form-actions">
								<span class="bo-grow"></span>
								<!-- Mazání má vlastní formulář: z editačního by odešlo i jeho _do=form-submit. -->
								<button v-if="row.deleteUrl" type="submit" form="bo-rowlist-delete" class="bo-btn bo-btn-ghost bo-btn-sm bo-btn-danger-text">Smazat</button>
								<a class="bo-btn bo-btn-ghost bo-btn-sm" :href="closeHref" data-bo-keep-scroll>Zrušit</a>
								<button type="submit" name="save" value="1" class="bo-btn bo-btn-primary bo-btn-sm">Uložit</button>
							</div>
						</form>
						<form v-if="row.deleteUrl" id="bo-rowlist-delete" method="post" :action="row.deleteUrl" :data-bo-confirm="texts.deleteConfirm"></form>
					</div>
				</div>

				<div v-if="isNew && editForm" id="row-new" class="bo-rowlist-item is-open">
					<div class="bo-rowlist-row">
						<span class="bo-rowlist-thumb"><Icon name="plus" :size="18" /></span>
						<span class="bo-rowlist-main"><strong>{{ texts.newTitle }}</strong><small v-if="texts.newText">{{ texts.newText }}</small></span>
					</div>
					<div class="bo-rowlist-edit">
						<form method="post" :action="editForm.action" enctype="multipart/form-data" class="bo-form-stack bo-form-compact" novalidate>
							<FormFields :form="editForm" :model="editModel" compact />
							<div class="bo-form-actions">
								<span class="bo-grow"></span>
								<a class="bo-btn bo-btn-ghost bo-btn-sm" :href="closeHref" data-bo-keep-scroll>Zrušit</a>
								<button type="submit" name="save" value="1" class="bo-btn bo-btn-primary bo-btn-sm">{{ texts.add }}</button>
							</div>
						</form>
					</div>
				</div>

				<div v-if="!rows.length && !isNew" class="bo-rowlist-empty">{{ texts.empty }}</div>
			</div>

			<a v-if="addHref && !isNew" class="bo-rowlist-add" :href="addHref" data-bo-keep-scroll><Icon name="plus" :size="16" /> {{ texts.add }}</a>
		</section>

		<aside v-if="preview" class="bo-split-side bo-sticky" :aria-label="preview.title">
			<section class="bo-card">
				<div class="bo-card-head"><h2 class="bo-card-label">{{ preview.title }}</h2><span v-if="preview.subtitle" class="bo-muted">{{ preview.subtitle }}</span></div>
				<div class="bo-preview">
					<div class="bo-preview-box">
						<div v-if="preview.heading" class="bo-preview-title">{{ preview.heading }}</div>
						<div class="bo-preview-grid">
							<div v-for="tile in preview.tiles" :key="tile.id" class="bo-preview-tile">
								<img v-if="tile.image" class="bo-preview-img" :src="tile.image" alt="">
								<Icon v-else class="bo-preview-icon" :name="tile.icon" :size="20" />
								<span>{{ tile.title }}</span>
							</div>
						</div>
						<div v-if="!preview.tiles.length" class="bo-muted">{{ preview.empty }}</div>
					</div>
					<div v-if="preview.note" class="bo-preview-note">{{ preview.note }}</div>
				</div>
			</section>
		</aside>
	</div>
</template>
