<?php
/** @noinspection PhpUnhandledExceptionInspection */
/** @noinspection SpellCheckingInspection Many Base64 strings in here */
declare(strict_types = 1);

namespace Spaze\tests\Bridges\Nette;

use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Bridges\ApplicationDI\LatteExtension;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Nette\DI\InvalidConfigurationException;
use Spaze\SubresourceIntegrity\Bridges\Nette\Extension;
use Spaze\SubresourceIntegrity\SriConfig;
use Tester\Assert;
use Tester\Environment;
use Tester\Helpers;
use Tester\TestCase;

require __DIR__ . '/../../bootstrap.php';

/** @testCase */
class ExtensionTest extends TestCase
{

	private string $tempDir;


	public function setUp(): void
	{
		$this->tempDir = __DIR__ . '/../../../temp/tests/' . getenv(Environment::VariableThread);
		Helpers::purge($this->tempDir);
	}


	public function testResources(): void
	{
		$latte = $this->createLatte($this->createContainer());
		Assert::same(
			'<script src="/assets/foo.js" integrity="sha384-a7C/tKiJvZ9vnbfkuQL8yySB6ytEA+fXmUyO+YjOHmzk9Drl6DOZwoFwcqI1ciNN" crossorigin="anonymous"></script>',
			$latte->renderToString('{script foo}'),
		);
		Assert::same(
			'<script src="https://example.com/remote.js" integrity="sha384-remote sha512-remote" crossorigin="anonymous"></script>',
			$latte->renderToString('{script remote}'),
		);
	}


	public function testHashingAlgos(): void
	{
		$sriConfig = $this->createContainer()->getByType(SriConfig::class);
		Assert::same('sha384-a7C/tKiJvZ9vnbfkuQL8yySB6ytEA+fXmUyO+YjOHmzk9Drl6DOZwoFwcqI1ciNN', $sriConfig->getHash('foo'));
		$sriConfig = $this->createContainer(['hashingAlgos' => ['sha256']])->getByType(SriConfig::class);
		Assert::same('sha256-Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw=', $sriConfig->getHash('foo'));
		Assert::exception(function (): void {
			$this->createContainer(['hashingAlgos' => []]);
		}, InvalidConfigurationException::class, "The length of item 'sri%a%hashingAlgos' expects to be in range 1.., 0 items given.");
	}


	public function testInvalidRemoteResource(): void
	{
		Assert::exception(function (): void {
			$this->createContainer(['resources' => ['remote' => ['url' => 'https://example.com/remote.js']]]);
		}, InvalidConfigurationException::class, "The mandatory item 'sri%a%resources%a%remote%a%hash' is missing.");
	}


	public function testMissingLocalPrefix(): void
	{
		Assert::exception(function (): void {
			$this->createContainer(['localPrefix' => ['url' => '/', 'path' => __DIR__ . '/../..']]);
		}, InvalidConfigurationException::class, "The mandatory item 'sri%a%localPrefix%a%build' is missing.");
	}


	public function testAutoRefresh(): void
	{
		$autoRefresh = fn(Container $container): bool => array_key_exists('modificationTimes', $container->getByType(SriConfig::class)->getCacheKey());
		Assert::false($autoRefresh($this->createContainer()));
		Assert::true($autoRefresh($this->createContainer(debugMode: true)));
		Assert::false($autoRefresh($this->createContainer(['autoRefresh' => false], debugMode: true)));
		Assert::true($autoRefresh($this->createContainer(['autoRefresh' => true])));
	}


	/**
	 * @param array<string, mixed> $config
	 */
	private function createContainer(array $config = [], bool $debugMode = false): Container
	{
		$config += [
			'resources' => [
				'foo' => 'assets/foo.js',
				'remote' => [
					'url' => 'https://example.com/remote.js',
					'hash' => ['sha384-remote', 'sha512-remote'],
				],
			],
			'localPrefix' => [
				'url' => '/',
				'path' => __DIR__ . '/../..',
				'build' => 'build',
			],
		];
		$loader = new ContainerLoader("{$this->tempDir}/di", true);
		$class = $loader->load(function (Compiler $compiler) use ($config, $debugMode): ?string {
			$compiler->addConfig(['parameters' => ['debugMode' => $debugMode]]);
			$compiler->addExtension('latte', new LatteExtension("{$this->tempDir}/latte", $debugMode));
			$compiler->addExtension('sri', new Extension());
			$compiler->addConfig(['sri' => $config]);
			return null;
		}, [$config, $debugMode]);
		return new $class();
	}


	private function createLatte(Container $container): Engine
	{
		$latte = $container->getByType(LatteFactory::class)->create();
		$latte->setLoader(new StringLoader());
		return $latte;
	}

}

(new ExtensionTest())->run();
