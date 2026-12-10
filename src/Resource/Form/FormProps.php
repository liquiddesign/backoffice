<?php

declare(strict_types=1);

namespace Backoffice\Resource\Form;

use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Form;
use Nette\Utils\Arrays;

/**
 * Formulář agendy jako data pro Vue komponentu ResourceForm. Vychází z hotového Nette formuláře
 * (FormFactory), takže jména polí, hodnoty, chyby i ochrana proti CSRF jsou tytéž: Vue ho odešle
 * jako běžný POST na $form->getAction() a presenter ho zpracuje beze změny.
 * @phpstan-type FormContext array{
 *     imageUrls?: array<string, string>,
 *     fileInfo?: array<string, array{string, string|null, int|null}>,
 *     relationLabels?: array<string, string|array<string, string>>,
 *     lookupUrl?: \Closure(string): string,
 *     formRows?: array<string, list<\Backoffice\Resource\Form\FormRow>>,
 *     rowImageUrl?: \Closure(string, mixed): ?string,
 *     rowLinkUrl?: \Closure(string, array<string, mixed>): string,
 *     richText?: \Backoffice\Resource\Form\RichTextEditor|null,
 *     richTextUploadUrl?: \Closure(string): string
 * }
 */
final class FormProps
{
	/** Typy polí, které Vue umí; agenda s jiným polem zůstává zatím v Latte. */
	public const SUPPORTED = [
		Field::TYPE_TEXT,
		Field::TYPE_TEXTAREA,
		Field::TYPE_INTEGER,
		Field::TYPE_CHECKBOX,
		Field::TYPE_SELECT,
		Field::TYPE_DATE,
		Field::TYPE_DATETIME,
		Field::TYPE_LOCALE_TEXT,
		Field::TYPE_LOCALE_TEXTAREA,
		Field::TYPE_IMAGE,
		Field::TYPE_FILE,
		Field::TYPE_UPLOADS,
		Field::TYPE_RELATION,
		Field::TYPE_RELATIONS,
		Field::TYPE_ROWS,
		Field::TYPE_RICH_TEXT,
		Field::TYPE_LOCALE_RICH_TEXT,
	];

