<script setup>
// Vnořený seznam (Field::TYPE_ROWS): řádky z ResourceDefinition::formRows(), v každém pole řádku
// (zaškrtávátko, číslo, text, obrázek). Jména polí jsou z Nette kontejneru pole[klíč][pole],
// takže se odešlou s formulářem a uloží je afterSave() agendy beze změny.
// Se sloupcem pořadí (rowsSortableBy) jdou řádky přetáhnout za úchyt nebo posunout šipkami;
// pole pořadí se přečíslují hodnotami, které řádky už měly (při shodě od nejmenší po jedné).
import { computed, inject, ref } from 'vue';
import Icon from '../components/Icon.vue';

const props = defineProps({ field: { type: Object, required: true } });
const model = inject('model');
const touch = inject('touch');

const order = ref(props.field.rows.map((row) => row.key));
const byKey = computed(() => Object.fromEntries(props.field.rows.map((row) => [row.key, row])));
const rows = computed(() => order.value.map((key) => byKey.value[key]).filter(Boolean));
const sort = computed(() => props.field.sortColumn);
const dragged = ref(null);

const original = sort.value
	? props.field.rows.map((row) => parseInt(row.cells[sort.value].value, 10) || 0).sort((a, b) => a - b)
	: [];
const unique = original.every((value, index) => index === 0 || value !== original[index - 1]);

function update(control, value) {
	model[control.name] = value;
	touch();
}

function renumber() {
	rows.value.forEach((row, index) => {
		const control = row.cells[sort.value];
		const value = String(unique ? original[index] : original[0] + index);

		if (String(model[control.name] ?? '') !== value) {
			model[control.name] = value;
		}
	});
	touch();
}

function move(key, to) {
	const keys = order.value.filter((one) => one !== key);
	keys.splice(Math.max(0, Math.min(to, keys.length)), 0, key);
	order.value = keys;
	renumber();
}

function onGripKey(event, row, index) {
	if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
		return;
	}

	event.preventDefault();
	const to = index + (event.key === 'ArrowUp' ? -1 : 1);

	if (to < 0 || to >= rows.value.length) {
		return;
	}

	move(row.key, to);
	// Úchyt posunutého řádku zůstane ve fokusu, ať jde posouvat dál.
	requestAnimationFrame(() => document.getElementById(gripId(row))?.focus());
}

function gripId(row) {
	return props.field.name + '-grip-' + row.key;
}

function onDragStart(event, row) {
	dragged.value = row.key;
	event.dataTransfer.effectAllowed = 'move';
	event.dataTransfer.setData('text/plain', '');
}

function onDragOver(event, row) {
	if (!dragged.value || dragged.value === row.key) {
		return;
	}

	event.preventDefault();
	const box = event.currentTarget.getBoundingClientRect();
	const after = event.clientY > box.top + box.height / 2;
	const target = order.value.filter((key) => key !== dragged.value).indexOf(row.key) + (after ? 1 : 0);

	if (order.value.indexOf(dragged.value) !== target) {
		move(dragged.value, target);
	}
}

function onDragEnd(event) {
	dragged.value = null;
	event.currentTarget.draggable = false;
}

function label(row, column) {
	return column.label + ' — ' + row.label;
}
</script>

<template>
	<div class="bo-field bo-rows">
		<span class="bo-rows-title">{{ field.label }}</span>
		<div v-if="rows.length" class="bo-table-wrap">
			<table class="bo-table bo-rows-table">
				<thead>
					<tr>
						<th v-if="sort" class="bo-th-grip"><span class="bo-sr-only">Přesunout</span></th>
						<th>Název</th>
						<th v-for="column in field.columns" :key="column.name" :class="{ 'bo-th-narrow': column.type !== 'text' }">{{ column.label }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="(row, index) in rows" :key="row.key" :class="{ 'is-dragging': dragged === row.key }"
						@dragstart="onDragStart($event, row)" @dragover="onDragOver($event, row)" @dragend="onDragEnd" @drop.prevent>
						<td v-if="sort" class="bo-td-grip">
							<button :id="gripId(row)" type="button" class="bo-grip" :aria-label="'Přesunout ' + row.label + ' (šipky nahoru a dolů)'"
								title="Přetažením změníte pořadí" @pointerdown="$event.currentTarget.closest('tr').draggable = true"
								@keydown="onGripKey($event, row, index)"><Icon name="grip" :size="16" /></button>
						</td>
						<td>
							<div class="bo-rows-label">
								<img v-if="row.thumb" :src="row.thumb" alt="" class="bo-rows-thumb" loading="lazy">
								<span>
									<a v-if="row.href" :href="row.href">{{ row.label }}</a><template v-else>{{ row.label }}</template>
									<small v-if="row.note" class="bo-muted">{{ row.note }}</small>
								</span>
							</div>
						</td>
						<td v-for="column in field.columns" :key="column.name">
							<template v-for="control in [row.cells[column.name]]" :key="control.name">
								<input v-if="column.type === 'checkbox'" type="checkbox" :id="control.id" :name="control.name" value="1"
									:checked="model[control.name]" :disabled="control.disabled" :aria-label="label(row, column)"
									@change="update(control, $event.target.checked)">
								<input v-else-if="column.type === 'image'" type="file" :id="control.id" :name="control.name" :accept="control.accept || null"
									class="bo-row-upload" :disabled="control.disabled" :aria-label="label(row, column)" @change="touch()">
								<input v-else :id="control.id" :type="column.type === 'integer' ? 'number' : 'text'" :name="control.name"
									:class="['bo-input', 'bo-cell-input', { 'bo-cell-number': column.type === 'integer', 'is-invalid': control.errors.length }]"
									:placeholder="column.placeholder" :disabled="control.disabled" :aria-label="label(row, column)"
									:value="model[control.name]" @input="update(control, $event.target.value)">
								<span v-if="control.errors.length" class="bo-field-error">{{ control.errors.join(' ') }}</span>
							</template>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<p v-else class="bo-muted">{{ field.emptyText }}</p>
		<p v-if="field.description" class="bo-help">{{ field.description }}</p>
	</div>
</template>
