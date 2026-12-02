<?php

declare(strict_types=1);

namespace Backoffice\Resource\List;

use Backoffice\Resource\Csv\CsvFile;
use Backoffice\Security\ChangeLogger;
use Backoffice\UI\ResourcePresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Attributes\Requires;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Utils\Arrays;
use Nette\Utils\Strings;
use Nette\Utils\Validators;
use StORM\Collection;
use StORM\Entity;

/**
 * Tabulka seznamu agendy podle návrhu: hledání a filtry s „Aktivními filtry“, řazení, stránkování,
 * výběr řádků a hromadné akce, úprava v řádku s „Uložit vše“ a pořadí přetažením.
 *
 * Stav (hledání, filtry, řazení, strana) je v adrese jako list-q, list-f[…], list-sort…, takže
 * odkaz na filtrovaný seznam jde poslat a „Zpět“ v prohlížeči funguje.
 */
final class ListControl extends Control
{
	#[Persistent]
	public string $q = '';

	/** @var array<string, string> */
	#[Persistent]
	public array $f = [];

	#[Persistent]
	public string $sort = '';

	#[Persistent]
	public string $dir = '';

	#[Persistent]
	public int $page = 1;

	#[Persistent]
	public int $perPage = 0;

	/** @var array<string, int>|null */
	private ?array $treeLevels = null;

	private ?ListBuilder $list = null;

	/**
	 * Export do CSV (ListBuilder::csv()): celý výsledek hledání a filtrů v aktuálním řazení,
	 * bez stránkování. Odkaz nese stav seznamu (list-q, list-f…), takže exportuje, co člověk vidí.
	 */
	public function handleExport(): void
	{
		$list = $this->getList();

		if (!$list->hasCsvExport()) {
			$this->error('Seznam nemá export CSV.');
		}

		$collection = $this->filteredCollection();
		[$sortKey, $direction] = $this->getSort();
		$this->applySort($collection, $sortKey, $direction);
		$columns = $list->getCsvColumns();
		$rows = [];

		foreach ($collection->toArray() as $entity) {
			$rows[] = \array_map(static function (string $column) use ($entity): string {
				$value = $entity->getValue($column);

				return \is_bool($value) ? ($value ? '1' : '0') : (\is_scalar($value) ? (string) $value : '');
			}, \array_keys($columns));
		}

		$presenter = $this->presenter();
		$filename = $presenter->getDefinition()->getMeta()->getSlug() . '-' . (new \DateTimeImmutable())->format('Y-m-d') . '.csv';
		$response = $presenter->getHttpResponse();
		$response->setContentType('text/csv', 'utf-8');
		$response->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
		$presenter->sendResponse(new TextResponse(CsvFile::write(\array_values($columns), $rows)));
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		\assert($template instanceof Template);

		foreach ($this->state() as $name => $value) {
			$template->{$name} = $value;
		}

		$template->setFile(__DIR__ . '/../templates/list.latte');
		$template->render();
	}

