<?php

declare(strict_types=1);

namespace Backoffice\UI;

use Backoffice\Shell\Icons;
use Backoffice\Shell\ShellContext;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\DI\Attributes\Inject;
use Nette\Utils\Html;

/**
 * Předek nativních stránek administrace. Hlídá přihlášení a oprávnění, vykresluje shell.
 *
 * V render*() stačí nastavit $this->title, případně $this->breadcrumbs a $this->buttons.
 */
abstract class BackofficePresenter extends Presenter
{
	/**
	 * Hlavička požadavku Vue aplikace: odpovědí je stránka jako JSON (komponenta, data, shell).
	 * Spolu s X-Requested-With (isAjax) — přesměrování pak Nette pošle jako {"redirect": url}.
	 */
	public const PAGE_HEADER = 'X-Backoffice-Page';

	#[Inject]
	public ShellContext $shell;

	protected string $title = '';

	/** @var list<array<mixed>|string> položky [popisek, odkaz?, parametry?] */
	protected array $breadcrumbs = [];

	/** @var list<\Nette\Utils\Html|string> */
	protected array $buttons = [];

	public function checkRequirements(mixed $element): void
	{
		parent::checkRequirements($element);

		if (!$this->shell->access->isLoggedIn()) {
			$this->redirect($this->shell->config->signInLink, ['backlink' => $this->storeRequest()]);
		}

		if ($this->shell->access->isAllowed($this->permissionLink())) {
			return;
		}

		$this->error('Na tuto stránku nemáte oprávnění.', 403);
	}

	/**
	 * @return array<string>
	 */
	public function formatLayoutTemplateFiles(): array
	{
		return [ShellContext::LAYOUT];
	}

	public function handleLogout(): void
	{
		$this->getUser()->logout(true);
		$this->redirect($this->shell->config->signInLink);
	}

	/**
	 * Požadavek Vue aplikace (přechod mezi stránkami, odeslání formuláře) — odpověď JSON.
	 */
	public function isPageRequest(): bool
	{
		return $this->isAjax() && $this->getHttpRequest()->getHeader(self::PAGE_HEADER) === '1';
	}

	/**
	 * Stránku kreslí Vue komponenta $component s daty $props. Požadavek Vue aplikace dostane JSON,
	 * první načtení HTML s týmiž daty (šablona ShellContext::APP), ze kterého se aplikace spustí.
	 * @param array<string, mixed> $props
	 */
	protected function sendPage(string $component, array $props): void
	{
		$page = [
			'component' => $component,
			'props' => $props,
			'shell' => $this->shell->payload($this, $this->title, $this->breadcrumbs, $this->buttons),
			'flashes' => $this->pageFlashes(),
			'version' => $this->shell->appVersion(),
		];

		if ($this->isPageRequest()) {
			$this->sendJson($page);
		}

		// JSON do <script type="application/json">: HEX_TAG a HEX_AMP, ať text nemůže ukončit značku.
		$flags = \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_THROW_ON_ERROR;
		$this->setLayout(false);
		$template = $this->getTemplate();
		\assert($template instanceof Template);
		$template->setFile(ShellContext::APP);
		$template->page = $page;
		$template->pageJson = \json_encode($page, $flags);
		$template->iconsJson = \json_encode(Icons::all(), $flags);
		$template->assets = $this->shell->appAssets($this);
	}

	/**
	 * Zprávy po přesměrování (flashMessage) jako data pro Vue.
	 * @return list<array{type: string, message: string, undo: string|null}>
	 */
	protected function pageFlashes(): array
	{
		if (!$this->hasFlashSession()) {
			return [];
		}

		$flashes = [];

		foreach ((array) $this->getFlashSession()->get($this->getParameterId('flash')) as $flash) {
			if (!$flash instanceof \stdClass) {
				continue;
			}

			$flashes[] = [
				'type' => (string) $flash->type,
				'message' => (string) $flash->message,
				'undo' => isset($flash->undo) && \is_string($flash->undo) ? $flash->undo : null,
			];
		}

		return $flashes;
	}

	/**
	 * Odkaz, na který se ptá AccessChecker. Agendy ho mění na starý presenter (Meta::replaces).
	 */
	protected function permissionLink(): string
	{
		return ':' . $this->getName() . ':' . $this->getAction();
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();

		$this->template->legacyHead = null;
		$this->template->legacyFoot = null;
		$this->template->shellFactory = fn () => $this->shell->createView($this, $this->title, $this->breadcrumbs, $this->buttons);
	}

	/**
	 * @param array<mixed> $args
	 */
	protected function button(string $label, string $link, array $args = [], string $variant = 'primary', ?string $icon = null): Html
	{
		$a = Html::el('a', ['class' => 'bo-btn bo-btn-' . $variant, 'href' => $this->link($link, $args)]);

		if ($icon !== null) {
			$a->addHtml(Icons::get($icon, 16));
		}

		return $a->addText($label);
	}
}
