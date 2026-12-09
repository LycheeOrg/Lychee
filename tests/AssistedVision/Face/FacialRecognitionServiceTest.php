<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\AssistedVision\Face;

use App\Exceptions\ExternalComponentFailedException;
use App\Exceptions\ExternalComponentMissingException;
use App\Services\Image\FacialRecognitionService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\AbstractTestCase;

class FacialRecognitionServiceTest extends AbstractTestCase
{
	private function makeService(string $url = 'http://ai-vision:8000', string $key = 'test-key'): FacialRecognitionService
	{
		Config::set('services.face_recognition.base_url', $url);
		Config::set('services.face_recognition.api_key', $key);

		return new FacialRecognitionService();
	}

	private function makeUnconfiguredService(): FacialRecognitionService
	{
		Config::set('services.face_recognition.base_url', '');
		Config::set('services.face_recognition.api_key', '');

		return new FacialRecognitionService();
	}

	// ── detectFaces ─────────────────────────────────────────────

	public function testDetectFacesPostsToService(): void
	{
		Http::fake([
			'ai-vision:8000/detect' => Http::response(['status' => 'ok'], 200),
		]);

		$service = $this->makeService();
		$response = $service->detectFaces('photo-123', 'uploads/original/photo.jpg');

		self::assertTrue($response->successful());
		Http::assertSent(fn ($request): bool => $request->url() === 'http://ai-vision:8000/detect' &&
			$request['photo_id'] === 'photo-123' &&
			$request['photo_path'] === 'uploads/original/photo.jpg' &&
			$request->hasHeader('X-API-Key', 'test-key'));
	}

	public function testDetectFacesThrowsWhenNotConfigured(): void
	{
		$service = $this->makeUnconfiguredService();

		$this->expectException(ExternalComponentMissingException::class);
		$service->detectFaces('photo-123', 'uploads/original/photo.jpg');
	}

	// ── deleteEmbeddings ────────────────────────────────────────