	/**
	 * Seznam jako data pro Vue komponentu ResourceList — tytéž hodnoty, odkazy a oprávnění jako šablona.
	 * Akce se posílají stejným formulářem na signál submit! (action, ids[], row[id][sloupec]).
	 * @return array<string, mixed>
	 */
	public function pageProps(): array
	{
		$state = $this->state();
		$list = $this->getList();
		$presenter = $this->presenter();
		/** @var \Backoffice\Resource\List\Pager $pager */
		$pager = $state['pager'];
		$columns = [];

		foreach ($list->getColumns() as $column) {
			$columns[] = [
				'key' => $column->key,
				'label' => $column->label,
				'type' => $column->type,
				'narrow' => Arrays::contains([Column::TYPE_INTEGER, Column::TYPE_PRIORITY, Column::TYPE_CHECKBOX], $column->type),
				'mono' => $column->isMono(),
				'sortHref' => $column->isSortable() ? $this->sortLink($column) : null,
				'sorted' => $state['sortKey'] === $column->key ? $state['direction'] : null,
			];
		}

		$rows = [];

		foreach ($state['rows'] as $row) {
			\assert($row instanceof Entity);
			$pk = (string) $row->getPK();
			$cells = [];

			foreach ($list->getColumns() as $column) {
				$cells[] = $this->cellProps($row, $column, $state);
			}

			$locked = $state['locked'][$pk] ?? null;
			$undeletable = $state['undeletable'][$pk] ?? null;
			$usages = $state['usages'][$pk] ?? 0;
			$rows[] = [
				'id' => $pk,
				'cells' => $cells,
				'editHref' => $state['hasDetail'] ? $presenter->link('edit', ['id' => $pk]) : null,
				'locked' => $locked,
				'deleteBlocked' => $locked === null ? $undeletable : null,
				'deleteUsageHref' => $state['canDelete'] && $locked === null && $undeletable === null && $usages > 0 ? $presenter->link('usage', ['id' => $pk]) : null,
				'canDelete' => $state['canDelete'] && $locked === null && $undeletable === null && !$usages,
			];
		}

		$filters = [];

		foreach ($list->getFilters() as $filter) {
			$items = [];

			foreach ($filter->getItems() as $value => $label) {
				$items[] = ['value' => (string) $value, 'label' => $label];
			}

			$filters[] = [
				'name' => $this->getParameterId('f') . '[' . $filter->name . ']',
				'label' => $filter->label,
				'prompt' => $filter->getPrompt(),
				'items' => $items,
				'value' => $state['filterValues'][$filter->name],
			];
		}

		$active = [];

		foreach ($state['activeFilters'] as $name => $label) {
			$active[] = ['label' => $label, 'href' => $this->withoutFilterLink((string) $name)];
		}

		$numbers = [];

		foreach ($pager->numbers() as $number) {
			$numbers[] = $number === null ? null : ['number' => $number, 'href' => $number === $pager->page ? null : $this->link('this', ['page' => $number])];
		}

		$bulk = [];

		foreach ($list->getBulkActions() as $index => $action) {
			$bulk[] = ['action' => 'bulk-' . $index, 'label' => $action->label];
		}

		return [
			'search' => $list->hasSearch() ? [
				'name' => $this->getParameterId('q'),
				'value' => $this->q,
				'placeholder' => $list->getSearchPlaceholder(),
			] : null,
			'filters' => $filters,
			// Skrytá pole formuláře filtru (zachovat řazení a počet na stránce).
			'filterHidden' => \array_filter([
				$this->getParameterId('sort') => $this->sort,
				$this->getParameterId('dir') => $this->dir,
				$this->getParameterId('perPage') => $this->perPage ? (string) $this->perPage : '',
			], static fn (string $value): bool => $value !== ''),
			'filterAction' => $this->link('this', ['q' => '', 'f' => [], 'page' => 1]),
			'activeFilters' => $active,
			'resetHref' => $this->withoutFilterLink('*'),
			'columns' => $columns,
			'rows' => $rows,
			'submitUrl' => $this->link('submit!'),
			'selection' => $state['selection'],
			'editable' => $state['editable'],
			'canReorder' => $state['canReorder'],
			'bulkActions' => $bulk,
			'bulkDelete' => $list->hasBulkDelete() && $state['canDelete'],
			'pager' => [
				'total' => $pager->total,
				'first' => $pager->total > 0 ? $pager->firstItem() : 0,
				'last' => $pager->total > 0 ? $pager->lastItem() : 0,
				'page' => $pager->page,
				'pages' => $pager->pages,
				'numbers' => $numbers,
				'prevHref' => $pager->page > 1 ? $this->link('this', ['page' => $pager->page - 1]) : null,
				'nextHref' => $pager->page < $pager->pages ? $this->link('this', ['page' => $pager->page + 1]) : null,
				'perPage' => $pager->perPage,
				'perPageOptions' => $state['perPageOptions'],
				'perPageName' => $this->getParameterId('perPage'),
				'perPageAction' => $this->link('this', ['perPage' => null, 'page' => 1]),
			],
		];
	}

