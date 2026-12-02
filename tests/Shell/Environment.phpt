<?php

declare(strict_types=1);

use Backoffice\Shell\Environment;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$request = static fn (string $url): Request => new Request(new UrlScript($url));

$hosts = [
	'test.pse.cz' => 'test',
	'stage.pse.cz' => 'stage',
	'.liquiddesign.work' => 'dev',
	'localhost' => 'dev',
	'nesmysl.cz' => 'produkce',
];

// Natvrdo
Assert::same('test', (new Environment('test'))->name());
Assert::same('TEST', (new Environment('test'))->label());
Assert::null((new Environment())->name());
Assert::null((new Environment())->label());
Assert::null((new Environment('produkce'))->name());

// Podle hostu
Assert::same('test', (new Environment($hosts, $request('https://test.pse.cz/administrace-pse')))->name());
Assert::same('stage', (new Environment($hosts, $request('https://STAGE.pse.cz/')))->name());
Assert::same('dev', (new Environment($hosts, $request('https://pse-admin.dev.liquiddesign.work/')))->name());
Assert::same('dev', (new Environment($hosts, $request('http://localhost:8080/')))->name());
Assert::same('DEV', (new Environment($hosts, $request('http://localhost/')))->label());

// Produkce: nic neodpovídá; podobný host ani neplatné jméno prostředí štítek nedají
Assert::null((new Environment($hosts, $request('https://www.pse.cz/')))->name());
Assert::null((new Environment($hosts, $request('https://faketest.pse.cz/')))->name());
Assert::null((new Environment($hosts, $request('https://nesmysl.cz/')))->name());
Assert::null((new Environment($hosts))->name());

Assert::same('pse-admin.dev.liquiddesign.work', (new Environment($hosts, $request('https://pse-admin.dev.liquiddesign.work:443/x')))->host());
