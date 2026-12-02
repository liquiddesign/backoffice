<?php

declare(strict_types=1);

namespace Backoffice\Shell;

use Backoffice\Security\AccessChecker;
use Nette\Application\UI\InvalidLinkException;
use Nette\Application\UI\Presenter;
use Nette\Forms\Form;

/**
 * Skládá ShellView pro jednu stránku — pro nativní presentery balíku i pro staré presentery přes most.
 */
final class ShellContext
{
	public const LAYOUT = __DIR__ . '/templates/@layout.latte';

	public const SIGN_IN = __DIR__ . '/templates/signIn.latte';

	/** HTML stránky Vue aplikace (první načtení; další přechody už jsou JSON). */
	public const APP = __DIR__ . '/templates/app.latte';

	public const ASSETS_DIR = __DIR__ . '/../../dist';

	public function __construct(
		public readonly ShellConfig $config,
		private readonly Navigation $navigation,
		public readonly AccessChecker $access,
	) {
	}

	/**
	 * @param array<mixed> $breadcrumbs položky ve formátu headerTree ze starého adminu: [popisek, odkaz?, parametry?]
	 * @param array<mixed> $buttons HTML řetězce nebo Nette\Utils\Html
	 */
	public function createView(Presenter $presenter, string $title, array $breadcrumbs = [], array $buttons = [], bool $legacy = false): ShellView
	{
		return new ShellView(
			config: $this->config,
			navigation: $this->navigation->getGroups($presenter->getName(), $presenter->getParameters()),
			title: $title,
			breadcrumbs: $this->resolveBreadcrumbs($presenter, $breadcrumbs),
			buttons: \array_values($buttons),
			userName: $this->access->getDisplayName(),
			cssHref: $this->assetHref($presenter, 'backoffice.css'),
			jsHref: $this->assetHref($presenter, 'backoffice.js'),
			signOutHref: $this->safeLink($presenter, $this->config->signOutLink),
			dashboardHref: $this->safeLink($presenter, $this->config->dashboardLink),
			legacy: $legacy,
		);
	}

	/**
	 * Shell pro Vue aplikaci: totéž co createView(), ale jako data (menu, hlavička, uživatel, prostředí).
	 * @param array<mixed> $breadcrumbs
	 * @param array<mixed> $buttons
	 * @return array<string, mixed>
	 */
	public function payload(Presenter $presenter, string $title, array $breadcrumbs = [], array $buttons = []): array
	{
		$view = $this->createView($presenter, $title, $breadcrumbs, $buttons);
		$navigation = [];

		foreach ($view->navigation as $group) {
			$items = [];

			foreach ($group->items as $item) {
				$items[] = [
					'label' => $item->label,
					'href' => $this->safeLink($presenter, $item->link, $item->args),
					'icon' => $item->icon ?? $group->icon,
					'active' => $item->active,
				];
			}

			$navigation[] = ['title' => $group->title, 'items' => $items];
		}

		return [
			'title' => $view->title,
			'appTitle' => $this->config->title,
			'subtitle' => $this->config->subtitle,
			'breadcrumbs' => $view->breadcrumbs,
			'buttons' => \array_map(static fn (mixed $button): string => (string) $button, $view->buttons),
			'navigation' => $navigation,
			'user' => $view->userName,
			'userInitials' => $view->userInitials(),
			'environment' => $this->config->environmentName(),
			'environmentLabel' => $this->config->environmentLabel(),
			'webUrl' => $this->config->webUrl,
			'signOutHref' => $view->signOutHref,
			'dashboardHref' => $view->dashboardHref,
		];
	}

	/**
	 * Verze sestavené Vue aplikace (dist/app.js). Stránka ji nese s sebou; když se liší od verze
	 * načtené v prohlížeči (mezitím nasazeno), aplikace se načte znovu celá.
	 */
	public function appVersion(): string
	{
		$path = self::ASSETS_DIR . '/app.js';

		return \is_file($path) ? (string) \filemtime($path) . '-' . (string) \filesize($path) : '0';
	}

	/**
	 * Adresy assetů Vue aplikace (pro šablonu APP).
	 * @return array{css: string, app: string, favicon: string|null}
	 */
	public function appAssets(Presenter $presenter): array
	{
		return [
			'css' => $this->assetHref($presenter, 'backoffice.css'),
			'app' => $this->assetHref($presenter, 'app.js'),
			'favicon' => $this->config->signIn->favicon,
		];
	}

	/**
	 * Přihlašovací stránka v podobě shellu. Presenter projektu si nastaví šablonu
	 * (`$this->template->setFile(ShellContext::SIGN_IN)`) a předá do ní `signIn` z této metody.
	 * @param list<string> $errors
	 */
	public function createSignInView(
		Presenter $presenter,
		?Form $form,
		string $step = SignInView::STEP_PASSWORD,
		array $errors = [],
		?int $blockedMinutes = null,
		?string $backHref = null,
	): SignInView {
		return new SignInView(
			config: $this->config,
			cssHref: $this->assetHref($presenter, 'backoffice.css'),
			markHref: $this->assetHref($presenter, 'liquid-admin.png'),
			form: $form,
			step: $step,
			errors: $errors,
			blockedMinutes: $blockedMinutes,
			backHref: $backHref,
		);
	}

	private function assetHref(Presenter $presenter, string $file): string
	{
		$path = self::ASSETS_DIR . '/' . $file;
		$version = \is_file($path) ? (string) \filemtime($path) : '0';

		return $presenter->link(':Backoffice:Asset:default', ['file' => $file, 'v' => $version]);
	}

	/**
	 * @param array<mixed> $items
	 * @return list<array{label: string, href: string|null}>
	 */
	private function resolveBreadcrumbs(Presenter $presenter, array $items): array
	{
		$result = [];

		foreach ($items as $item) {
			if (\is_string($item)) {
				$result[] = ['label' => $item, 'href' => null];

				continue;
			}

			if (!\is_array($item) || !isset($item[0])) {
				continue;
			}

			$link = isset($item[1]) && \is_string($item[1]) ? $item[1] : null;
			$args = isset($item[2]) ? (\is_array($item[2]) ? $item[2] : [$item[2]]) : [];
			$result[] = ['label' => (string) $item[0], 'href' => $this->safeLink($presenter, $link, $args)];
		}

		return $result;
	}

	/**
	 * @param array<mixed> $args
	 */
	private function safeLink(Presenter $presenter, ?string $link, array $args = []): ?string
	{
		if ($link === null) {
			return null;
		}

		try {
			return $presenter->link($link, $args);
		} catch (InvalidLinkException) {
			return null;
		}
	}
}
