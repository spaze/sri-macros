<?php
/** @noinspection PhpUnhandledExceptionInspection */
/** @noinspection SpellCheckingInspection Many Base64 strings in here */
declare(strict_types = 1);

namespace Spaze\tests\Bridges\Latte;

use Latte\CompileException;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Spaze\SubresourceIntegrity\Bridges\Latte\LatteExtension;
use Spaze\SubresourceIntegrity\Bridges\Latte\Nodes\SriNodeFactory;
use Spaze\SubresourceIntegrity\FileBuilder;
use Spaze\SubresourceIntegrity\LocalMode;
use Spaze\SubresourceIntegrity\SriConfig;
use Tester\Assert;
use Tester\DomQuery;
use Tester\Environment;
use Tester\Helpers;
use Tester\TestCase;

require __DIR__ . '/../../bootstrap.php';

/** @testCase */
class LatteExtensionTest extends TestCase
{

	private const string HASH_FOO_SHA384 = 'sha384-a7C/tKiJvZ9vnbfkuQL8yySB6ytEA+fXmUyO+YjOHmzk9Drl6DOZwoFwcqI1ciNN';

	private string $localPrefixDir = __DIR__ . '/../../../temp';
	private string $buildDir;
	private string $tempDir;
	private SriConfig $config;


	public function setUp(): void
	{
		$testsDir = 'tests';
		$this->buildDir = "{$testsDir}/" . getenv(Environment::VariableThread);
		$this->tempDir = "$this->localPrefixDir/{$this->buildDir}";
		Helpers::purge($this->tempDir);
		$this->config = $this->createConfig();
	}


	private function createConfig(): SriConfig
	{
		$assetsDir = '../tests/assets';
		$config = new SriConfig(new FileBuilder());
		$config->setLocalMode(LocalMode::Build);
		$config->setResources([
			'foo' => "{$assetsDir}/foo.js",
			'bar' => "{$assetsDir}/bar.js",
			'bar + baz' => "{$assetsDir}/barPlusBaz.js",
			'remote' => [
				'url' => 'https://example.com/remote.js',
				'hash' => ['sha384-remote', 'sha512-remote'],
			],
		]);
		$config->setLocalPathPrefix($this->localPrefixDir);
		$config->setLocalBuildPrefix($this->buildDir);
		return $config;
	}


