<?php
declare(strict_types = 1);

namespace Spaze\SubresourceIntegrity;

use Spaze\SubresourceIntegrity\Exceptions\CannotGetFilePathForRemoteResourceException;
use Spaze\SubresourceIntegrity\Exceptions\HashFileException;
use Spaze\SubresourceIntegrity\Exceptions\InvalidResourceAliasException;
use Spaze\SubresourceIntegrity\Exceptions\NoHashingAlgoException;
use Spaze\SubresourceIntegrity\Resource\FileResource;
use Spaze\SubresourceIntegrity\Resource\StringResource;

class SriConfig
{

	/** @internal separator between multiple resources */
	public const string BUILD_SEPARATOR = '+';

	/** @var array<string, string|array{url: string, hash: string|array<int, string>}> */
	private array $resources = [];

	/**
	 * URL prefix for local files, will be used in templates, trailing slash removed
	 */
	private string $localUrlPrefix = '';

	/**
	 * Filesystem path prefix where the local files are located, trailing slash removed
	 */
	private string $localPathPrefix = '';

	/**
	 * Path prefix where files will be created, relative to the other prefixes, both leading and trailing slashes removed
	 */
	private string $localBuildPrefix = '';

	private LocalMode $localMode = LocalMode::Direct;

	/** @var non-empty-list<HashingAlgo> */
	private array $hashingAlgos = [HashingAlgo::Sha384];

	/** @var array<string, array<string, LocalFile>> */
	private array $localResources = [];


	public function __construct(
		private FileBuilder $fileBuilder,
	) {
	}


	/**
	 * @param array<string, string|array{url: string, hash: string|array<int, string>}> $resources
	 */
	public function setResources(array $resources): void
	{
		$this->resources = $resources;
	}


	public function setLocalUrlPrefix(string $prefix): void
	{
		$this->localUrlPrefix = rtrim($prefix, '/');
	}


	public function getLocalUrlPrefix(): string
	{
		return $this->localUrlPrefix;
	}


	public function setLocalPathPrefix(string $prefix): void
	{
		$this->localPathPrefix = rtrim($prefix, '/');
	}


	public function getLocalPathPrefix(): string
	{
		return $this->localPathPrefix;
	}


	public function setLocalBuildPrefix(string $prefix): void
	{
		$this->localBuildPrefix = trim($prefix, '/');
	}


	public function getLocalBuildPrefix(): string
	{
		return $this->localBuildPrefix;
	}


	public function setLocalMode(LocalMode|string $localMode): void
	{
		$this->localMode = is_string($localMode) ? LocalMode::from($localMode) : $localMode;
	}


	/**
	 * Set one or more hashing algorithms.
	 *
	 * @param array<int, HashingAlgo|string> $algos
	 * @throws NoHashingAlgoException
	 */
	public function setHashingAlgos(array $algos): void
	{
		$hashingAlgos = array_values(array_map(
			fn(HashingAlgo|string $algo) => is_string($algo) ? HashingAlgo::from($algo) : $algo,
			$algos,
		));
		if ($hashingAlgos === []) {
			throw new NoHashingAlgoException();
		}
		$this->hashingAlgos = $hashingAlgos;
	}


	/**
	 * @param string|array<int, string> $resource An alias, or a list of aliases
	 * @throws InvalidResourceAliasException
	 */
	public function getUrl(string|array $resource, ?HtmlElement $targetHtmlElement = null): string
	{
		$resources = $this->getResources($resource);
		$remoteResource = $this->getRemoteResource($resources);
		if ($remoteResource !== null) {
			return $remoteResource['url'];
		}
		return sprintf('%s/%s', $this->localUrlPrefix, $this->localFile($resources, $targetHtmlElement)->getUrl());
	}


	/**
	 * @param string|array<int, string> $resource An alias, or a list of aliases
	 * @throws InvalidResourceAliasException
	 * @throws HashFileException
	 */
	public function getHash(string|array $resource, ?HtmlElement $targetHtmlElement = null): string
	{
		$resources = $this->getResources($resource);
		$remoteResource = $this->getRemoteResource($resources);
		if ($remoteResource !== null) {
			return is_array($remoteResource['hash']) ? implode(' ', $remoteResource['hash']) : $remoteResource['hash'];
		}
		$filename = $this->localFile($resources, $targetHtmlElement)->getFilename();
		$fileHashes = [];
		foreach ($this->hashingAlgos as $algo) {
			$hash = hash_file($algo->value, $filename, true);
			if ($hash === false) {
				throw new HashFileException($algo, $filename);
			}
			$fileHashes[] = $algo->value . '-' . base64_encode($hash);
		}
		return implode(' ', $fileHashes);
	}


	/**
	 * The tags always pass a list, even for a single resource.
	 *
	 * @param string|array<int, string> $resources
	 * @return non-empty-list<string>
	 * @throws InvalidResourceAliasException
	 */
	private function getResources(string|array $resources): array
	{
		$resources = is_string($resources) ? [$resources] : array_values($resources);
		if ($resources === []) {
			throw new InvalidResourceAliasException('No resources given');
		}
		return $resources;
	}


	/**
	 * @param non-empty-list<string> $resources
	 * @return array{url: string, hash: string|array<int, string>}|null
	 * @throws InvalidResourceAliasException
	 */
	private function getRemoteResource(array $resources): ?array
	{
		foreach ($resources as $resource) {
			$value = $this->resources[$resource] ?? null;
			if (is_array($value)) {
				if (count($resources) > 1) {
					throw new InvalidResourceAliasException("Remote resource '{$resource}' can't be combined with other resources");
				}
				return $value;
			}
		}
		return null;
	}


	/**
	 * @param non-empty-list<string> $resources
	 * @throws InvalidResourceAliasException
	 * @throws CannotGetFilePathForRemoteResourceException
	 */
	private function localFile(array $resources, ?HtmlElement $targetHtmlElement = null): LocalFile
	{
		$resourceKey = implode(self::BUILD_SEPARATOR, $resources);
		if (empty($this->localResources[$this->localMode->value][$resourceKey])) {
			switch ($this->localMode) {
				case LocalMode::Direct:
					if (count($resources) > 1) {
						throw new InvalidResourceAliasException('Resources can be combined only in build mode');
					}
					$localFile = new LocalFile($this->getFilePath($resources[0]), $this->getFileResource($resources[0])->getFilename());
					break;
				case LocalMode::Build:
					$buildResources = [];
					foreach ($resources as $value) {
						if (!isset($this->resources[$value])) {
							$buildResources[] = new StringResource($value);
						} else {
							$buildResources[] = $this->getFileResource($value);
						}
					}
					$localFile = $this->fileBuilder->build($buildResources, $this->localPathPrefix, $this->localBuildPrefix, $targetHtmlElement);
					break;
			}
			$this->localResources[$this->localMode->value][$resourceKey] = $localFile;
		}
		return $this->localResources[$this->localMode->value][$resourceKey];
	}


	/**
	 * @throws CannotGetFilePathForRemoteResourceException
	 */
	private function getFilePath(string $resource): string
	{
		if (is_array($this->resources[$resource])) {
			throw new CannotGetFilePathForRemoteResourceException($resource);
		}
		return ltrim($this->resources[$resource], '/');
	}


	/**
	 * @throws CannotGetFilePathForRemoteResourceException
	 */
	public function getFileResource(string $resource): FileResource
	{
		$path = $this->getFilePath($resource);
		return new FileResource($this->localPathPrefix === '' ? $path : "{$this->localPathPrefix}/{$path}");
	}

}
