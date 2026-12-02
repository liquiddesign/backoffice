<script setup>
// Kalendářní pohled agendy (data: Backoffice\Resource\View\CalendarView::pageProps).
// Klik na volný den = datum do „Přidat“ (druhý klik nebo Zrušit výběr = zrušit), klik na označený
// den = rozbalit úpravu v seznamu; datum z jiného roku přepne kalendář; prázdný rok může nabídnout
// návrh dnů (čárkovaně, vyřazení kliknutím, potvrzení jedním odesláním).
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { visit } from '../router.js';
import { findControl, formModel } from '../formModel.js';
import FormFields from '../components/FormFields.vue';
import Icon from '../components/Icon.vue';

const props = defineProps({
	year: { type: Number, required: true },
	today: { type: String, required: true },
	prevHref: { type: String, required: true },
	nextHref: { type: String, required: true },
	yearUrl: { type: String, default: null },
	marked: { type: Array, default: () => [] },
	proposed: { type: Array, default: () => [] },
	prefillUrl: { type: String, default: null },
	picked: { type: String, default: null },
	rows: { type: Array, default: () => [] },
	canEdit: Boolean,
	addForm: { type: Object, default: null },
	editForm: { type: Object, default: null },
	closeHref: { type: String, required: true },
	dateField: { type: String, required: true },
	texts: { type: Object, required: true },
});

const MONTHS = ['Leden', 'Únor', 'Březen', 'Duben', 'Květen', 'Červen', 'Červenec', 'Srpen', 'Září', 'Říjen', 'Listopad', 'Prosinec'];
const WEEKDAYS = ['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'];
const pad = (number) => String(number).padStart(2, '0');

const markedByDate = Object.fromEntries(props.marked.map((mark) => [mark.date, mark]));
const proposedByDate = Object.fromEntries(props.proposed.map((day) => [day.date, day.title]));

const months = MONTHS.map((name, index) => {
	const first = new Date(props.year, index, 1);
	const count = new Date(props.year, index + 1, 0).getDate();
	const days = [];

	for (let day = 1; day <= count; day++) {
		const date = `${props.year}-${pad(index + 1)}-${pad(day)}`;
		const weekday = (new Date(props.year, index, day).getDay() + 6) % 7;
		const mark = markedByDate[date] ?? null;
		days.push({
			day,
			date,
			weekend: weekday >= 5,
			today: date === props.today,
			mark,
			proposal: mark ? null : (proposedByDate[date] ?? null),
			label: `${day}. ${index + 1}. ${props.year}` + (mark ? ' — ' + mark.title : (proposedByDate[date] ? ' — ' + proposedByDate[date] : '')),
		});
	}

	return { name, offset: (first.getDay() + 6) % 7, days };
});

// Přidání: model formuláře, vybraný den, zvýraznění.
const addModel = formModel(props.addForm);
const editModel = formModel(props.editForm);
const dateControl = findControl(props.addForm, props.dateField);
const pickedDate = ref(props.picked);
const addCard = ref(null);

const weekendWarning = computed(() => {
	if (!pickedDate.value || !props.texts.weekendWarning) {
		return null;
	}

	const day = new Date(pickedDate.value + 'T12:00:00').getDay();

	return day === 0 || day === 6 ? props.texts.weekendWarning : null;
});

function pick(date) {
	if (!props.addForm || !dateControl) {
		return;
	}

	if (pickedDate.value === date) {
		resetPick();

		return;
	}

	pickedDate.value = date;
	addModel[dateControl.name] = date;
	nextTick(() => {
		const empty = [...addCard.value.querySelectorAll('input:not([type=hidden]):not([type=checkbox]), textarea')]
			.find((input) => input.name !== dateControl.name && input.value === '');
		(empty ?? addCard.value.querySelector('input:not([type=hidden])'))?.focus();
	});
}

function resetPick() {
	pickedDate.value = null;

	if (dateControl) {
		addModel[dateControl.name] = '';
	}
}

