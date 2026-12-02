<?php

declare(strict_types=1);

namespace Backoffice\Shell;

use Nette\Utils\Strings;

/**
 * Texty a znak přihlašovací stránky (`backoffice: signIn:`).
 *
 * ```neon
 * signIn:
 *     logo: %appDir%/Admin/templates/logo.svg # SVG s fill="currentColor"; na panelu je bílé
 *     headline: Administrace webu pse.cz
 *     text: Novinky, emise, stránky a dokumenty na jednom místě.
 *     footer: '© Burza cenných papírů Praha, a.s.'
 *     favicon: /public/images/favicon/favicon-32x32.png
 * ```
 */
final class SignInConfig
{
	public function __construct(
		public readonly ?string $logo = null,
		public readonly ?string $headline = null,
		public readonly ?string $text = null,
		public readonly ?string $footer = null,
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