	public function testExtension(): void
	{
		$this->config->setHashingAlgos(['sha256', 'sha384']);
		$engine = new Engine();
		$engine->setTempDirectory($this->tempDir);
		$engine->addExtension(new LatteExtension(new SriNodeFactory($this->config), $this->config));
		$domQuery = DomQuery::fromHtml($engine->renderToString(__DIR__ . '/template.latte'));

		$expectedFooHash = 'sha256-Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw= sha384-a7C/tKiJvZ9vnbfkuQL8yySB6ytEA+fXmUyO+YjOHmzk9Drl6DOZwoFwcqI1ciNN';
		$expectedBarHash = 'sha256-5inLrhrLKWwTh5XzgUmj78DriU4EHy3FiIZMgQO8WEM= sha384-J1hhHBD3aRAn2utMGavM/iAdZ/eWsV/kCzO/SB93/ZiRLqN8Qju+LVa7fwmR79NZ';
		$expectedFooPlusBarHash = 'sha256-Ih5GS88mg709j4LejYE+JfTLrw1p5wGcZIQppToB5/w= sha384-gQLDPOROfXXWmE0ES2guWRLXYC3NNYTijUj/sayJUyYBu1dOhQAmV5KHfFgRRHq8';
		$expectedFooPlusBarStringHash = 'sha256-BYC37kOqZK0x5tOcEzlNcYvCz27fpxNjn1cCjhgJoIw= sha384-hWnwC2svw1G8NHQj38MNY6MN7pqi0BwV5HlLAiSjKCnwFoN46VYtu1EQR8jmaFm2';
		$expectedFooPlusBarStringNoSpacesHash = 'sha256-oxR67SovJkA+xME0zfqFC113bWnR7d+Dlc4bkD2dHHo= sha384-Lry8CuAzUkuVoc+msOkdlY/Yh0zOwk+u+8O9RFUcjrHuHySezMzy2JjgTb0KhB7l';
		$expectedFooPlusStringPlusBarHash = 'sha256-tliQaX/Jzn9phl61UIbyeB9+uk+7tYIxe9vkPW7ou7k= sha384-a/3u1+3mk9SxJy6pSFvMXTsAwIkYoKMK9S05Nxn0yvuzF09mTola03kA3y1ymLCz';
		$expectedBarPlusStringHash = 'sha256-vlwQQ1h7l3jhTXyQnyd2pfxXoVcS+eqdZ1D07P8aiGc= sha384-BJ5jj1klAHHCBkZW4CZEclwJdWLQ6xVqqmtM6nx2xZkbDpwKWCiXWiPp1MzM0RUE';
		$expectedBarPlusBazStringNoSpacesHash = 'sha256-nFDUWLwvlfJcGESnE62WU7B5wbrjZyZpfmsIBDkuj18= sha384-TXjdd8DgQGia+h4/yHm26L/q7mBjJE7J2J/cyLhhsBq63qePnrMjE7hwAzqqDf0l';
		$expectedBarPlusBazWithSpacesHash = 'sha256-T28q4m7IfWZ8UrAAl8hT3bs+DKPBsaNCwsSkkPo+W9c= sha384-Azyjiz7SE2KzCLhilcoWDRKtLMUoq6VPQoQqFhCMkqQ1MwMbyKcQvDo4dak61JYB';
		$expectedFooFilename = 'Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.js';
		$expectedBarFilename = '5inLrhrLKWwTh5XzgUmj78DriU4EHy3FiIZMgQO8WEM.js';
		$expectedFooPlusBarFilename = 'Ih5GS88mg709j4LejYE-JfTLrw1p5wGcZIQppToB5_w.js';
		$expectedFooPlusStringFilename = '5tHv4fItqqvHIPO0BMvfos1xgP1JS-m7Hp_k3fxXbBU.js';

		$scripts = $domQuery->find('script');
		$this->assertFile($scripts[0], 'src', 'FOO', $expectedFooHash);
		$this->assertFile($scripts[1], 'src', 'BAR', $expectedBarHash);
		$this->assertFile($scripts[2], 'src', "FOO\nBAR", $expectedFooPlusBarHash);
		$this->assertFile($scripts[3], 'src', "FOO\nBAR", $expectedFooPlusBarHash);
		$this->assertFile($scripts[4], 'src', "foo + bar", $expectedFooPlusBarStringHash);
		$this->assertFile($scripts[5], 'src', 'foo+bar', $expectedFooPlusBarStringNoSpacesHash);
		$this->assertFile($scripts[6], 'src', "FOO\nwaldo + fred+baz BAR", $expectedFooPlusStringPlusBarHash);
		$this->assertFile($scripts[7], 'src', "BAR\nbaz", $expectedBarPlusStringHash);
		$this->assertFile($scripts[8], 'src', 'bar+baz', $expectedBarPlusBazStringNoSpacesHash);
		$this->assertFile($scripts[9], 'src', "BAR\nbaz", $expectedBarPlusStringHash);
		$this->assertFile($scripts[10], 'src', 'BAR+BAZ', $expectedBarPlusBazWithSpacesHash);

		$styles = $domQuery->find('link[rel=stylesheet]');
		$this->assertFile($styles[0], 'href', 'FOO', $expectedFooHash);
		$this->assertFile($styles[1], 'href', 'BAR', $expectedBarHash);

		$urls = $domQuery->find('i[class=url]');
		Assert::same($expectedFooFilename, basename((string)$urls[0]));
		Assert::same($expectedBarFilename, basename((string)$urls[1]));
		Assert::same($expectedFooPlusBarFilename, basename((string)$urls[2]));
		Assert::same($expectedFooPlusStringFilename, basename((string)$urls[3]));

		$hashes = $domQuery->find('i[class=hash]');
		Assert::same($expectedFooHash, (string)$hashes[0]);
		Assert::same($expectedBarHash, (string)$hashes[1]);
		Assert::same($expectedFooPlusBarHash, (string)$hashes[2]);
	}


	public function testDefaultHashingAlgo(): void
	{
		Assert::same(
			'<script src="/' . $this->buildDir . '/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.js" integrity="' . self::HASH_FOO_SHA384 . '" crossorigin="anonymous"></script>',
			$this->render('{script foo}'),
		);
	}


	public function testDirectMode(): void
	{
		$this->config->setLocalMode(LocalMode::Direct);
		$this->config->setLocalUrlPrefix('https://static.example.com/');
		Assert::same(
			'<script src="https://static.example.com/../tests/assets/foo.js" integrity="' . self::HASH_FOO_SHA384 . '" crossorigin="anonymous"></script>',
			$this->render('{script foo}'),
		);
		Assert::same(
			'<link rel="stylesheet" href="https://static.example.com/../tests/assets/foo.js" integrity="' . self::HASH_FOO_SHA384 . '" crossorigin="anonymous">',
			$this->render('{stylesheet foo}'),
		);
		Assert::same(
			'https://static.example.com/../tests/assets/foo.js|' . self::HASH_FOO_SHA384,
			$this->render('{resourceUrl foo}|{resourceHash foo}'),
		);
		Assert::exception(function (): void {
			$this->render('{script foo + bar}');
		}, CompileException::class, '%a%Resources can be combined only in build mode%a%');
		Assert::exception(function (): void {
			$this->render("{script 'text'}");
		}, CompileException::class, '%a%Text can be used only in build mode%a%');
	}


