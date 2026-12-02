<?php

declare(strict_types=1);

namespace Backoffice\Shell;

use Nette\Utils\Strings;

/**
 * Projekt na přihlašovací stránce (`backoffice: signIn:`). Levý panel patří Liquid Admin a je
 * v balíku; vpravo nad formulářem je projekt: znak, název (`subtitle` ze shellu, jinak `title`)
 * a řádek pod ním.
 *
 * ```neon
 * signIn:
 *     logo: %appDir%/Admin/templates/logo.svg # SVG s fill="currentColor" (kreslí se barvou značky)
 *     headline: Administrace webu pse.cz
 *     help: Nemůžete se přihlásit? Obraťte se na správce administrace v PSE.
 *     favicon: /public/images/favicon/favicon-32x32.png
 * ```
 */
final class SignInConfig
{
	public function __construct(
		public readonly ?string $logo = null,
		public readonly ?string $headline = null,
		public readonly ?string $help = null,
		public readonly ?string $favicon = null,
	) {
	}

	/**
	 * Obsah SVG znaku, nebo null. Soubor patří projektu (konfigurace), proto se vkládá tak, jak je.
	 */
	public function logoSvg(): ?string
	{
		if ($this->logo === null || !\is_file($this->logo)) {
			return null;
		}

		$svg = \file_get_contents($this->logo);

		return $svg !== false && \str_contains($svg, '<svg') ? Strings::trim($svg) : null;
	}
}