	/**
	 * Odeslání tabulky: „Uložit vše“ (úpravy v řádcích), hromadná akce nebo smazání řádku.
	 * Tlačítko posílá action = save | delete | bulk-<n> | delete-row:<id>.
	 */
	#[Requires(methods: 'POST', sameOrigin: true)]
	public function handleSubmit(): void
	{
		$presenter = $this->presenter();
		$post = $presenter->getRequest()->getPost();
		$action = \is_string($post['action'] ?? null) ? $post['action'] : 'save';

		if (!$presenter->isAllowedAction('edit')) {
			$this->error('Na úpravy nemáte oprávnění.', 403);
		}

		$ids = \array_values(\array_filter(\is_array($post['ids'] ?? null) ? $post['ids'] : [], 'is_string'));

		match (true) {
			$action === 'save' => $this->saveRows(\is_array($post['row'] ?? null) ? $post['row'] : []),
			$action === 'delete' => $this->deleteRows($ids),
			Strings::startsWith($action, 'delete-row:') => $this->deleteRows([Strings::substring($action, 11)]),
			Strings::startsWith($action, 'bulk-') => $this->bulkSet((int) Strings::substring($action, 5), $ids),
			default => $this->error('Neznámá akce.'),
		};

		$this->redirect('this');
	}

	/**
	 * Odkaz na seznam bez jednoho filtru (štítek v „Aktivních filtrech“). '' = hledání, '*' = vše.
	 */
	public function withoutFilterLink(string $name): string
	{
		$filters = $this->f;

		if ($name === '*') {
			$filters = [];
		} else {
			unset($filters[$name]);
		}

		return $this->link('this', ['q' => $name === '' || $name === '*' ? '' : $this->q, 'f' => $filters, 'page' => 1]);
	}

	public function sortLink(Column $column): string
	{
		[$sortKey, $direction] = $this->getSort();
		$next = $sortKey === $column->key && $direction === 'ASC' ? 'DESC' : 'ASC';

		return $this->link('this', ['sort' => $column->key, 'dir' => $next, 'page' => 1]);
	}

	/**
	 * Hodnota buňky pro zobrazení (bez HTML).
	 */
	public function cellValue(Entity $row, Column $column): mixed
	{
		$callback = $column->getValueCallback();
		$value = $callback !== null ? $callback($row) : $row->getValue($column->name, $column->mutation);

		if ($column->getPattern() !== null && $value !== null && $value !== '') {
			$value = \sprintf($column->getPattern(), \is_scalar($value) ? (string) $value : '');
		}

		if ($column->type === Column::TYPE_DATE && $value !== null && $value !== '') {
			$value = (new \DateTimeImmutable((string) $value))->format($column->getFormat() ?? 'j. n. Y');
		}

		return $value;
	}

	/**
	 * Adresa odkazu ven ze sloupce s ->externalUrl(), nebo null (prázdná hodnota).
	 */
	public function cellUrl(Entity $row, Column $column): ?string
	{
		$href = $column->getHref();

		if ($href !== null) {
			$url = $href($row);

			return \is_string($url) && $url !== '' ? $url : null;
		}

		$pattern = $column->getExternalUrl();

		if ($pattern === null) {
			return null;
		}

		$value = $row->getValue($column->name, $column->mutation);

		if (!\is_scalar($value) || (string) $value === '') {
			return null;
		}

		return \sprintf($pattern, \rawurlencode((string) $value));
	}