	public static function supports(FormBuilder $builder): bool
	{
		foreach ($builder->getFields() as $field) {
			if (!Arrays::contains(self::SUPPORTED, $field->type)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string, list<\Backoffice\Resource\Form\Field>> $sections název sekce → pole
	 * @param list<string> $mutations
	 * @param FormContext $context
	 *     náhledy obrázků záznamu (jméno pole → adresa), soubory záznamu (jméno pole → [jméno, adresa
	 *     nebo null, když na disku chybí, velikost]), editor formátovaného textu a adresa pro
	 *     nahrání obrázku do něj (jméno pole → adresa signálu) — viz ResourcePresenter::formPropsContext()
	 * @return array{action: string, hidden: list<array{name: string, value: string}>, errors: list<string>, sections: list<array{title: string, fields: list<array<string, mixed>>}>}
	 */
	public static function build(Form $form, array $sections, array $mutations, array $context = []): array
	{
		// Jako při vykreslení v Latte: Nette teprve teď přidá skryté pole se signálem (_do)
		// a token proti CSRF dostane hodnotu.
		$form->fireRenderEvents();
		$hidden = [];

		foreach ($form->getComponents(true, HiddenField::class) as $control) {
			\assert($control instanceof HiddenField);
			$value = $control->getControl()->getAttribute('value');
			$hidden[] = ['name' => $control->getHtmlName(), 'value' => \is_scalar($value) ? (string) $value : ''];
		}

		$result = [];

		foreach ($sections as $title => $fields) {
			$items = [];

			foreach ($fields as $field) {
				$items[] = self::field($form, $field, $mutations, $context);
			}

			$result[] = ['title' => (string) $title, 'fields' => $items];
		}

		return [
			'action' => (string) $form->getAction(),
			'hidden' => $hidden,
			'errors' => \array_values(\array_map('strval', $form->getOwnErrors())),
			'sections' => $result,
		];
	}

	/**
	 * @param list<string> $mutations
	 * @param FormContext $context
	 * @return array<string, mixed>
	 */
	private static function field(Form $form, Field $field, array $mutations, array $context): array
	{
		$props = [
			'type' => $field->type,
			'label' => $field->label,
			'required' => $field->isRequired(),
			'description' => $field->getDescription(),
			'counter' => $field->getCounter(),
			'code' => $field->isCode(),
		];

		if ($field->type === Field::TYPE_ROWS) {
			return $props + self::rows($form, $field, $context);
		}

		$whenField = $field->getVisibleWhenField();

		if ($whenField !== null) {
			$when = $form->getComponent($whenField);
			\assert($when instanceof BaseControl);
			$props['visibleWhen'] = ['name' => $when->getHtmlName(), 'values' => \array_map('strval', $field->getVisibleWhenValues())];
		}

		$editor = $context['richText'] ?? null;
		$uploadUrl = $field->isRichText() && $field->getRichTextUploadDirectory() !== null && isset($context['richTextUploadUrl'])
			? $context['richTextUploadUrl']($field->name)
			: null;

		if ($field->isRichText()) {
			// Skripty editoru načte Vue jednou; bez editoru zůstane textarea s HTML.
			$props['editorScripts'] = $editor?->scripts() ?? [];
		}

		if ($field->isLocalized()) {
			$container = $form->getComponent($field->name);
			\assert($container instanceof \Nette\Forms\Container);
			$props['mutations'] = [];

			foreach ($mutations as $mutation) {
				$control = $container->getComponent($mutation);
				\assert($control instanceof BaseControl);
				$item = self::control($control) + ['code' => $mutation, 'prefix' => $field->getPrefix($mutation)];

				if ($field->isRichText()) {
					$item['editor'] = (object) FormFactory::richTextConfig($field, $mutation, $editor, $uploadUrl);
				}

				$props['mutations'][] = $item;
			}

			return $props;
		}

		$control = $form->getComponent($field->name);
		\assert($control instanceof BaseControl);
		$props += self::control($control) + ['prefix' => $field->getPrefix()];

		if ($field->isRichText()) {
			$props['editor'] = (object) FormFactory::richTextConfig($field, null, $editor, $uploadUrl);
		}

		if (FormFactory::isUpload($field)) {
			// Hodnota souborového pole se neposílá zpět; ukazuje se současný obrázek / soubor záznamu.
			$props['value'] = '';
			$props['accept'] = (string) ($control->getControlPrototype()->getAttribute('accept') ?? '');
		}

		if ($field->type === Field::TYPE_IMAGE || $field->type === Field::TYPE_FILE) {
			$remove = $form->getComponent($field->name . FormFactory::REMOVE_SUFFIX);
			\assert($remove instanceof Checkbox);
			$props['remove'] = ['id' => $remove->getHtmlId(), 'name' => $remove->getHtmlName(), 'value' => (bool) $remove->getValue()];
		}

		if ($field->type === Field::TYPE_IMAGE) {
			$props['imageUrl'] = ($context['imageUrls'] ?? [])[$field->name] ?? null;
		}

		if ($field->type === Field::TYPE_FILE) {
			$file = ($context['fileInfo'] ?? [])[$field->name] ?? null;
			$props['file'] = $file !== null ? ['name' => $file[0], 'url' => $file[1], 'size' => $file[2]] : null;
		}

		if ($field->type === Field::TYPE_UPLOADS) {
			$props['maxFiles'] = FormFactory::maxFileUploads();
		}

		if ($field->type === Field::TYPE_RELATION || $field->type === Field::TYPE_RELATIONS) {
			// Hledání přes signál lookup! presenteru; popisky vybraných z ResourcePresenter::relationLabels().
			$props['lookupUrl'] = isset($context['lookupUrl']) ? $context['lookupUrl']($field->name) : null;
			$labels = ($context['relationLabels'] ?? [])[$field->name] ?? null;

			if ($field->type === Field::TYPE_RELATION) {
				$props['selectedLabel'] = \is_string($labels) ? $labels : '';
			} else {
				$keys = FormFactory::relationKeys($control->getValue());
				$props['value'] = \implode(',', $keys);
				$props['chips'] = \array_map(static fn (string $key): array => [
					'id' => $key,
					'label' => \is_array($labels) ? ($labels[$key] ?? $key) : $key,
				], $keys);
			}
		}

		return $props;
	}

	/**
	 * Vnořený seznam: sloupce (pole řádku) a řádky z ResourceDefinition::formRows() s ovládacími
	 * prvky kontejneru pole → klíč řádku → pole řádku.
	 * @param FormContext $context
	 * @return array<string, mixed>
	 */
	private static function rows(Form $form, Field $field, array $context): array
	{
		$container = $form->getComponent($field->name);
		\assert($container instanceof \Nette\Forms\Container);
		$columns = [];

		foreach ($field->getRowColumns() as $name => $column) {
			$columns[] = ['name' => $name, 'type' => $column['type'], 'label' => $column['label'], 'placeholder' => $column['placeholder']];
		}

		$rows = [];

		foreach (($context['formRows'] ?? [])[$field->name] ?? [] as $row) {
			$rowContainer = $container->getComponent($row->key, false);

			if (!$rowContainer instanceof \Nette\Forms\Container) {
				continue;
			}

			$cells = [];

			foreach ($field->getRowColumns() as $name => $column) {
				$control = $rowContainer->getComponent($name);
				\assert($control instanceof BaseControl);
				$cells[$name] = self::control($control);

				if ($column['type'] !== Field::ROW_IMAGE) {
					continue;
				}

				$cells[$name]['value'] = '';
				$cells[$name]['accept'] = (string) ($control->getControlPrototype()->getAttribute('accept') ?? '');
			}

			$rows[] = [
				'key' => $row->key,
				'label' => $row->label,
				'note' => $row->note,
				'thumb' => $row->image !== null && isset($context['rowImageUrl']) ? $context['rowImageUrl']($row->image[0], $row->image[1]) : null,
				'href' => $row->link !== null && isset($context['rowLinkUrl']) ? $context['rowLinkUrl']($row->link, $row->linkArgs) : null,
				'cells' => (object) $cells,
			];
		}

		return [
			'name' => $field->name,
			'columns' => $columns,
			'rows' => $rows,
			'sortColumn' => $field->getRowSortColumn(),
			'emptyText' => $field->getRowsEmptyText(),
			'errors' => [],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function control(BaseControl $control): array
	{
		$value = $control->getValue();
		$props = [
			'id' => $control->getHtmlId(),
			'name' => $control->getHtmlName(),
			'value' => $control instanceof Checkbox ? (bool) $value : (\is_scalar($value) ? (string) $value : ''),
			'errors' => \array_values(\array_map('strval', $control->getErrors())),
			'disabled' => $control->isDisabled(),
			'htmlType' => (string) ($control->getControlPrototype()->getAttribute('type') ?? ''),
		];

		if ($control instanceof SelectBox) {
			$items = [];

			foreach ($control->getItems() as $key => $label) {
				$items[] = ['value' => (string) $key, 'label' => (string) $label];
			}

			$props['items'] = $items;
			$props['prompt'] = $control->getPrompt() === false ? null : (string) $control->getPrompt();
		}

		return $props;
	}
}
