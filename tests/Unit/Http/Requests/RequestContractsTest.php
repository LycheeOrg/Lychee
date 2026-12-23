<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Http\Requests;

use Tests\AbstractTestCase;

/**
 * Feature 123 (ADR-123-01): request contracts declare get-only interface
 * properties, and requests expose them as `public protected(set)` properties
 * declared inline (or as get-only virtual hooks).
 */
class RequestContractsTest extends AbstractTestCase
{
	private const CONTRACTS_NAMESPACE = 'App\\Contracts\\Http\\Requests\\';
	private const REQUESTS_NAMESPACE = 'App\\Http\\Requests\\';

	/**
	 * Contracts that keep a method (Q-123-05): `HasVisitorIdTrait::visitorId()`
	 * is shared with controllers, so `HasVisitorId` still declares the method.
	 */
	private const METHOD_CONTRACTS = [
		'HasVisitorId',
	];

	/**
	 * Traits that carry behaviour beyond holding a value (spec N1).
	 * Every other trait in `app/Http/Requests/Traits/` was a property and its getter.
	 */
	private const BEHAVIOUR_TRAITS = [
		'HasBasketTrait.php',
		'HasChunkSequenceTrait.php',
		'HasHeldGrantsTrait.php',
		'HasImportRootTrait.php',
		'HasMapViewportTrait.php',
		'HasRegularAlbumHoldingPhotosTrait.php',
		'HasVisitorIdTrait.php',
		'ResolvesSizeVariantAssetTrait.php',
	];

	/**
	 * FR-123-01: every `Has*` contract declares at least one public get-only
	 * property and no method, except the contracts in {@see self::METHOD_CONTRACTS}.
	 */
	public function testContractsDeclarePropertiesOnly(): void
	{
		$violations = [];
		$exempted = [];
		foreach ($this->contracts() as $contract) {
			$reflection = new \ReflectionClass($contract);
			$short_name = $reflection->getShortName();
			if (in_array($short_name, self::METHOD_CONTRACTS, true)) {
				$exempted[] = $short_name;
				continue;
			}

			foreach ($reflection->getMethods() as $method) {
				$violations[] = $short_name . ' declares method ' . $method->getName() . '()';
			}

			$properties = $reflection->getProperties();
			if (count($properties) === 0) {
				$violations[] = $short_name . ' declares no property';
			}

			foreach ($properties as $property) {
				if (!$property->isPublic() || $property->hasHook(\PropertyHookType::Set)) {
					$violations[] = $short_name . '::$' . $property->getName() . ' is not a public get-only property';
				}
			}
		}

		self::assertSame([], $violations);
		// A stale exemption (contract renamed or removed) must not go unnoticed.
		self::assertSame(self::METHOD_CONTRACTS, $exempted);
	}

	/**
	 * FR-123-02 (S-123-01, S-123-02): every concrete request exposes each
	 * property of its contracts as public, and only the request hierarchy can
	 * write it: `protected(set)`, or a virtual property with only a get hook.
	 */
	public function testRequestsExposeContractPropertiesReadOnly(): void
	{
		$violations = [];
		$checked = 0;
		foreach ($this->requestClasses() as $request_class) {
			$reflection = new \ReflectionClass($request_class);
			if ($reflection->isAbstract()) {
				continue;
			}

			foreach ($reflection->getInterfaces() as $interface) {
				if (!str_starts_with($interface->getName(), self::CONTRACTS_NAMESPACE)) {
					continue;
				}

				foreach ($interface->getProperties() as $contract_property) {
					$checked++;
					$property = $reflection->getProperty($contract_property->getName());
					$label = $reflection->getShortName() . '::$' . $property->getName() . ' (' . $interface->getShortName() . ')';

					if (!$property->isPublic()) {
						$violations[] = $label . ' is not public';
						continue;
					}

					$is_read_only_virtual = $property->isVirtual() && !$property->hasHook(\PropertyHookType::Set);
					if (!$property->isProtectedSet() && !$is_read_only_virtual) {
						$violations[] = $label . ' is writable from outside the request';
					}
				}
			}
		}

		self::assertSame([], $violations);
		// Guards against a vacuous pass: before the contracts declare properties there is nothing to check.
		self::assertGreaterThan(0, $checked, 'No contract property found on any request.');
	}

	/**
	 * FR-123-12 (Q-123-04 A, S-123-12): a request exposes a plain value as a
	 * property, never through a method that only returns it, whether or not a
	 * contract declares the value.
	 */
	public function testRequestsDeclareNoTrivialGetter(): void
	{
		$violations = [];
		foreach ($this->requestClasses() as $request_class) {
			$reflection = new \ReflectionClass($request_class);
			foreach ($reflection->getMethods() as $method) {
				if ($method->getDeclaringClass()->getName() !== $request_class || $method->isStatic() || $method->getNumberOfParameters() > 0) {
					continue;
				}

				$lines = \Safe\file((string) $method->getFileName());
				$source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
				if (preg_match('/\{\s*return \$this->(\w+);\s*\}\s*$/', $source, $match) === 1) {
					$violations[] = $reflection->getShortName() . '::' . $method->getName() . '() returns $' . $match[1];
				}
			}
		}

		self::assertSame([], $violations);
	}

	/**
	 * FR-123-02 (Q-123-01 A): the pure-getter traits are gone; only the
	 * behaviour traits remain next to the `Authorize/` folder.
	 */
	public function testTraitsFolderHoldsOnlyBehaviourTraits(): void
	{
		$traits = array_map('basename', \Safe\glob(base_path('app/Http/Requests/Traits/*.php')));
		sort($traits);

		self::assertSame(self::BEHAVIOUR_TRAITS, $traits);
	}

	/**
	 * @return list<class-string>
	 */
	private function contracts(): array
	{
		$contracts = [];
		foreach (\Safe\glob(base_path('app/Contracts/Http/Requests/Has*.php')) as $file) {
			$contract = self::CONTRACTS_NAMESPACE . basename($file, '.php');
			self::assertTrue(interface_exists($contract), $contract . ' is not an interface');
			$contracts[] = $contract;
		}
		self::assertNotEmpty($contracts);

		return $contracts;
	}

	/**
	 * @return list<class-string>
	 */
	private function requestClasses(): array
	{
		$root = base_path('app/Http/Requests');
		$classes = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		/** @var \SplFileInfo $file */
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$relative = substr($file->getPathname(), strlen($root) + 1, -strlen('.php'));
			$class = self::REQUESTS_NAMESPACE . str_replace('/', '\\', $relative);
			if (class_exists($class)) {
				$classes[] = $class;
			}
		}
		self::assertNotEmpty($classes);

		return $classes;
	}
}
