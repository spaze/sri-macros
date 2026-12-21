<?php
/** @noinspection PhpUnnecessaryFullyQualifiedNameInspection */
/** @noinspection PhpUnhandledExceptionInspection */
/** @noinspection PhpDocMissingThrowsInspection */
/** @noinspection SpellCheckingInspection Many Base64 strings in here */
/** @noinspection PhpFullyQualifiedNameUsageInspection */
declare(strict_types = 1);

namespace Spaze\SubresourceIntegrity;

use Spaze\SubresourceIntegrity\Exceptions\CannotGetFilePathForRemoteResourceException;
use Spaze\SubresourceIntegrity\Exceptions\DirectoryNotWritableException;
use Spaze\SubresourceIntegrity\Exceptions\InvalidResourceAliasException;
use Spaze\SubresourceIntegrity\Exceptions\NoHashingAlgoException;
use Spaze\SubresourceIntegrity\Exceptions\UnknownExtensionException;
use Spaze\SubresourceIntegrity\Exceptions\UnknownResourceAliasException;
use Spaze\SubresourceIntegrity\Resource\StringResource;
use Tester\Assert;
use Tester\Environment;
use Tester\Helpers;
use Tester\TestCase;
use ValueError;

require __DIR__ . '/bootstrap.php';

/** @testCase */
class SriConfigTest extends TestCase
{

	private const string HASH_FOO = 'sha256-Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw=';
	private const string HASH_FOO_SHA384 = 'sha384-a7C/tKiJvZ9vnbfkuQL8yySB6ytEA+fXmUyO+YjOHmzk9Drl6DOZwoFwcqI1ciNN';

	private string $tempDir;
	private string $buildDir;
	private SriConfig $config;


	public function __construct()
	{
		$this->buildDir = '../temp/tests/' . getenv(Environment::VariableThread);
		$this->tempDir = __DIR__ . '/' . $this->buildDir;
		Helpers::purge($this->tempDir);
	}


	public function setUp(): void
	{
		$this->config = new SriConfig(new FileBuilder());
		$this->config->setLocalPathPrefix('.');
		$this->config->setLocalBuildPrefix($this->buildDir);
	}


	public function testGetUrl(): void
	{
		$this->config->setLocalUrlPrefix('/chuck/norris/');
		$this->config->setResources([
			'foo' => [
				'url' => 'https://bar',
				'hash' => 'CAFEBEEF',
			],
			'bar' => '/waldo/quux.js',
		]);

		Assert::same('https://bar', $this->config->getUrl('foo'));
		Assert::same('https://bar', $this->config->getUrl('foo', HtmlElement::Link));
		Assert::same('/chuck/norris/waldo/quux.js', $this->config->getUrl('bar'));
		Assert::same('/chuck/norris/waldo/quux.js', $this->config->getUrl('bar', HtmlElement::Script));
	}


	public function testGetFileResource(): void
	{
		$this->config->setLocalPathPrefix('/chuck/norris/');
		$this->config->setResources([
			'foo' => [
				'url' => 'https://nope',
				'hash' => 'CAFEC0DE',
			],
			'bar' => '/waldo/quux.js',
		]);
		Assert::exception(function (): void {
			$this->config->getFileResource('foo');
		}, CannotGetFilePathForRemoteResourceException::class, 'Cannot get file path for remote resource foo');
		$fileResource = $this->config->getFileResource('bar');
		Assert::same('/chuck/norris/waldo/quux.js', $fileResource->getFilename());
		Assert::same('js', $fileResource->getExtension());
		Assert::exception(function (): void {
			$this->config->getFileResource('waldo');
		}, UnknownResourceAliasException::class, "Unknown resource alias 'waldo', to add it as text, put it in quotes");
	}


	public function testGetFileResourceNoPathPrefix(): void
	{
		$this->config->setLocalPathPrefix('');
		$this->config->setResources(['bar' => '/waldo/quux.js']);
		Assert::same('waldo/quux.js', $this->config->getFileResource('bar')->getFilename());
	}


