<?php

declare(strict_types=1);

namespace Backoffice\Resource\View;

use Backoffice\Resource\Form\FormProps;
use Backoffice\Resource\ListView;
use Backoffice\Security\ChangeLogger;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Attributes\Requires;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Utils\Strings;
use StORM\Entity;
use StORM\Repository;

/**
 * Obecný kalendářní pohled agendy nad záznamy s datem (neobchodní dny, akce): rok po měsících
 * s přepínačem, výběr dne do formuláře „Přidat“, seznam záznamů roku s úpravou pod řádkem
 * a mazáním, volitelně návrh záznamů pro prázdný rok (např. státní svátky).
 *
 * Agenda ho vrátí z createListView():
 *
 * ```php
 * return new CalendarView(
 *     repository: $this->holidays,
 *     title: static fn (Holiday $holiday): string => $holiday->name,
 *     texts: ['marked' => 'neobchodní den', 'add' => 'Přidat neobchodní den', …],
 *     proposals: static fn (int $year): array => ['2027-01-01' => ['title' => 'Nový rok', 'data' => [...]]],
 * );
 * ```
 *
 * Kreslí ho Vue (komponenta CalendarView, pageProps()); render() je Latte varianta na dobu přechodu.
 */
final class CalendarView extends ListView
{
	/** Výchozí texty; agenda je přepíše v $texts. %d = rok. */
	public const TEXTS = [
		'title' => 'Kalendář',
		'marked' => 'záznam',
		'picked' => 'vybraný den',
		'weekend' => 'víkend',
		'addTitle' => 'Přidat den',
		'add' => 'Přidat',
		'reset' => 'Zrušit výběr',
		'list' => 'Seznam %d',
		'empty' => 'Na rok %d zatím není zadaný žádný záznam.',
		'weekendWarning' => null,
		'hint' => 'Klik na volný den ho předvyplní do formuláře vpravo, klik na označený den otevře jeho úpravu v seznamu.',
		'propose' => 'Předvyplnit',
		'proposal' => 'Níže jsou čárkovaně předvyplněné dny na rok %d. Potvrďte je, nebo předvyplnění zrušte. Jednotlivý den vyřadíte kliknutím.',
		'confirm' => 'Potvrdit',
		'cancel' => 'Zrušit předvyplnění',
		'proposed' => 'Přidáno %d záznamů na rok %d.',
	];

	private const MIN_YEAR = 1990;

	private const MAX_YEAR = 2100;

	/** Místo roku v adrese pro přepnutí kalendáře podle data v poli. */
	private const YEAR_PLACEHOLDER = 9999;

	#[Persistent]
	public int $year = 0;

	/** Záznam rozbalený k úpravě (klíč), '' = žádný. */
	#[Persistent]
	public string $open = '';

	/** @var array<string, string|null> */
	private array $texts;

	/**
	 * @param \StORM\Repository<covariant \StORM\Entity> $repository
	 * @param \Closure(\StORM\Entity): string $title popisek záznamu v kalendáři a seznamu
	 * @param array<string, string|null> $texts přepsané TEXTS
	 * @param (\Closure(int): array<string, array{title: string, data: array<string, mixed>}>)|null $proposals návrh pro prázdný rok: RRRR-MM-DD → popisek a data nového záznamu
	 */
	public function __construct(
		private readonly Repository $repository,
		private readonly \Closure $title,
		private readonly string $dateColumn = 'date',
		array $texts = [],
		private readonly ?\Closure $proposals = null,
	) {
		$this->texts = $texts + self::TEXTS;
	}

	/**
	 * Přepínač roku je v hlavičce karty, přidávání ve formuláři — hlavička stránky bez tlačítek.
	 * @return list<\Nette\Utils\Html>
	 */
	public function headerButtons(): array
	{
		return [];
	}

	public function editedId(): ?string
	{
		return $this->open === '' ? null : $this->open;
	}

	public function closeEdit(): void
	{
		$this->open = '';
	}

	public function focus(Entity $entity): void
	{
		$date = $entity->getValue($this->dateColumn);

		if (!\is_string($date) || $date === '') {
			return;
		}

		$this->year = (int) Strings::substring($date, 0, 4);
	}