	/**
	 * Hodnoty pro šablonu i pro Vue (pageProps).
	 * @return array<string, mixed>
	 */
	private function state(): array
	{
		$list = $this->getList();
		$collection = $this->filteredCollection();
		$pager = new Pager($collection->enum(), $this->getPerPage(), $this->page);
		[$sortKey, $direction] = $this->getSort();
		$this->applySort($collection, $sortKey, $direction);
		$collection->page($pager->page, $pager->perPage);

		$presenter = $this->presenter();
		$meta = $presenter->getDefinition()->getMeta();
		$canEdit = $presenter->isAllowedAction('edit');
		$priority = $list->getPriorityColumn();
		$rows = $collection->toArray();
		$usages = [];
		$locked = [];
		$undeletable = [];

		foreach ($rows as $row) {
			$locations = $presenter->getDefinition()->usages($row);
			$usages[(string) $row->getPK()] = $locations === null ? null : \count($locations);
			$locked[(string) $row->getPK()] = $presenter->getDefinition()->lockReason($row);
			$undeletable[(string) $row->getPK()] = $presenter->getDefinition()->deleteBlockReason($row);
		}

		return [
			'list' => $list,
			'rows' => $rows,
			'usages' => $usages,
			'locked' => $locked,
			'undeletable' => $undeletable,
			'pager' => $pager,
			'sortKey' => $sortKey,
			'direction' => $direction,
			'mutations' => $presenter->mutations(),
			'localizedColumns' => $this->localizedColumns(),
			'filterValues' => $this->filterValues(),
			'activeFilters' => $this->activeFilters(),
			'perPageOptions' => \array_values(\array_unique([...ListBuilder::PER_PAGE_OPTIONS, $list->getPerPage()])),
			'canEdit' => $canEdit,
			'canDelete' => $presenter->canDelete(),
			'hasDetail' => $meta->hasDetail() && $canEdit,
			'editable' => $canEdit && $list->getEditableColumns() !== [],
			'selection' => $canEdit && ($list->getBulkActions() !== [] || ($list->hasBulkDelete() && $presenter->canDelete())),
			'canReorder' => $canEdit && $priority !== null && $sortKey === $priority->key && $direction === 'ASC',
			'pkName' => $this->pkName(),
			'treeLevels' => $sortKey === ListBuilder::TREE ? $this->treeLevels() : [],
		];
	}

	/**
	 * Jedna buňka pro Vue (stejné větve jako šablona list.latte).
	 * @param array<string, mixed> $state
	 * @return array<string, mixed>
	 */
	private function cellProps(Entity $row, Column $column, array $state): array
	{
		$presenter = $this->presenter();
		$pk = (string) $row->getPK();
		$name = 'row[' . $pk . '][' . $column->key . ']';
		$editable = $column->isEditable() && $state['canEdit'];

		if ($column->type === Column::TYPE_MUTATIONS) {
			$pills = [];

			foreach ($state['mutations'] as $mutation) {
				$filled = false;

				if ($column->mutation !== null) {
					$filled = (bool) $row->getValue($column->mutation, $mutation);
				} else {
					foreach ($state['localizedColumns'] as $localized) {
						$filled = $filled || (string) $row->getValue($localized, $mutation) !== '';
					}
				}

				$pills[] = ['code' => $mutation, 'filled' => $filled];
			}

			return ['kind' => 'mutations', 'pills' => $pills];
		}

		if ($column->type === Column::TYPE_IMAGE) {
			return ['kind' => 'image', 'src' => $presenter->imageUrl($column->getDirectory(), $row->getValue($column->name))];
		}

		if ($column->type === Column::TYPE_FILE) {
			$filename = $row->getValue($column->name);

			return ['kind' => 'file', 'filename' => \is_scalar($filename) ? (string) $filename : '', 'href' => $presenter->fileUrl($column->getDirectory(), $filename)];
		}

		if ($column->type === Column::TYPE_USAGE) {
			$count = $state['usages'][$pk] ?? null;

			return ['kind' => 'usage', 'count' => $count, 'href' => $count ? $presenter->link('usage', ['id' => $pk]) : null];
		}

		if ($column->type === Column::TYPE_STATUS) {
			$status = $column->getState($row->getValue($column->name));

			return ['kind' => 'status', 'label' => $status[0] ?? null, 'variant' => $status[1] ?? null];
		}

		if ($column->type === Column::TYPE_CHECKBOX) {
			return ['kind' => 'checkbox', 'checked' => (bool) $row->getValue($column->name), 'name' => $editable ? $name : null];
		}

		if ($editable) {
			$value = $row->getValue($column->name, $column->mutation);

			return [
				'kind' => 'input',
				'input' => Arrays::contains([Column::TYPE_INTEGER, Column::TYPE_PRIORITY], $column->type) ? 'number' : 'text',
				'priority' => $column->type === Column::TYPE_PRIORITY,
				'name' => $name,
				'value' => \is_scalar($value) ? (string) $value : '',
			];
		}

		$value = $this->cellValue($row, $column);

		return [
			'kind' => 'text',
			'text' => \is_scalar($value) ? (string) $value : '',
			'editHref' => $column->isLink() && $state['hasDetail'] ? $presenter->link('edit', ['id' => $pk]) : null,
			'url' => $this->cellUrl($row, $column),
			'indent' => $state['treeLevels'][$pk] ?? 0,
		];
	}

