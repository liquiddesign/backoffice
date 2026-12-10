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
	 * @param array{imageUrls?: array<string, string>, richText?: \Backoffice\Resource\Form\RichTextEditor|null, richTextUploadUrl?: \Closure(string): string} $context
	 *     náhledy obrázků záznamu (jméno pole → adresa), editor formátovaného textu a adresa pro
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
	 * @param array{imageUrls?: array<string, string>, richText?: \Backoffice\Resource\Form\RichTextEditor|null, richTextUploadUrl?: \Closure(string): string} $context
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

		if ($field->type === Field::TYPE_IMAGE) {
			// Hodnota souborového pole se neposílá zpět; náhled je současný obrázek záznamu.
			$remove = $form->getComponent($field->name . FormFactory::REMOVE_SUFFIX);
			\assert($remove instanceof Checkbox);
			$props['value'] = '';
			$props['imageUrl'] = ($context['imageUrls'] ?? [])[$field->name] ?? null;
			$props['accept'] = (string) ($control->getControlPrototype()->getAttribute('accept') ?? '');
			$props['remove'] = ['id' => $remove->getHtmlId(), 'name' => $remove->getHtmlName(), 'value' => (bool) $remove->getValue()];
		}

		return $props;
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