	public function testRemoteResource(): void
	{
		foreach (LocalMode::cases() as $localMode) {
			$this->config->setLocalMode($localMode);
			Assert::same(
				'<script src="https://example.com/remote.js" integrity="sha384-remote sha512-remote" crossorigin="anonymous"></script>',
				$this->render('{script remote}'),
			);
			Assert::exception(function (): void {
				$this->render('{script foo + remote}');
			}, CompileException::class, "%a%Remote resource 'remote' can't be combined with other resources%a%");
		}
	}


	public function testUnknownAlias(): void
	{
		Assert::exception(function (): void {
			$this->render('{script fo}');
		}, CompileException::class, "Unknown resource alias 'fo' in {script}, to add it as text, put it in quotes%a%");
		Assert::exception(function (): void {
			$this->render("{script foo + 'text' + baz}");
		}, CompileException::class, "Unknown resource alias 'baz' in {script}, to add it as text, put it in quotes%a%");
	}


	public function testCrossorigin(): void
	{
		Assert::contains(' crossorigin="use-credentials">', $this->render('{script foo crossorigin => use-credentials}'));
		Assert::contains(' crossorigin="anonymous">', $this->render('{script foo crossorigin}'));
	}


	public function testAttributesSetByTag(): void
	{
		Assert::exception(function (): void {
			$this->render('{script foo src => bar.js}');
		}, CompileException::class, "Attributes src can't be set, the tag sets them itself%a%");
		Assert::exception(function (): void {
			$this->render('{stylesheet foo rel => preload, integrity => sha384-foo}');
		}, CompileException::class, "Attributes rel, integrity can't be set, the tag sets them itself%a%");
	}


	public function testFilters(): void
	{
		Assert::exception(function (): void {
			$this->render('{script foo|upper}');
		}, CompileException::class, 'Filters are not allowed in {script}%a%');
	}


	public function testInvalidAttributes(): void
	{
		Assert::exception(function (): void {
			$this->render('{script foo type => $type}');
		}, CompileException::class, 'Attribute names and values in {script} must be strings%a%');
	}


	public function testAutoRefresh(): void
	{
		$filename = "{$this->tempDir}/refresh.js";
		foreach ([false, true] as $autoRefresh) {
			file_put_contents($filename, 'FOO');
			touch($filename, 1_000_000);
			$hashes = [];
			foreach (['FOO', 'BAR'] as $content) {
				file_put_contents($filename, $content);
				touch($filename, $content === 'FOO' ? 1_000_000 : 2_000_000);
				clearstatcache();
				// A new config and engine for each request, like Nette does
				$this->config = $this->createConfig();
				$this->config->setResources(['refresh' => "{$this->buildDir}/refresh.js"]);
				$this->config->setAutoRefresh($autoRefresh);
				$hashes[] = $this->render('{resourceHash refresh}');
			}
			if ($autoRefresh) {
				Assert::notSame($hashes[0], $hashes[1]);
			} else {
				Assert::same($hashes[0], $hashes[1]);
			}
			Helpers::purge($this->tempDir);
		}
	}


	public function testNonce(): void
	{
		Assert::contains(' crossorigin="anonymous" nonce="n0nc3"></script>', $this->render('{script foo}', 'n0nc3'));
	}


	private function render(string $template, ?string $nonce = null): string
	{
		$engine = new Engine();
		$engine->setLoader(new StringLoader());
		$engine->setTempDirectory($this->tempDir);
		$engine->addExtension(new LatteExtension(new SriNodeFactory($this->config), $this->config));
		if ($nonce !== null) {
			$engine->addProvider('uiNonce', $nonce);
		}
		return $engine->renderToString($template);
	}


	private function assertFile(DomQuery $element, string $attribute, string $expectedFileContents, string $expectedHash): void
	{
		Assert::matchFile($this->localPrefixDir . $element[$attribute], $expectedFileContents);
		Assert::same($expectedHash, (string)$element['integrity']);
		Assert::hasKey('empty-attribute', iterator_to_array($element->attributes()));
		Assert::same('', (string)$element['empty-attribute']);
		Assert::same('value', (string)$element['attribute']);
	}

}

(new LatteExtensionTest())->run();