	/**
	 * @param array<mixed> $posted pk → [klíč sloupce → hodnota]
	 */
	private function saveRows(array $posted): void
	{
		$presenter = $this->presenter();
		$columns = $this->getList()->getEditableColumns();
		$entities = $this->loadEntities(\array_map('strval', \array_keys($posted)));
		$structure = $presenter->getDefinition()->getMeta()->getRepository()->getStructure();
		$errors = [];
		$changes = [];

		foreach ($entities as $pk => $entity) {
			if ($presenter->getDefinition()->lockReason($entity) !== null) {
				continue;
			}

			$values = \is_array($posted[$pk] ?? null) ? $posted[$pk] : [];
			/** @var array<string, mixed> $new */
			$new = [];
			/** @var array<string, mixed> $old */
			$old = [];
			/** @var array<string, array<string, mixed>> $newLocalized */
			$newLocalized = [];
			/** @var array<string, array<string, mixed>> $oldLocalized */
			$oldLocalized = [];

			foreach ($columns as $column) {
				if (!\array_key_exists($column->key, $values) || !\is_scalar($values[$column->key])) {
					continue;
				}

				$raw = (string) $values[$column->key];

				if (Arrays::contains([Column::TYPE_INTEGER, Column::TYPE_PRIORITY], $column->type) && !Validators::isNumericInt(Strings::trim($raw))) {
					$errors[] = "{$column->label}: „{$raw}“ není celé číslo.";

					continue;
				}

				$nullable = (bool) $structure->getColumn($column->name)?->isNullable();
				$value = $this->normalize($column, $raw, $nullable);
				$current = $entity->getValue($column->name, $column->mutation);

				if ($this->same($column, $current, $value)) {
					continue;
				}

				if ($column->mutation !== null) {
					$newLocalized[$column->name][$column->mutation] = $value;
					$oldLocalized[$column->name][$column->mutation] = $current;
				} else {
					$new[$column->name] = $value;
					$old[$column->name] = $current;
				}
			}

			$new += $newLocalized;
			$old += $oldLocalized;

			if ($new === []) {
				continue;
			}

			$changes[$pk] = [$entity, $new, $old];
		}

		if ($errors !== []) {
			$presenter->flashMessage('Nic se neuložilo. ' . \implode(' ', \array_unique($errors)), 'error');

			return;
		}

		if ($changes === []) {
			$presenter->flashMessage('Žádné změny k uložení.', 'info');

			return;
		}

		$undo = [];

		foreach ($changes as $pk => [$entity, $new, $old]) {
			$entity->update($new);
			$presenter->logChange(ChangeLogger::TYPE_DETAIL, (string) $pk);
			$undo[] = ['update', (string) $pk, $old];
		}

		$presenter->getDefinition()->changed();
		$presenter->flashWithUndo('Uloženo: ' . self::records(\count($changes)) . '.', $undo);
	}

