<?php

declare(strict_types=1);

namespace Backoffice\Shell;

use Nette\Http\IRequest;
use Nette\Utils\Arrays;
use Nette\Utils\Strings;

/**
 * Prostředí, ve kterém administrace běží (dev / test / stage; produkce = null), pro štítek v hlavičce
 * a na přihlášení.
 *
 * V konfiguraci buď natvrdo (`environment: test`), nebo podle hostu za běhu — jeden build pak
 * běží na všech prostředích a štítek se nemůže splést:
 *
 * ```neon
 * environment:
 *     test.pse.cz: test # host přesně, nebo jeho poddoména
 *     stage.pse.cz: stage
 *     liquiddesign.work: dev
 *     localhost: dev
 * ```
 *
 * Host, který žádnému vzoru neodpovídá, je produkce (bez štítku).
 */
final class Environment
{
	public const NAMES = ['dev', 'test', 'stage'];

	private const LABELS = [
		'dev' => 'DEV',
		'test' => 'TEST',
		'stage' => 'STAGE',
	];

	private bool $resolved = false;

	private ?string $name = null;

	/**
	 * @param string|array<string, string>|null $config jméno prostředí, nebo vzor hostu → jméno
	 */
	public function __construct(
		private readonly string|array|null $config = null,
		private readonly ?IRequest $request = null,
	) {
	}

	public function name(): ?string
	{
		if (!$this->resolved) {
			$this->name = $this->resolve();
			$this->resolved = true;
		}

		return $this->name;
	}

	public function label(): ?string
	{
		$name = $this->name();

		return $name !== null ? self::LABELS[$name] : null;
	}

	/**
	 * Host aktuálního požadavku (bez portu), nebo null mimo HTTP.
	 */
	public function host(): ?string
	{
		$host = $this->request?->getUrl()->getHost();

		return $host !== null && $host !== '' ? Strings::lower($host) : null;
	}

	private function resolve(): ?string
	{
		if (!\is_array($this->config)) {
			return Arrays::contains(self::NAMES, $this->config) ? $this->config : null;
		}

		$host = $this->host();

		if ($host === null) {
			return null;
		}

		foreach ($this->config as $pattern => $name) {
			$pattern = Strings::lower(\ltrim((string) $pattern, '.'));

			if (!Arrays::contains(self::NAMES, $name) || $pattern === '') {
				continue;
			}

			if ($host === $pattern || \str_ends_with($host, '.' . $pattern)) {
				return $name;
			}
		}

		return null;
	}
}
