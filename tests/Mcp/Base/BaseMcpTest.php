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

namespace Tests\Mcp\Base;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Base of the `Mcp` test suite (Feature 125): shared Feature_v2 fixtures,
 * `features.mcp` on, and helpers to talk JSON-RPC to `POST /mcp` with a bearer token.
 */
abstract class BaseMcpTest extends BaseApiWithDataTest
{
	public const MCP_URI = '/mcp';
	public const PROTOCOL_VERSION = '2025-06-18';

	private int $rpc_id = 0;

	protected function setUp(): void
	{
		parent::setUp();
		config(['features.mcp' => true]);
	}

	/**
	 * Give the user a fresh API token and return it in clear.
	 */
	protected function tokenFor(User $user, bool $may_use_mcp = true): string
	{
		$token = Str::random(32);
		$user->token = hash('SHA512', $token);
		$user->may_use_mcp = $may_use_mcp;
		$user->save();

		return $token;
	}

	/**
	 * Post one JSON-RPC message to the MCP endpoint.
	 *
	 * @param array<string,mixed> $params
	 */
	protected function rpc(string $method, array $params, ?string $token): TestResponse
	{
		$headers = ['Accept' => 'application/json, text/event-stream'];
		if ($token !== null) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		return $this->json('POST', self::MCP_URI, [
			'jsonrpc' => '2.0',
			'id' => ++$this->rpc_id,
			'method' => $method,
			'params' => $params,
		], $headers);
	}

	protected function initialize(?string $token): TestResponse
	{
		return $this->rpc('initialize', [
			'protocolVersion' => self::PROTOCOL_VERSION,
			'capabilities' => (object) [],
			'clientInfo' => ['name' => 'lychee-tests', 'version' => '1.0'],
		], $token);
	}

	/**
	 * @return string[] names of the listed tools
	 */
	protected function listToolNames(string $token): array
	{
		$response = $this->rpc('tools/list', [], $token);
		$this->assertOk($response);

		return array_column($response->json('result.tools'), 'name');
	}

	/**
	 * Call a tool and return the HTTP response (JSON-RPC envelope).
	 *
	 * @param array<string,mixed> $arguments
	 */
	protected function callTool(string $token, string $name, array $arguments = []): TestResponse
	{
		return $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments], $token);
	}

	/**
	 * Call a tool expected to succeed and return its decoded JSON text content.
	 *
	 * @param array<string,mixed> $arguments
	 *
	 * @return array<string,mixed>
	 */
	protected function callToolOk(string $token, string $name, array $arguments = []): array
	{
		$response = $this->callTool($token, $name, $arguments);
		$this->assertOk($response);
		$response->assertJsonMissingPath('error');
		self::assertFalse($response->json('result.isError') ?? false, 'tool error: ' . json_encode($response->json('result.content')));

		return json_decode($response->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
	}

	/**
	 * Call a tool expected to fail and return its error text.
	 *
	 * @param array<string,mixed> $arguments
	 */
	protected function callToolError(string $token, string $name, array $arguments = []): string
	{
		$response = $this->callTool($token, $name, $arguments);
		$this->assertOk($response);
		self::assertTrue($response->json('result.isError') ?? false, 'expected a tool error, got: ' . $response->getContent());

		return (string) $response->json('result.content.0.text');
	}
}
