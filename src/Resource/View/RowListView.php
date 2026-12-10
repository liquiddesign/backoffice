<?php

declare(strict_types=1);

namespace Backoffice\Resource\View;

use Backoffice\Resource\Form\FormProps;
use Backoffice\Resource\ListView;
use Backoffice\Shell\Icons;
use Nette\Application\Attributes\Persistent;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Utils\Html;
use StORM\Entity;
use StORM\Repository;

/**
 * Obecný pohled „řádky s náhledem“: záznamy v pořadí jako na webu, s obrázkem, názvem, štítky
 * a řádkem s adresou — pod sebou (LAYOUT_ROWS), nebo jako mřížka karet s velkým obrázkem (LAYOUT_CARDS); úchyt pro pořadí (ukládá se hned), přepínač Zobrazit na webu, úprava rozbalená
 * v řádku (EDIT_INLINE), nebo na stránce záznamu (EDIT_PAGE). Volitelně přepínač pohledu v hlavičce
 * (např. CS / EN web) a vpravo schematický náhled bloku z dlaždic zobrazených záznamů.
 *
 * Agenda ho vrátí z createListView():
 *
 * ```php
 * return new RowListView(
 *     repository: $this->links,
 *     row: static fn (QuickLinks $link, RowListView $view): array => [
 *         'title' => $link->getValue('name', 'cs'),
 *         'text' => 'EN: ' . $link->getValue('name', 'en'),
 *         'image' => $view->imageUrl('quick_links/origin', $link->image),
 *         'line' => $link->getValue('url', 'cs'),
 *         'note' => ['text' => 'stránka neexistuje', 'tone' => 'warn'],
 *     ],
 *     edit: RowListView::EDIT_INLINE,
 *     texts: ['add' => 'Přidat odkaz', …],
 *     preview: ['heading' => 'Rychlé odkazy'],
 * );
 * ```
 *
 * Řádek (row) může vrátit: title, text, image (adresa), icon (ikona bez obrázku), pills (list
 * [text, tone: brand|mute|warn, title]), line (neproporcionální řádek, adresa), note ([text, tone:
 * ok|warn|info]), shown (vidět na webu; výchozí = není skrytý). Přepínač ukládá sloupec hiddenColumn
 * přes ListView::handleToggle — v seznamu agendy musí být jako $list->checkbox(…)->editable().
 * Pořadí jde přes ListView::handleReorder (seznam agendy má $list->priority()).
 *
 * Kreslí ho Vue (komponenta RowListView, pageProps()); render() je Latte varianta na dobu přechodu.
 */
final class RowListView extends ListView
{
	/** Úprava rozbalená přímo v řádku (formulář agendy pod řádkem). */
	public const EDIT_INLINE = 'inline';

	/** Upravit vede na stránku záznamu. */
	public const EDIT_PAGE = 'page';

	/** Řádky pod sebou s malým obrázkem. */
	public const LAYOUT_ROWS = 'rows';

	/** Mřížka karet s velkým obrázkem a názvem přes něj (slidy, bannery). */
	public const LAYOUT_CARDS = 'cards';

	/** Výchozí texty; agenda je přepíše v $texts. count: %d zobrazeno z %d celkem (null = bez počtu). */
	public const TEXTS = [
		'list' => 'Záznamy',
		'reorder' => 'Pořadí změníte přetažením za úchyt.',
		'readonly' => 'Záznamy v pořadí, v jakém jsou na webu.',
		'count' => '%d z %d zobrazeno',
		'empty' => 'Zatím žádné záznamy.',
		'add' => 'Přidat záznam',
		'addText' => null,
		'newTitle' => 'Nový záznam',
		'newText' => null,
		'untitled' => '(bez názvu)',
		'switch' => 'Zobrazit na webu',
		'switchShort' => 'Zobrazit',
		'hidden' => 'Skryto',
		'deleteConfirm' => 'Smazat záznam?',
	];

	/** Výchozí texty náhledu ($preview). */
	public const PREVIEW = [
		'title' => 'Náhled bloku na webu',
		'subtitle' => 'schematicky',
		'heading' => '',
		'empty' => 'Na webu se teď nic nezobrazí.',
		'note' => 'Skryté záznamy se v náhledu nezobrazují. Přepínač i pořadí se ukládají hned.',
	];

	/** Rozbalený záznam (EDIT_INLINE): klíč, EDIT_NEW pro nový, '' = nic. */
	#[Persistent]
	public string $open = '';

	/** Zvolený pohled z $modes. */
	#[Persistent]
	public string $mode = '';

	/** @var array<string, string|null> */
	private array $texts;

	/** @var array<string, string>|null */
	private ?array $preview;