	/**
	 * @param list<string> $ids
	 */
	private function deleteRows(array $ids): void
	{
		$presenter = $this->presenter();

		if (!$presenter->canDelete()) {
			$this->error('Na mazání nemáte oprávnění.', 403);
		}

		$undo = [];
		$deleted = 0;
		$failed = 0;
		$skipped = [];

		foreach ($this->loadEntities($ids) as $pk => $entity) {
			$locations = $presenter->getDefinition()->usages($entity);

			$definition = $presenter->getDefinition();

			if (($locations !== null && $locations !== []) || $definition->lockReason($entity) !== null || $definition->deleteBlockReason($entity) !== null) {
				$skipped[] = $presenter->entityTitle($entity);

				continue;
			}

			$data = $entity->toArray();
			$undoable = $definition->beforeDelete($entity);

			try {
				$entity->delete();
			} catch (\PDOException) {
				$failed++;

				continue;
			}

			$data[ResourcePresenter::UNDO_FILES] = $presenter->trashFiles($entity);
			$presenter->logChange(ChangeLogger::TYPE_DELETE, (string) $pk);
			$deleted++;

			if (!$undoable) {
				continue;
			}

			$undo[] = ['restore', (string) $pk, $data];
		}

		if ($deleted > 0) {
			$presenter->getDefinition()->changed();
			$presenter->flashWithUndo('Smazáno: ' . self::records($deleted) . '.', $undo);
		}

		if ($skipped !== []) {
			$presenter->flashMessage('Nesmazáno (používá se na stránkách, nebo nejde mazat): ' . \implode(', ', $skipped) . '.', 'warning');
		}

		if ($failed > 0) {
			$presenter->flashMessage('Nepodařilo se smazat ' . self::records($failed) . ' — nejspíš se na ně odkazují jiná data.', 'error');
		}

		if ($deleted > 0 || $failed !== 0 || $skipped !== []) {
			return;
		}

		$presenter->flashMessage('Nevybrali jste žádný řádek.', 'warning');
	}

	/**
	 * @param list<string> $ids
	 */
	private function bulkSet(int $index, array $ids): void
	{
		$presenter = $this->presenter();
		$action = $this->getList()->getBulkActions()[$index] ?? $this->error('Neznámá hromadná akce.');
		$undo = [];

		foreach ($this->loadEntities($ids) as $pk => $entity) {
			if ($presenter->getDefinition()->lockReason($entity) !== null) {
				continue;
			}

			$current = $entity->getValue($action->column);

			$same = \is_bool($action->value)
				? (bool) $current === $action->value
				: ($current === null ? null : (string) $current) === ($action->value === null ? null : (string) $action->value);

			if ($same) {
				continue;
			}

			$entity->update([$action->column => $action->value]);
			$presenter->logChange(ChangeLogger::TYPE_DETAIL, (string) $pk);
			$undo[] = ['update', (string) $pk, [$action->column => $current]];
		}

		if ($ids === []) {
			$presenter->flashMessage('Nevybrali jste žádný řádek.', 'warning');

			return;
		}

		if ($undo === []) {
			$presenter->flashMessage('Vybrané řádky už ten stav mají.', 'info');

			return;
		}

		$presenter->getDefinition()->changed();
		$presenter->flashWithUndo($action->label . ': ' . self::records(\count($undo)) . '.', $undo);
	}

	private function normalize(Column $column, string $raw, bool $nullable): string|int|bool|null
	{
		return match ($column->type) {
			Column::TYPE_CHECKBOX => $raw === '1',
			Column::TYPE_INTEGER, Column::TYPE_PRIORITY => (int) Strings::trim($raw),
			default => $nullable && $raw === '' ? null : $raw,
		};
	}

	private function same(Column $column, mixed $current, string|int|bool|null $value): bool
	{
		return match ($column->type) {
			Column::TYPE_CHECKBOX => (bool) $current === $value,
			Column::TYPE_INTEGER, Column::TYPE_PRIORITY => $current !== null && (int) $current === $value,
			default => ($current === null ? null : (string) $current) === ($value === null ? null : (string) $value),
		};
	}

	/**
	 * @param list<string> $ids
	 * @return array<string, \StORM\Entity>
	 */
	private function loadEntities(array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$repository = $this->presenter()->getDefinition()->getMeta()->getRepository();
		$entities = [];

		foreach ($repository->many()->where('this.' . $this->pkName(), $ids)->toArray() as $entity) {
			$entities[(string) $entity->getPK()] = $entity;
		}

		return $entities;
	}

