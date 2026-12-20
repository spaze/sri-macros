<?php
/** @noinspection PhpUnhandledExceptionInspection */
/** @noinspection SpellCheckingInspection Many Base64 strings in here */
declare(strict_types = 1);

namespace Spaze\tests\Bridges\Nette;

use Nette\Bridges\ApplicationDI\LatteExtension;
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


	/**
	 * @param array<string, mixed> $config
	 */
	private function createContainer(array $config = []): Container
	{
		$config += [
			'resources' => [
				'foo' => 'assets/foo.js',
			],
			'localPrefix' => [
				'url' => '/',
				'path' => __DIR__ . '/../..',
				'build' => 'build',
			],
		];
		$loader = new ContainerLoader("{$this->tempDir}/di", true);
		$class = $loader->load(function (Compiler $compiler) use ($config): ?string {
			$compiler->addExtension('latte', new LatteExtension("{$this->tempDir}/latte"));
			$compiler->addExtension('sri', new Extension());
			$compiler->addConfig(['sri' => $config]);
			return null;
		}, $config);
		return new $class();
	}

}

(new ExtensionTest())->run();
