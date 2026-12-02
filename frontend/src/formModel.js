// Hodnoty polí z FormProps jako reaktivní objekt podle HTML jména.
import { reactive } from 'vue';

export function formModel(form) {
	const model = reactive({});

	for (const section of form?.sections ?? []) {
		for (const field of section.fields) {
			for (const control of field.mutations ?? [field]) {
				model[control.name] = control.value;
			}
		}
	}

	return model;
}

// Ovládací prvek pole podle jména pole agendy (nelokalizované pole: HTML jméno = jméno pole).
export function findControl(form, name) {
	for (const section of form?.sections ?? []) {
		for (const field of section.fields) {
			if (!field.mutations && field.name === name) {
				return field;
			}
		}
	}

	return null;
}