	/**
	 * Kolekce po hledání a filtrech (bez řazení a stránkování).
	 * @return \StORM\Collection<\StORM\Entity>
	 */
	private function filteredCollection(): Collection
	{
		$collection = $this->presenter()->getDefinition()->getMeta()->getRepository()->many();
		$query = Strings::trim($this->q);

		if ($query !== '') {
			$conditions = [];

			foreach ($this->getList()->getSearchableColumns() as $column) {
				foreach ($this->sqlColumns($column->name, $column->mutation) as $sqlColumn) {
					$conditions[] = "$sqlColumn LIKE :bo_q";
				}
			}

			$params = ['bo_q' => '%' . \addcslashes($query, '%_\\') . '%'];

			foreach ($this->getList()->getSearchAlso() as $extra) {
				$condition = $extra($query);

				if ($condition === null) {
					continue;
				}

				$conditions[] = '(' . $condition[0] . ')';
				$params += $condition[1];
			}

			if ($conditions !== []) {
				$collection->where('(' . \implode(' OR ', \array_unique($conditions)) . ')', $params);
			}
		}

		foreach ($this->getList()->getFilters() as $filter) {
			$value = $this->filterValues()[$filter->name];

			if ($value === null) {
				continue;
			}

			$filter->apply($collection, $value, fn (): string => $this->sqlColumn($filter->name));
		}

		return $collection;
	}

	/**
	 * Platné hodnoty filtrů (neplatná hodnota z adresy = výchozí).
	 * @return array<string, string|null>
	 */
	private function filterValues(): array
	{
		$values = [];

		foreach ($this->getList()->getFilters() as $filter) {
			$value = $this->f[$filter->name] ?? null;
			$values[$filter->name] = \is_string($value) && $filter->hasItem($value) ? $value : $filter->getDefault();
		}

		return $values;
	}

	/**
	 * Štítky „Aktivní filtry“: klíč filtru ('' = hledání) → text.
	 * @return array<string, string>
	 */
	private function activeFilters(): array
	{
		$active = [];

		if (Strings::trim($this->q) !== '') {
			$active[''] = 'Hledat: ' . Strings::trim($this->q);
		}

		foreach ($this->getList()->getFilters() as $filter) {
			$value = $this->filterValues()[$filter->name];

			if ($value === null || $value === $filter->getDefault()) {
				continue;
			}

			$active[$filter->name] = $filter->label . ': ' . $filter->getItems()[$value];
		}

		return $active;
	}

	/**
	 * @return array{string|null, string} klíč sloupce (nebo null) a směr
	 */
	private function getSort(): array
	{
		$list = $this->getList();
		$column = $list->getColumn($this->sort);

		if ($column !== null && $column->isSortable()) {
			return [$column->key, $this->dir === 'DESC' ? 'DESC' : 'ASC'];
		}

		return [$list->getDefaultSort(), $list->getDefaultDirection()];
	}

	/**
	 * @param \StORM\Collection<\StORM\Entity> $collection
	 */
	private function applySort(Collection $collection, ?string $sortKey, string $direction): void
	{
		$order = [];
		$column = $sortKey !== null ? $this->getList()->getColumn($sortKey) : null;

		if ($sortKey === ListBuilder::TREE) {
			$link = $this->presenter()->getDefinition()->getMeta()->getRepository()->getConnection()->getLink();
			$keys = \array_map(static fn (string|int $key): string => (string) $link->quote((string) $key), \array_keys($this->treeLevels()));

			if ($keys !== []) {
				$order['FIELD(this.' . $this->pkName() . ', ' . \implode(', ', $keys) . ')'] = 'ASC';
			}
		} elseif ($column !== null) {
			$order[$this->sqlColumn($column->name, $column->mutation)] = $direction;
		} elseif ($sortKey !== null) {
			$order[$this->sqlColumn($sortKey)] = $direction;
		}

		// Stálé pořadí při shodných hodnotách (stránkování, přetahování).
		$order['this.' . $this->pkName()] = 'ASC';
		$collection->orderBy($order);
	}

