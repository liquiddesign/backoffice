<?php

declare(strict_types=1);

namespace Backoffice\Shell;

use Nette\Utils\Html;

/**
 * Malé vlajky jazyků pro štítky jazykových polí (CS, EN). Jazyk bez vlajky dostane jen zkratku.
 */
final class Flags
{
	private const SVG = [
		'cs' => '<svg width="18" height="12" viewBox="0 0 30 20" aria-hidden="true" focusable="false">'
			. '<rect width="30" height="10" fill="#fff"/><rect y="10" width="30" height="10" fill="#d7141a"/>'
			. '<path d="M0 0 15 10 0 20Z" fill="#11457e"/><rect x=".5" y=".5" width="29" height="19" fill="none" stroke="rgba(0,0,0,.18)"/></svg>',
		'en' => '<svg width="18" height="12" viewBox="0 0 60 40" aria-hidden="true" focusable="false"><rect width="60" height="40" fill="#012169"/>'
			. '<path d="M0 0 60 40M60 0 0 40" stroke="#fff" stroke-width="8"/><path d="M0 0 60 40M60 0 0 40" stroke="#c8102e" stroke-width="3"/>'
			. '<path d="M30 0v40M0 20h60" stroke="#fff" stroke-width="12"/><path d="M30 0v40M0 20h60" stroke="#c8102e" stroke-width="7"/></svg>',
	];

	public static function get(string $mutation): ?Html
	{
		$svg = self::SVG[$mutation] ?? null;

		return $svg !== null ? Html::fromHtml($svg) : null;
	}
}