	public function testDeleteEmbeddingsSendsDeleteRequest(): void
	{
		Http::fake([
			'ai-vision:8000/embeddings' => Http::response(['deleted' => 2], 200),
		]);

		$service = $this->makeService();
		$response = $service->deleteEmbeddings(['face-1', 'face-2']);

		self::assertTrue($response->successful());
		Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' &&
			$request->url() === 'http://ai-vision:8000/embeddings' &&
			$request['face_ids'] === ['face-1', 'face-2'] &&
			$request->hasHeader('X-API-Key', 'test-key'));
	}

	public function testDeleteEmbeddingsThrowsWhenNotConfigured(): void
	{
		$service = $this->makeUnconfiguredService();

		$this->expectException(ExternalComponentMissingException::class);
		$service->deleteEmbeddings(['face-1']);
	}

	// ── checkHealth ─────────────────────────────────────────────

	public function testCheckHealthReturnsArrayOnSuccess(): void
	{
		Http::fake([
			'ai-vision:8000/health' => Http::response([
				'status' => 'ok',
				'model_loaded' => true,
				'embedding_count' => 42,
			], 200),
		]);

		$service = $this->makeService();
		$result = $service->checkHealth();

		self::assertIsArray($result);
		self::assertEquals('ok', $result['status']);
		self::assertTrue($result['model_loaded']);
		self::assertEquals(42, $result['embedding_count']);
	}

	public function testCheckHealthThrowsOnFailure(): void
	{
		Http::fake([
			'ai-vision:8000/health' => Http::response(null, 500),
		]);

		$service = $this->makeService();

		$this->expectException(ExternalComponentFailedException::class);
		$service->checkHealth();
	}

	public function testCheckHealthThrowsWhenNotConfigured(): void
	{
		$service = $this->makeUnconfiguredService();

		$this->expectException(ExternalComponentMissingException::class);
		$service->checkHealth();
	}

	public function testCheckHealthThrowsOnConnectionException(): void
	{
		Http::fake([
			'ai-vision:8000/health' => function (): never {
				throw new \Illuminate\Http\Client\ConnectionException('Connection refused');
			},
		]);

		$service = $this->makeService();

		$this->expectException(ExternalComponentFailedException::class);
		$service->checkHealth();
	}

	public function testCheckHealthThrowsOnInvalidFormat(): void
	{
		Http::fake([
			'ai-vision:8000/health' => Http::response(['unexpected' => 'data'], 200),
		]);

		$service = $this->makeService();

		$this->expectException(ExternalComponentFailedException::class);
		$service->checkHealth();
	}

	// ── getConfiguration ────────────────────────────────────────

	public function testGetConfigurationReturnsArrayOnSuccess(): void
	{
		Http::fake([
			'ai-vision:8000/config' => Http::response([
				'config' => ['model_name' => 'ArcFace', 'api_key' => '***'],
			], 200),
		]);

		$service = $this->makeService();
		$result = $service->getConfiguration();

		self::assertIsArray($result);
		self::assertEquals('ArcFace', $result['model_name']);
		self::assertEquals('***', $result['api_key']);
	}

	public function testGetConfigurationThrowsOnFailure(): void
	{
		Http::fake([
			'ai-vision:8000/config' => Http::response(null, 500),
		]);

		$service = $this->makeService();

		$this->expectException(ExternalComponentFailedException::class);
		$service->getConfiguration();
	}

	public function testGetConfigurationThrowsWhenNotConfigured(): void
	{
		$service = $this->makeUnconfiguredService();

		$this->expectException(ExternalComponentMissingException::class);
		$service->getConfiguration();
	}

	public function testGetConfigurationThrowsOnInvalidPayload(): void
	{
		Http::fake([
			'ai-vision:8000/config' => Http::response(['unexpected' => 'data'], 200),
		]);

		$service = $this->makeService();

		$this->expectException(ExternalComponentFailedException::class);
		$service->getConfiguration();
	}

	public function testGetConfigurationThrowsOnConnectionException(): void
	{
		Http::fake([
			'ai-vision:8000/config' => function (): never {
				throw new \Illuminate\Http\Client\ConnectionException('timeout');
			},
		]);

		$service = $this->makeService();

		$this->expectException(ExternalComponentFailedException::class);
		$service->getConfiguration();
	}

	public function testGetConfigurationFiltersNonStringKeys(): void
	{
		Http::fake([
			'ai-vision:8000/config' => Http::response([
				'config' => ['model_name' => 'ArcFace', 0 => 'ignored'],
			], 200),
		]);

		$service = $this->makeService();
		$result = $service->getConfiguration();

		self::assertIsArray($result);
		self::assertArrayHasKey('model_name', $result);
		self::assertArrayNotHasKey(0, $result);
	}

	// ── syncEmbeddingsBatch ─────────────────────────────────────

	public function testSyncEmbeddingsBatchSendsDeleteRequest(): void
	{
		Http::fake([
			'ai-vision:8000/embeddings/sync' => Http::response(['marked' => 2], 200),
		]);

		$service = $this->makeService();
		$result = $service->syncEmbeddingsBatch(['face-1', 'face-2'], 0);

		self::assertEquals(['marked' => 2], $result);
		Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' &&
			$request->url() === 'http://ai-vision:8000/embeddings/sync' &&
			$request['face_ids'] === ['face-1', 'face-2'] &&
			$request['batch'] === 0 &&
			$request->hasHeader('X-API-Key', 'test-key'));
	}

	public function testSyncEmbeddingsBatchReturnsNullWhenNotConfigured(): void
	{
		$service = $this->makeUnconfiguredService();

		self::assertNull($service->syncEmbeddingsBatch(['face-1'], 0));
	}

	public function testSyncEmbeddingsBatchReturnsNullOnFailure(): void
	{
		Http::fake([
			'ai-vision:8000/embeddings/sync' => Http::response(null, 500),
		]);

		$service = $this->makeService();

		self::assertNull($service->syncEmbeddingsBatch(['face-1'], 0));
	}

	// ── purgeAbsentEmbeddings ───────────────────────────────────

	public function testPurgeAbsentEmbeddingsSendsDeleteRequest(): void
	{
		Http::fake([
			'ai-vision:8000/embeddings/purge' => Http::response(['deleted' => 3], 200),
		]);

		$service = $this->makeService();
		$result = $service->purgeAbsentEmbeddings();

		self::assertEquals(['deleted' => 3], $result);
		Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' &&
			$request->url() === 'http://ai-vision:8000/embeddings/purge' &&
			$request->hasHeader('X-API-Key', 'test-key'));
	}

	public function testPurgeAbsentEmbeddingsReturnsNullWhenNotConfigured(): void
	{
		$service = $this->makeUnconfiguredService();

		self::assertNull($service->purgeAbsentEmbeddings());
	}

	public function testPurgeAbsentEmbeddingsReturnsNullOnFailure(): void
	{
		Http::fake([
			'ai-vision:8000/embeddings/purge' => Http::response(null, 500),
		]);

		$service = $this->makeService();

		self::assertNull($service->purgeAbsentEmbeddings());
	}
}
