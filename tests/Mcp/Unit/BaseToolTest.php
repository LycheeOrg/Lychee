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

namespace Tests\Mcp\Unit;

use App\Exceptions\Internal\LycheeLogicException;
use App\Exceptions\UnauthorizedException;
use App\Mcp\Tools\BaseTool;
use App\Models\Photo;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\ToolInvoker;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Tests\AbstractTestCase;

/**
 * Feature 125 (FR-125-10, S-125-18): tool error mapping.
 */
class BaseToolTest extends AbstractTestCase
{
	private function toolThrowing(\Throwable $e): BaseTool
	{
		return new class($e) extends BaseTool {
			public function __construct(
				private \Throwable $e,
			) {
			}

			protected function run(Request $request): Response|ResponseFactory
			{
				throw $this->e;
			}
		};
	}

	private function invoke(BaseTool $tool): array
	{
		$response = new ToolInvoker()->invoke($tool, new JsonRpcRequest(id: 1, method: 'tools/call', params: ['name' => $tool->name(), 'arguments' => []]));

		return $response->toArray();
	}

	public function testClientErrorBecomesToolErrorWithItsMessage(): void
	{
		$result = $this->invoke($this->toolThrowing(new UnauthorizedException()))['result'];

		self::assertTrue($result['isError']);
		self::assertSame(UnauthorizedException::DEFAULT_MESSAGE, $result['content'][0]['text']);
	}

	public function testMissingModelBecomesNotFoundToolError(): void
	{
		$result = $this->invoke($this->toolThrowing(new ModelNotFoundException()->setModel(Photo::class, ['abc'])))['result'];

		self::assertTrue($result['isError']);
		self::assertStringStartsWith('Not found:', $result['content'][0]['text']);
	}

	public function testServerErrorIsReportedAndHidden(): void
	{
		config(['app.debug' => false]);
		Log::spy();

		$result = $this->invoke($this->toolThrowing(new LycheeLogicException('secret detail')))['result'];

		self::assertTrue($result['isError']);
		self::assertSame('An internal server error occurred.', $result['content'][0]['text']);
	}

	public function testSuccessPassesThrough(): void
	{
		$tool = new class() extends BaseTool {
			protected function run(Request $request): Response|ResponseFactory
			{
				return Response::structured(['ok' => true]);
			}
		};

		$result = $this->invoke($tool)['result'];

		self::assertFalse($result['isError']);
		self::assertSame(['ok' => true], $result['structuredContent']);
	}
}