// Datum zadané do pole: jiný rok přepne kalendář, stejný rok den vybere.
if (dateControl) {
	watch(() => addModel[dateControl.name], (value) => {
		const match = /^(\d{4})-\d{2}-\d{2}$/.exec(value ?? '');

		if (!match) {
			return;
		}

		if (Number(match[1]) !== props.year && props.yearUrl) {
			visit(props.yearUrl.replace('__YEAR__', match[1]).replace('__DATE__', value), { keepScroll: true });

			return;
		}

		pickedDate.value = value;
	});
}

// Návrh dnů pro prázdný rok.
const proposalOn = ref(false);
const excluded = reactive(new Set());
const proposalCount = computed(() => props.proposed.length - excluded.size);

function dayClass(day) {
	const proposal = day.proposal !== null && proposalOn.value;

	return [
		'bo-cal-day',
		{
			'is-marked': day.mark,
			'is-weekend': day.weekend && !day.mark && !proposal,
			'is-today': day.today,
			'is-picked': !day.mark && pickedDate.value === day.date && !proposal,
			'is-proposed': proposal,
			'is-excluded': proposal && excluded.has(day.date),
		},
	];
}

function clickDay(day) {
	if (day.proposal !== null && proposalOn.value) {
		excluded.has(day.date) ? excluded.delete(day.date) : excluded.add(day.date);

		return;
	}

	pick(day.date);
}

const listTitle = computed(() => props.texts.list);
</script>