	public function testGetHash(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['foo' => '/assets/foo.js']);
		Assert::same(self::HASH_FOO, $this->config->getHash('foo'));
		Assert::same(self::HASH_FOO, $this->config->getHash('foo', HtmlElement::Link));
		Assert::same(self::HASH_FOO, $this->config->getHash(['foo']));
	}


	public function testGetUrlNoResources(): void
	{
		Assert::exception(function (): void {
			$this->config->getUrl([]);
		}, InvalidResourceAliasException::class, 'No resources given');
	}


	public function testGetHashUnknownAlias(): void
	{
		$this->config->setResources(['foo' => '/assets/foo.js']);
		Assert::exception(function (): void {
			$this->config->getHash('fo');
		}, UnknownResourceAliasException::class, "Unknown resource alias 'fo', to add it as text, put it in quotes");
		Assert::exception(function (): void {
			$this->config->getUrl(['foo', 'bar']);
		}, UnknownResourceAliasException::class, "Unknown resource alias 'bar', to add it as text, put it in quotes");
	}


	public function testGetHashDefaultAlgo(): void
	{
		$this->config->setResources(['foo' => '/assets/foo.js']);
		Assert::same(self::HASH_FOO_SHA384, $this->config->getHash('foo'));
	}


	public function testSetHashingAlgosEmpty(): void
	{
		Assert::exception(function (): void {
			$this->config->setHashingAlgos([]);
		}, NoHashingAlgoException::class, 'At least one hashing algorithm is needed');
	}


	public function testGetHashAbsolutePathPrefix(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setLocalPathPrefix(__DIR__);
		$this->config->setResources(['foo' => '/assets/foo.js']);
		Assert::same(self::HASH_FOO, $this->config->getHash('foo'));
	}


	public function testGetMultipleHashes(): void
	{
		$this->config->setHashingAlgos(['sha256', 'sha512']);
		$this->config->setLocalPathPrefix('foo/../assets');
		$this->config->setResources(['foo' => 'foo.js']);
		$hashes = [
			self::HASH_FOO,
			'sha512-Mz6AdmkKsEt6DFZ+hhfQVKEoZZISIT97SmgJEwKAupO+tWVfhgGnb59VxH3W49/Gf/WfQIiZXHsAHMafjAtqyg==',
		];
		Assert::same(implode(' ', $hashes), $this->config->getHash('foo'));
	}


	public function testGetRemoteUrl(): void
	{
		$this->config->setResources(['foo' => ['url' => 'pluto://goofy', 'hash' => 'GoofusDDawg']]);
		Assert::same('pluto://goofy', $this->config->getUrl('foo'));
		Assert::same('pluto://goofy', $this->config->getUrl('foo', HtmlElement::Link));
	}


	public function testGetRemoteUrlPlusInAlias(): void
	{
		$this->config->setResources(['foo+bar' => ['url' => 'pluto://goofy', 'hash' => 'GoofusDDawg']]);
		Assert::same('pluto://goofy', $this->config->getUrl('foo+bar'));
	}


	public function testGetRemoteHash(): void
	{
		$this->config->setResources([
			'foo' => [
				'url' => 'pluto://goofy',
				'hash' => 'sha123-pluto',
			],
		]);
		Assert::same('pluto://goofy', $this->config->getUrl('foo'));
		Assert::same('pluto://goofy', $this->config->getUrl('foo', HtmlElement::Link));
		Assert::same('sha123-pluto', $this->config->getHash('foo'));
		Assert::same('sha123-pluto', $this->config->getHash('foo', HtmlElement::Link));
	}


	public function testGetRemoteCombined(): void
	{
		$this->config->setResources([
			'foo' => [
				'url' => 'pluto://goofy',
				'hash' => 'sha123-pluto',
			],
			'bar' => '/assets/foo.js',
		]);
		foreach (LocalMode::cases() as $localMode) {
			$this->config->setLocalMode($localMode);
			Assert::exception(function (): void {
				$this->config->getHash(['bar', 'foo']);
			}, InvalidResourceAliasException::class, "Remote resource 'foo' can't be combined with other resources");
			Assert::exception(function (): void {
				$this->config->getUrl(['foo', 'bar']);
			}, InvalidResourceAliasException::class, "Remote resource 'foo' can't be combined with other resources");
			Assert::exception(function (): void {
				$this->config->getUrl(['foo', new StringResource('bar')]);
			}, InvalidResourceAliasException::class, "Remote resource 'foo' can't be combined with other resources");
		}
	}


	public function testGetMultipleRemoteHashes(): void
	{
		$this->config->setResources([
			'foo' => [
				'url' => 'pluto://goofy',
				'hash' => [
					'sha123-pluto',
					'sha246-goofy',
				],
			],
		]);
		Assert::same('pluto://goofy', $this->config->getUrl('foo'));
		Assert::same('sha123-pluto sha246-goofy', $this->config->getHash('foo'));
	}


	public function testBuildLocalMode(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['foo' => '/assets/foo.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same(self::HASH_FOO, $this->config->getHash('foo'));
		Assert::true(file_exists($this->tempDir . '/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.js'));
		Assert::same(self::HASH_FOO, $this->config->getHash('foo', HtmlElement::Link));
		Assert::false(file_exists($this->tempDir . '/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.ignoredExt'));
	}


	public function testBuildLocalModeExtension(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['foo' => '/assets/foo.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same(self::HASH_FOO, $this->config->getHash('foo', HtmlElement::Link));
		Assert::true(file_exists($this->tempDir . '/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.css'));
		Assert::same(self::HASH_FOO, $this->config->getHash('foo', HtmlElement::Script));
		Assert::false(file_exists($this->tempDir . '/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.ignoredExt'));
	}


	public function testBuildLocalModeNonExistingDir(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setLocalPathPrefix('.');
		$this->config->setLocalBuildPrefix("{$this->buildDir}/does/not/exist");
		$this->config->setResources(['foo' => '/assets/foo.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::exception(function () {
			Assert::same(self::HASH_FOO, $this->config->getHash('foo'));
		}, DirectoryNotWritableException::class);
	}


	public function testDirectLocalModeCombined(): void
	{
		$this->config->setResources(['foo' => '/assets/foo.js', 'bar' => '/assets/bar.js']);
		$this->config->setLocalMode(LocalMode::Direct);
		Assert::exception(function (): void {
			$this->config->getHash(['foo', 'bar']);
		}, InvalidResourceAliasException::class, 'Resources can be combined only in build mode');
		Assert::exception(function (): void {
			$this->config->getHash([new StringResource('foo')]);
		}, InvalidResourceAliasException::class, 'Text can be used only in build mode');
	}


	public function testBuildLocalModePlusSign(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['foo' => '/assets/foo.js', 'bar+baz' => '/assets/barPlusBaz.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same('sha256-xRrPznZA5BzHOh1F2C6Uxy6fqFkD0Vo0Y8ubg1TgpSY=', $this->config->getHash(['foo', new StringResource('baz'), 'bar+baz']));
		Assert::true(file_exists($this->tempDir . '/xRrPznZA5BzHOh1F2C6Uxy6fqFkD0Vo0Y8ubg1TgpSY.js'));
	}


	public function testBuildLocalModeStringResourceOnly(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::exception(function () {
			$this->config->getHash([new StringResource('foobar')]);
		}, UnknownExtensionException::class);
		Assert::same('sha256-w6uP8Tcg6K2QR905Rms8iXTlksL6OD1KOWBxTK7wxPI=', $this->config->getHash([new StringResource('foobar')], HtmlElement::Script));
		Assert::same('sha256-w6uP8Tcg6K2QR905Rms8iXTlksL6OD1KOWBxTK7wxPI=', $this->config->getHash([new StringResource('foo'), new StringResource('bar')], HtmlElement::Link));
		Assert::same("/{$this->buildDir}/w6uP8Tcg6K2QR905Rms8iXTlksL6OD1KOWBxTK7wxPI.js", $this->config->getUrl([new StringResource('foobar')], HtmlElement::Script));
		Assert::same("/{$this->buildDir}/w6uP8Tcg6K2QR905Rms8iXTlksL6OD1KOWBxTK7wxPI.css", $this->config->getUrl([new StringResource('foo'), new StringResource('bar')], HtmlElement::Link));
	}


	public function testBuildLocalModeSameResourcesDifferentElements(): void
	{
		$this->config->setResources(['foo' => '/assets/foo.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same("/{$this->buildDir}/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.js", $this->config->getUrl('foo', HtmlElement::Script));
		Assert::same("/{$this->buildDir}/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.css", $this->config->getUrl('foo', HtmlElement::Link));
	}


	public function testBuildLocalModeExtensionFromLastFile(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['foo' => '/assets/foo.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same("/{$this->buildDir}/5tHv4fItqqvHIPO0BMvfos1xgP1JS-m7Hp_k3fxXbBU.js", $this->config->getUrl(['foo', new StringResource('baz')]));
	}


	public function testBuildLocalModeEmptyFile(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['empty' => '/assets/empty.js']);
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same('sha256-47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=', $this->config->getHash('empty'));
	}


	public function testBuildLocalModeNoBuildPrefix(): void
	{
		$this->config->setHashingAlgos(['sha256']);
		$this->config->setResources(['foo' => '../../../tests/assets/foo.js']);
		$this->config->setLocalPathPrefix($this->tempDir);
		$this->config->setLocalBuildPrefix('/');
		$this->config->setLocalUrlPrefix('https://example.com/');
		$this->config->setLocalMode(LocalMode::Build);
		Assert::same('https://example.com/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.js', $this->config->getUrl('foo', HtmlElement::Script));
		Assert::true(file_exists($this->tempDir . '/Fwa1wY5DWAQbRjmV78MPj3IXZvqw4BjVDYWXi0bfATw.js'));
	}


	public function testGetCacheKey(): void
	{
		$this->config->setResources([
			'foo' => '/assets/foo.js',
			'missing' => '/assets/missing.js',
			'remote' => ['url' => 'pluto://goofy', 'hash' => 'sha123-pluto'],
		]);
		$key = $this->config->getCacheKey();
		Assert::hasNotKey('modificationTimes', $key);

		$this->config->setLocalMode(LocalMode::Build);
		Assert::notSame($key, $this->config->getCacheKey());
		$key = $this->config->getCacheKey();
		$this->config->setHashingAlgos(['sha512']);
		Assert::notSame($key, $this->config->getCacheKey());
		$key = $this->config->getCacheKey();
		$this->config->setResources(['foo' => '/assets/bar.js']);
		Assert::notSame($key, $this->config->getCacheKey());

		$this->config->setResources([
			'foo' => '/assets/foo.js',
			'missing' => '/assets/missing.js',
			'remote' => ['url' => 'pluto://goofy', 'hash' => 'sha123-pluto'],
		]);
		$this->config->setAutoRefresh(true);
		$key = $this->config->getCacheKey();
		Assert::same(['foo' => filemtime(__DIR__ . '/assets/foo.js'), 'missing' => null], $key['modificationTimes']);
	}


	public function testSetLocalMode(): void
	{
		Assert::noError(function (): void {
			$this->config->setLocalMode(LocalMode::Build);
			$this->config->setLocalMode(LocalMode::Direct);
			$this->config->setLocalMode('build');
			$this->config->setLocalMode('direct');
		});
	}


	public function testSetLocalModeInvalid(): void
	{
		Assert::throws(
			function (): void {
				$this->config->setLocalMode('foo');
			},
			ValueError::class,
			'"foo" is not a valid backing value for enum Spaze\SubresourceIntegrity\LocalMode',
		);
	}


	public function testGetSetLocalPrefixes(): void
	{
		Assert::same('.', $this->config->getLocalPathPrefix());
		Assert::same($this->buildDir, $this->config->getLocalBuildPrefix());
		$this->config->setLocalUrlPrefix('https://example.com/foo/');
		Assert::same('https://example.com/foo', $this->config->getLocalUrlPrefix());
		$this->config->setLocalUrlPrefix('https://example.com/foo');
		Assert::same('https://example.com/foo', $this->config->getLocalUrlPrefix());
		$this->config->setLocalUrlPrefix('//example.com/foo/');
		Assert::same('//example.com/foo', $this->config->getLocalUrlPrefix());
		$this->config->setLocalPathPrefix('/what/ever/');
		Assert::same('/what/ever', $this->config->getLocalPathPrefix());
		$this->config->setLocalPathPrefix('what/ever');
		Assert::same('what/ever', $this->config->getLocalPathPrefix());
		$this->config->setLocalBuildPrefix('/lala/land/');
		Assert::same('lala/land', $this->config->getLocalBuildPrefix());
		$this->config->setLocalBuildPrefix('lala/land/');
		Assert::same('lala/land', $this->config->getLocalBuildPrefix());
	}

}

(new SriConfigTest())->run();