	public function pageComponent(): ?string
	{
		return 'CalendarView';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pageProps(): array
	{
		$state = $this->state();
		$newForm = $state['newForm'];
		$editForm = $state['editForm'];
		$presenter = $this->presenter();
		$rows = [];

		foreach ($state['rows'] as $row) {
			$rows[] = $row + [
				'deleteUrl' => $state['canDelete'] ? $presenter->link('delete!', ['id' => $row['id']]) : null,
			];
		}

		$formSections = fn (\Nette\Forms\Form $form): array => FormProps::build($form, ['' => $this->formFields()], $this->mutations(), $this->presenter()->formPropsContext());
		$marked = [];
		$proposed = [];

		foreach ($state['marked'] as $date => $mark) {
			$marked[] = ['date' => (string) $date] + $mark;
		}

		foreach ($state['proposed'] as $date => $title) {
			$proposed[] = ['date' => (string) $date, 'title' => $title];
		}

		return [
			'year' => $state['year'],
			'today' => $state['today'],
			'prevHref' => $state['prevLink'],
			'nextHref' => $state['nextLink'],
			'yearUrl' => $newForm !== null ? $state['yearUrl'] : null,
			'marked' => $marked,
			'proposed' => $proposed,
			'prefillUrl' => $state['proposed'] !== [] ? $this->link('prefill!') : null,
			'picked' => $state['picked'],
			'rows' => $rows,
			'canEdit' => $state['canEdit'],
			'addForm' => $newForm !== null ? $formSections($newForm) : null,
			'editForm' => $editForm !== null ? $formSections($editForm) : null,
			'closeHref' => $this->link('this', ['open' => '']),
			'dateField' => $this->dateColumn,
			'texts' => $this->formattedTexts($state['year']),
		];
	}

	public function render(): void
	{
		$state = $this->state();
		$newForm = $state['newForm'];

		if ($newForm !== null) {
			$date = $newForm->getComponent($this->dateColumn);
			\assert($date instanceof \Nette\Forms\Controls\BaseControl);

			if ($this->texts['weekendWarning'] !== null) {
				$date->setHtmlAttribute('data-bo-weekend-warning', $this->texts['weekendWarning']);
			}
		}

		$this->prepareFormTemplate();
		$template = $this->getTemplate();
		\assert($template instanceof Template);

		foreach ($state as $name => $value) {
			$template->{$name} = $value;
		}

		$template->calendar = new YearCalendar($state['year'], $state['marked'], $state['today'], $state['proposed'], $state['picked'], $newForm !== null ? $state['yearUrl'] : null);
		$template->calendarTemplate = YearCalendar::TEMPLATE;
		$template->texts = $this->formattedTexts($state['year']);
		$template->dateColumn = $this->dateColumn;
		$template->setFile(__DIR__ . '/templates/calendarView.latte');
		$template->render();
	}

	/**
	 * Uloží navržené záznamy do roku, který zatím žádný nemá; dny vyřazené v kalendáři přijdou
	 * v POST excluded[].
	 */
	#[Requires(methods: 'POST', sameOrigin: true)]
	public function handlePrefill(): void
	{
		if (!$this->canCreate() || $this->proposals === null) {
			$this->error('Na přidání nemáte oprávnění.', 403);
		}

		$year = $this->getYear();

		if ($this->yearEntities($year) !== []) {
			$this->presenter()->flashMessage("Rok $year už záznamy má, předvyplnění je jen pro prázdný rok.", 'warning');
			$this->redirect('this');
		}

		$posted = $this->presenter()->getRequest()?->getPost('excluded');
		$excluded = \array_filter(\is_array($posted) ? $posted : [], 'is_string');
		$days = \array_diff_key(($this->proposals)($year), \array_flip($excluded));

		if ($days === []) {
			$this->presenter()->flashMessage('Nic se nepřidalo — všechny navržené dny jste vyřadili.', 'warning');
			$this->redirect('this');
		}

		foreach ($days as $date => $proposal) {
			$entity = $this->repository->createOne([$this->dateColumn => $date] + $proposal['data']);
			$this->logChange(ChangeLogger::TYPE_NEW, (string) $entity->getPK());
		}

		$this->presenter()->getDefinition()->changed();
		$this->presenter()->flashMessage(\sprintf((string) $this->texts['proposed'], \count($days), $year), 'success');
		$this->redirect('this');
	}

	/**
	 * Stav obrazovky pro Latte i Vue.
	 * @return array<string, mixed>
	 */
	private function state(): array
	{
		$year = $this->getYear();
		$today = (new \DateTimeImmutable())->format('Y-m-d');
		$canEdit = $this->canEdit();
		$editForm = $this->editForm();
		$marked = [];
		$rows = [];
		$nextFound = false;

		foreach ($this->yearEntities($year) as $entity) {
			$id = (string) $entity->getPK();
			$date = Strings::substring((string) $entity->getValue($this->dateColumn), 0, 10);
			$title = ($this->title)($entity);
			$open = $editForm !== null && $this->open === $id;
			$past = $date < $today;
			$next = !$past && !$nextFound;
			$nextFound = $nextFound || $next;

			$marked[$date] = ['title' => $title, 'href' => $canEdit ? $this->link('this', ['open' => $id]) . '#cal-' . $id : null];
			$rows[] = [
				'id' => $id,
				'date' => (new \DateTimeImmutable($date))->format('j. n. Y'),
				'weekday' => YearCalendar::weekday($date),
				'title' => $title,
				'past' => $past,
				'next' => $next,
				'open' => $open,
				'toggleLink' => $this->link('this', ['open' => $open ? '' : $id]) . ($open ? '' : '#cal-' . $id),
			];
		}

		$newForm = $this->newForm();
		$picked = $this->pickedDate($year);

		if ($newForm !== null && $picked !== null && !$newForm->isSubmitted()) {
			$date = $newForm->getComponent($this->dateColumn);
			\assert($date instanceof \Nette\Forms\Controls\BaseControl);
			$date->setDefaultValue($picked);
		}

		// Prázdný rok: návrh k potvrzení (jen pro toho, kdo smí přidávat).
		$proposed = [];

		if ($rows === [] && $newForm !== null && $this->proposals !== null) {
			foreach (($this->proposals)($year) as $date => $proposal) {
				$proposed[$date] = $proposal['title'];
			}
		}

		return [
			'year' => $year,
			'today' => $today,
			'marked' => $marked,
			'rows' => $rows,
			'proposed' => $proposed,
			'picked' => $picked,
			'newForm' => $newForm,
			'editForm' => $editForm,
			'canEdit' => $canEdit,
			'canDelete' => $this->presenter()->canDelete(),
			'closeLink' => $this->link('this', ['open' => '']),
			'prevLink' => $this->link('this', ['year' => $year - 1, 'open' => '']),
			'nextLink' => $this->link('this', ['year' => $year + 1, 'open' => '']),
			'yearUrl' => \str_replace(
				'view-year=' . self::YEAR_PLACEHOLDER,
				'view-year=__YEAR__',
				$this->link('this', ['year' => self::YEAR_PLACEHOLDER, 'pick' => '__DATE__', 'open' => '']),
			),
		];
	}

	/**
	 * @return array<string, string|null>
	 */
	private function formattedTexts(int $year): array
	{
		$texts = $this->texts;

		foreach (['list', 'empty', 'proposal'] as $key) {
			$texts[$key] = $texts[$key] !== null ? \sprintf($texts[$key], $year) : null;
		}

		return $texts;
	}

	private function getYear(): int
	{
		if ($this->year < self::MIN_YEAR || $this->year > self::MAX_YEAR) {
			$this->year = (int) (new \DateTimeImmutable())->format('Y');
		}

		return $this->year;
	}

	/**
	 * Den vybraný v kalendáři jiného roku (view-pick), jen když patří do zobrazeného roku.
	 */
	private function pickedDate(int $year): ?string
	{
		$pick = $this->getParameter('pick');

		if (!\is_string($pick) || !\preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $pick, $m) || (int) $m[1] !== $year || !\checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
			return null;
		}

		return $pick;
	}

	/**
	 * @return list<\StORM\Entity>
	 */
	private function yearEntities(int $year): array
	{
		$column = 'this.' . $this->dateColumn;

		return \array_values($this->repository->many()
			->where("$column >= :bo_from AND $column <= :bo_to", ['bo_from' => "$year-01-01", 'bo_to' => "$year-12-31 23:59:59"])
			->orderBy([$column => 'ASC'])
			->toArray());
	}
}