	/**
	 * @param \StORM\Repository<covariant \StORM\Entity> $repository
	 * @param \Closure(\StORM\Entity, self): array<string, mixed> $row data řádku (viz popis třídy)
	 * @param array<string, string|null> $texts přepsané TEXTS
	 * @param (\Closure(list<array<string, mixed>>, self): ?string)|null $hint věta nad seznamem (dostane hotové řádky)
	 * @param array<string, string> $modes pohledy v hlavičce: klíč → popisek (první je výchozí)
	 * @param array<string, string>|null $preview náhled vpravo (přepsané PREVIEW), null = bez náhledu
	 * @param array<string, string> $order řazení; výchozí podle pořadí seznamu agendy
	 * @param string $layout LAYOUT_ROWS, nebo LAYOUT_CARDS
	 */
	public function __construct(
		private readonly Repository $repository,
		private readonly \Closure $row,
		private readonly string $edit = self::EDIT_PAGE,
		array $texts = [],
		private readonly ?\Closure $hint = null,
		private readonly array $modes = [],
		?array $preview = null,
		private readonly ?string $hiddenColumn = 'hidden',
		private readonly bool $wideImage = false,
		private readonly bool $numbered = false,
		private readonly array $order = [],
		private readonly string $layout = self::LAYOUT_ROWS,
	) {
		$this->texts = $texts + self::TEXTS;
		$this->preview = $preview !== null ? $preview + self::PREVIEW : null;
	}

	/**
	 * Zvolený pohled (klíč z $modes), '' když pohledy nejsou.
	 */
	public function mode(): string
	{
		if ($this->modes === []) {
			return '';
		}

		return isset($this->modes[$this->mode]) ? $this->mode : (string) \array_key_first($this->modes);
	}

	public function imageUrl(?string $directory, mixed $filename): ?string
	{
		return $this->presenter()->imageUrl($directory, $filename);
	}

	/**
	 * Přepínač pohledů a „Přidat“ (v řádku), nebo výchozí tlačítka agendy (stránka záznamu).
	 * @return list<\Nette\Utils\Html|string>
	 */
	public function headerButtons(): array
	{
		$buttons = [];

		if ($this->modes !== []) {
			$group = Html::el('div', ['class' => 'bo-seg', 'role' => 'group', 'aria-label' => 'Pohled']);

			foreach ($this->modes as $mode => $label) {
				$active = $this->mode() === $mode;
				$group->addHtml(Html::el('a', [
					'class' => 'bo-seg-item' . ($active ? ' is-active' : ''),
					'href' => $this->link('this', ['mode' => $mode]),
					'aria-current' => $active ? 'true' : null,
					'data-bo-keep-scroll' => true,
				])->setText($label));
			}

			$buttons[] = $group;
		}

		if ($this->edit === self::EDIT_PAGE) {
			return [...$buttons, ...$this->presenter()->defaultButtons((string) $this->texts['add'])];
		}

		if ($this->canCreate()) {
			$button = Html::el('a', ['class' => 'bo-btn bo-btn-primary', 'href' => $this->addHref(), 'data-bo-keep-scroll' => true]);
			$button->addHtml(Icons::get('plus', 16));
			$button->addText((string) $this->texts['add']);
			$buttons[] = $button;
		}

		return $buttons;
	}

	public function editedId(): ?string
	{
		return $this->edit === self::EDIT_INLINE && $this->open !== '' ? $this->open : null;
	}

	public function closeEdit(): void
	{
		$this->open = '';
	}

	public function focus(Entity $entity): void
	{
		unset($entity);
		$this->closeEdit();
	}

	/**
	 * Formulář je na obrazovce jen s úpravou v řádku (jinak je na stránce záznamu).
	 */
	public function showsForm(): bool
	{
		return $this->edit === self::EDIT_INLINE;
	}

