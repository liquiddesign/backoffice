<?php

declare(strict_types=1);

namespace Backoffice\Shell;

use Nette\Forms\Form;

/**
 * Všechno, co přihlašovací stránka (templates/signIn.latte) potřebuje. Skládá ji
 * ShellContext::createSignInView(); přihlášení samo (ověření hesla, 2FA, omezení pokusů) zůstává
 * na projektu.
 */
final class SignInView
{
	public const STEP_PASSWORD = 'password';

	public const STEP_CODE = 'code';

	/**
	 * @param \Nette\Forms\Form|null $form formulář aktuálního kroku; null = přihlášení je dočasně zablokované
	 * @param list<string> $errors chybové hlášky nad formulářem (špatné heslo, kód…)
	 * @param int|null $blockedMinutes za kolik minut půjde po zablokování znovu se přihlásit
	 * @param string|null $backHref odkaz „Zpět na přihlášení“ z kroku s kódem
	 */
	public function __construct(
		public readonly ShellConfig $config,
		public readonly string $cssHref,
		public readonly string $markHref,
		public readonly ?Form $form,
		public readonly string $step = self::STEP_PASSWORD,
		public readonly array $errors = [],
		public readonly ?int $blockedMinutes = null,
		public readonly ?string $backHref = null,
		public readonly string $userField = 'login',
		public readonly string $passwordField = 'password',
		public readonly string $codeField = 'key',
		public readonly string $submitField = 'submit',
	) {
	}

	public function isCodeStep(): bool
	{
		return $this->step === self::STEP_CODE;
	}

	public function isBlocked(): bool
	{
		return $this->form === null;
	}
}