	/**
	 * Strom (ListBuilder::tree()) do hloubky: klíč záznamu → úroveň (0 = kořen), v pořadí výpisu.
	 * Záznam s neexistujícím nadřazeným nebo v cyklu se ukáže na konci jako kořen.
	 * @return array<string, int>
	 */
	private function treeLevels(): array
	{
		if ($this->treeLevels !== null) {
			return $this->treeLevels;
		}

		$list = $this->getList();
		$parent = (string) $list->getTreeParent();
		$children = [];
		$all = [];

		foreach ($this->presenter()->getDefinition()->getMeta()->getRepository()->many()->orderBy($list->getTreeOrder()) as $entity) {
			$key = (string) $entity->getPK();
			$all[] = $key;
			$children[(string) ($entity->getValue($parent) ?? '')][] = $key;
		}

		$levels = [];
		$walk = static function (string $parentKey, int $level) use (&$walk, &$levels, $children): void {
			foreach ($children[$parentKey] ?? [] as $key) {
				if (isset($levels[$key])) {
					continue;
				}

				$levels[$key] = $level;
				$walk($key, $level + 1);
			}
		};
		$walk('', 0);

		foreach ($all as $key) {
			if (isset($levels[$key])) {
				continue;
			}

			$levels[$key] = 0;
			$walk($key, 1);
		}

		return $this->treeLevels = $levels;
	}

	private function getPerPage(): int
	{
		$options = [...ListBuilder::PER_PAGE_OPTIONS, $this->getList()->getPerPage()];

		return Arrays::contains($options, $this->perPage) ? $this->perPage : $this->getList()->getPerPage();
	}

	/**
	 * SQL sloupec vlastnosti; u jazykového sloupce aktuální (nebo zadaný) jazyk.
	 */
	private function sqlColumn(string $property, ?string $mutation = null): string
	{
		$repository = $this->presenter()->getDefinition()->getMeta()->getRepository();
		$column = $repository->getStructure()->getColumn($property);

		if ($column === null) {
			throw new \LogicException("Sloupec '$property' v entitě agendy není.");
		}

		$name = 'this.' . $column->getName();

		if (!$column->hasMutations()) {
			return $name;
		}

		$connection = $repository->getConnection();

		return $name . ($connection->getAvailableMutations()[$mutation ?? $connection->getMutation()] ?? $connection->getMutationSuffix());
	}

	/**
	 * SQL sloupce pro hledání: jazykový sloupec bez pevného jazyka ve všech jazycích.
	 * @return list<string>
	 */
	private function sqlColumns(string $property, ?string $mutation): array
	{
		$repository = $this->presenter()->getDefinition()->getMeta()->getRepository();
		$column = $repository->getStructure()->getColumn($property);

		if ($column === null || !$column->hasMutations() || $mutation !== null) {
			return [$this->sqlColumn($property, $mutation)];
		}

		return \array_map(fn (string $mutation): string => $this->sqlColumn($property, $mutation), $this->presenter()->mutations());
	}

	/**
	 * Jazykové sloupce seznamu — pro sloupec „Jazyky“ bez vlastního sloupce.
	 * @return list<string>
	 */
	private function localizedColumns(): array
	{
		$structure = $this->presenter()->getDefinition()->getMeta()->getRepository()->getStructure();
		$names = [];

		foreach ($this->getList()->getColumns() as $column) {
			if ($column->type === Column::TYPE_MUTATIONS || !$structure->getColumn($column->name)?->hasMutations()) {
				continue;
			}

			$names[] = $column->name;
		}

		return \array_values(\array_unique($names));
	}

	private function pkName(): string
	{
		return $this->presenter()->getDefinition()->getMeta()->getRepository()->getStructure()->getPK()->getName();
	}

	private function getList(): ListBuilder
	{
		return $this->list ??= $this->presenter()->getDefinition()->buildList();
	}

	private function presenter(): ResourcePresenter
	{
		$presenter = $this->getPresenter();

		if (!$presenter instanceof ResourcePresenter) {
			throw new \LogicException('ListControl patří jen do ResourcePresenter.');
		}

		return $presenter;
	}

	private static function records(int $count): string
	{
		return $count . ' ' . match (true) {
			$count === 1 => 'záznam',
			$count >= 2 && $count <= 4 => 'záznamy',
			default => 'záznamů',
		};
	}
}
