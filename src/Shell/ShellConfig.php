<?php

declare(strict_types=1);

namespace Backoffice\Shell;

/**
 * Nastavení shellu z konfigurace `backoffice:` (viz BackofficeExtension).
 */
final class ShellConfig
{
	public function __construct(
		public readonly string $title,
		public readonly ?string $subtitle = null,
		public readonly Environment $environment = new Environment(),
		public readonly ?string $webUrl = null,
		public readonly string $signInLink = ':Admin:Login:default',
		public readonly ?string $signOutLink = null,
		public readonly ?string $dashboardLink = null,
		public readonly ?string $legacyHead = null,
		public readonly ?string $legacyFoot = null,
		public readonly SignInConfig $signIn = new SignInConfig(),
	) {
	}

	/**
	 * dev / test / stage; null = produkce.
	 */
	public function environmentName(): ?string
	{
		return $this->environment->name();
	}

	public function environmentLabel(): ?string
	{
		return $this->environment->label();
	}
}