	public function pageComponent(): ?string
	{
		return 'RowListView';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pageProps(): array
	{
		$state = $this->state();
		$editForm = $state['editForm'];
		unset($state['editForm']);

		return $state + [
			'editForm' => $editForm !== null ? FormProps::build($editForm, ['' => $this->formFields()], $this->mutations(), $this->presenter()->formContext()['imageUrls']) : null,
			'reorderUrl' => $state['canReorder'] ? $this->link('reorder!') : null,
		];
	}

	public function render(): void
	{
		$this->prepareFormTemplate();
		$template = $this->getTemplate();
		\assert($template instanceof Template);

		foreach ($this->state() as $name => $value) {
			$template->{$name} = $value;
		}

		$template->setFile(__DIR__ . '/templates/rowListView.latte');
		$template->render();
	}

	/**
	 * Stav obrazovky pro Latte i Vue.
	 * @return array<string, mixed>
	 */
	private function state(): array
	{
		$presenter = $this->presenter();
		$editForm = $this->editForm();
		$canEdit = $this->canEdit();
		$canDelete = $presenter->canDelete();
		$inline = $this->edit === self::EDIT_INLINE;
		$rows = [];

		foreach ($this->repository->many()->orderBy($this->orderBy())->toArray() as $entity) {
			$id = (string) $entity->getPK();
			$data = ($this->row)($entity, $this);
			$hidden = $this->hiddenColumn !== null && (bool) $entity->getValue($this->hiddenColumn);
			$open = $editForm !== null && $this->open === $id;

			$rows[] = [
				'id' => $id,
				'title' => self::text($data['title'] ?? null),
				'text' => self::text($data['text'] ?? null),
				'image' => self::text($data['image'] ?? null),
				'icon' => self::text($data['icon'] ?? null) ?? ($this->wideImage ? 'image' : 'link'),
				'pills' => self::pills($data['pills'] ?? []),
				'line' => self::text($data['line'] ?? null),
				'note' => self::note($data['note'] ?? null),
				'hidden' => $hidden,
				'shown' => (bool) ($data['shown'] ?? !$hidden),
				'open' => $open,
				'editHref' => $inline
					? ($canEdit ? $this->link('this', ['open' => $open ? '' : $id]) . ($open ? '' : '#row-' . $id) : null)
					: $this->editLink($entity),
				'switchUrl' => $canEdit && $this->hiddenColumn !== null ? $this->link('toggle!', ['id' => $id, 'column' => $this->hiddenColumn]) : null,
				'deleteUrl' => $open && $canDelete ? $presenter->link('delete!', ['id' => $id]) : null,
			];
		}

		$shown = \array_values(\array_filter($rows, static fn (array $row): bool => $row['shown']));
		$hint = $this->hint !== null ? ($this->hint)($rows, $this) : null;
		// Pořadí jde měnit i s rozbaleným záznamem (formulář se po uložení pořadí otevře znovu).
		$canReorder = $canEdit && $presenter->getDefinition()->buildList()->getPriorityColumn() !== null;
		$count = $this->texts['count'] !== null ? \sprintf($this->texts['count'], \count($shown), \count($rows)) : null;

		return [
			'rows' => $rows,
			'preview' => $this->preview !== null ? $this->preview + ['tiles' => $shown] : null,
			'hint' => $hint ?? (string) ($canEdit ? $this->texts['reorder'] : $this->texts['readonly']),
			'hintReorder' => $hint !== null && $canReorder ? $this->texts['reorder'] : null,
			'count' => $count,
			'canEdit' => $canEdit,
			'canReorder' => $canReorder,
			'inline' => $inline,
			'isNew' => $editForm !== null && $this->open === self::EDIT_NEW,
			'editForm' => $editForm,
			'addHref' => $this->canCreate() ? $this->addHref() : null,
			'closeHref' => $this->link('this', ['open' => '']),
			'layout' => $this->layout,
			'wideImage' => $this->wideImage,
			'numbered' => $this->numbered,
			'texts' => $this->texts,
		];
	}

	private function addHref(): string
	{
		return $this->edit === self::EDIT_INLINE
			? $this->link('this', ['open' => self::EDIT_NEW]) . '#row-new'
			: $this->presenter()->link('new');
	}

	/**
	 * @return array<string, string>
	 */
	private function orderBy(): array
	{
		if ($this->order !== []) {
			return $this->order;
		}

		$pk = 'this.' . $this->repository->getStructure()->getPK()->getName();
		$priority = $this->presenter()->getDefinition()->buildList()->getPriorityColumn();

		return $priority !== null ? ['this.' . $priority->name => 'ASC', $pk => 'ASC'] : [$pk => 'ASC'];
	}

	private static function text(mixed $value): ?string
	{
		return \is_scalar($value) && (string) $value !== '' ? (string) $value : null;
	}

	/**
	 * @return list<array{text: string, tone: string, title: ?string}>
	 */
	private static function pills(mixed $pills): array
	{
		$result = [];

		foreach (\is_array($pills) ? $pills : [] as $pill) {
			if (!\is_array($pill) || self::text($pill['text'] ?? null) === null) {
				continue;
			}

			$result[] = ['text' => (string) $pill['text'], 'tone' => self::text($pill['tone'] ?? null) ?? 'mute', 'title' => self::text($pill['title'] ?? null)];
		}

		return $result;
	}

	/**
	 * @return array{text: string, tone: string}|null
	 */
	private static function note(mixed $note): ?array
	{
		if (!\is_array($note) || self::text($note['text'] ?? null) === null) {
			return null;
		}

		return ['text' => (string) $note['text'], 'tone' => self::text($note['tone'] ?? null) ?? 'info'];
	}
}