<template>
	<div class="bo-split">
		<section class="bo-card bo-split-main" :aria-label="texts.title">
			<div class="bo-card-head">
				<h2 class="bo-cal-title">{{ texts.title }}</h2>
				<div class="bo-stepper" role="group" aria-label="Rok">
					<a :href="prevHref" aria-label="Předchozí rok" data-bo-keep-scroll>‹</a>
					<strong>{{ year }}</strong>
					<a :href="nextHref" aria-label="Další rok" data-bo-keep-scroll>›</a>
				</div>
				<span class="bo-legend">
					<span><span class="bo-legend-swatch" style="background: var(--adm-primary)"></span>{{ texts.marked }}</span>
					<span v-if="addForm"><span class="bo-legend-swatch" style="background: rgba(80, 3, 127, .22)"></span>{{ texts.picked }}</span>
					<span><span class="bo-legend-swatch" style="background: #f2f4f7"></span>{{ texts.weekend }}</span>
				</span>
			</div>

			<template v-if="proposed.length">
				<div v-if="!proposalOn" class="bo-cal-strip" role="status">
					<span>{{ texts.empty }}</span>
					<button type="button" class="bo-btn bo-btn-primary bo-btn-sm" @click="proposalOn = true; resetPick()">{{ texts.propose }}</button>
				</div>
				<div v-else class="bo-cal-strip" role="status">
					<span>{{ texts.proposal }}</span>
					<form method="post" :action="prefillUrl">
						<input v-for="date in excluded" :key="date" type="hidden" name="excluded[]" :value="date">
						<button type="submit" class="bo-btn bo-btn-primary bo-btn-sm" :disabled="proposalCount === 0">{{ texts.confirm }} ({{ proposalCount }})</button>
					</form>
					<button type="button" class="bo-btn bo-btn-ghost bo-btn-sm" @click="proposalOn = false">{{ texts.cancel }}</button>
				</div>
			</template>
			<div v-else-if="!rows.length" class="bo-cal-strip is-muted" role="status"><span>{{ texts.empty }}</span></div>

			<div class="bo-cal">
				<div v-for="month in months" :key="month.name" class="bo-cal-month">
					<div class="bo-cal-name">{{ month.name }}</div>
					<div class="bo-cal-grid bo-cal-head" aria-hidden="true"><span v-for="weekday in WEEKDAYS" :key="weekday">{{ weekday }}</span></div>
					<div class="bo-cal-grid">
						<span v-if="month.offset" :style="{ gridColumn: 'span ' + month.offset }"></span>
						<template v-for="day in month.days" :key="day.date">
							<a v-if="day.mark && day.mark.href" :class="dayClass(day)" :href="day.mark.href" :title="day.label" :aria-label="day.label" data-bo-keep-scroll>{{ day.day }}</a>
							<span v-else-if="day.mark" :class="dayClass(day)" :title="day.label">{{ day.day }}</span>
							<button v-else-if="addForm || (day.proposal !== null && proposalOn)" type="button" :class="dayClass(day)" :title="day.label" :aria-label="day.label"
								:aria-pressed="pickedDate === day.date || (day.proposal !== null && proposalOn && !excluded.has(day.date)) ? 'true' : 'false'"
								@click="clickDay(day)">{{ day.day }}</button>
							<span v-else :class="dayClass(day)" :title="day.label">{{ day.day }}</span>
						</template>
					</div>
				</div>
			</div>
			<p v-if="addForm && texts.hint" class="bo-cal-hint">{{ texts.hint }}</p>
		</section>

		<div class="bo-split-side">
			<section v-if="addForm" ref="addCard" :class="['bo-card', { 'is-picked': pickedDate }]" :aria-label="texts.addTitle">
				<div class="bo-card-head"><h2>{{ texts.addTitle }}</h2></div>
				<div class="bo-card-body">
					<form method="post" :action="addForm.action" class="bo-form-stack" novalidate>
						<div :class="{ 'bo-pick-fields': pickedDate }">
							<FormFields :form="addForm" :model="addModel" />
						</div>
						<p v-if="weekendWarning" class="bo-field-warn" aria-live="polite">{{ weekendWarning }}</p>
						<div class="bo-rows-edit-actions">
							<button type="submit" name="save" value="1" class="bo-btn bo-btn-primary">{{ texts.add }}</button>
							<button v-if="pickedDate" type="button" class="bo-btn bo-btn-ghost" @click="resetPick">{{ texts.reset }}</button>
						</div>
					</form>
				</div>
			</section>

			<section class="bo-card" :aria-label="listTitle">
				<div class="bo-card-head"><h2>{{ listTitle }}</h2><span class="bo-pill">{{ rows.length }}</span></div>
				<div class="bo-rows">
					<template v-for="row in rows" :key="row.id">
						<div :id="'cal-' + row.id" :class="['bo-rows-item', { 'is-past': row.past && !row.open, 'is-open': row.open }]">
							<span class="bo-mono" style="flex: none; min-width: 84px; white-space: nowrap">{{ row.date }}</span>
							<span class="bo-muted" style="width: 22px; font-size: 12px">{{ row.weekday }}</span>
							<span class="bo-grow">{{ row.title }}</span>
							<span v-if="row.next" class="bo-pill bo-pill-brand">nejbližší</span>
							<a v-if="canEdit" :class="['bo-btn', 'bo-btn-ghost', 'bo-btn-icon', { 'is-active': row.open }]" :href="row.toggleLink" data-bo-keep-scroll
								:aria-expanded="row.open ? 'true' : 'false'" :aria-label="(row.open ? 'Zavřít úpravu ' : 'Upravit ') + row.title" :title="row.open ? 'Zavřít' : 'Upravit'"><Icon name="edit" :size="15" /></a>
							<form v-if="row.deleteUrl" method="post" :action="row.deleteUrl" class="bo-rows-action">
								<button type="submit" class="bo-btn bo-btn-ghost bo-btn-icon is-danger" :aria-label="'Smazat ' + row.title" title="Smazat"><Icon name="trash" :size="15" /></button>
							</form>
						</div>
						<div v-if="row.open && editForm" class="bo-rows-edit">
							<form method="post" :action="editForm.action" class="bo-form-stack" novalidate>
								<FormFields :form="editForm" :model="editModel" />
								<div class="bo-rows-edit-actions">
									<button type="submit" name="save" value="1" class="bo-btn bo-btn-primary bo-btn-sm">Uložit</button>
									<a :href="closeHref" class="bo-btn bo-btn-ghost bo-btn-sm" data-bo-keep-scroll>Zrušit</a>
								</div>
							</form>
						</div>
					</template>
					<div v-if="!rows.length" class="bo-empty">Žádné záznamy</div>
				</div>
			</section>
		</div>
	</div>
</template>
