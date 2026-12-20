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

namespace Tests\Feature_v2\Diagnostics;

use App\Actions\Diagnostics\Pipes\Checks\XAccelRedirectCheck;
use App\DTO\DiagnosticData;
use App\Enum\MessageType;
use App\Http\Controllers\XAccelProbeController;
use App\Http\Responses\XAccelRedirect;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Feature 127: the Diagnostics check of the web-server side
 * (FR-127-10, NFR-127-03, S-127-15 … 19, Q-127-05).
 */
class XAccelRedirectCheckTest extends BaseApiWithDataTest
{
	protected function setUp(): void
	{
		parent::setUp();
		config(['features.x-accel-redirect' => true]);
	}

	public function testFlagOffMakesNoRequest(): void
	{
		config(['features.x-accel-redirect' => false]);
		Http::fake();
		$this->actingAs($this->admin);

		self::assertSame([], $this->runCheck());
		Http::assertNothingSent();
	}

	public function testWebServerSendingTheFileAddsNothing(): void
	{
		Http::fake(['*' => Http::response($this->probeContent(), 200)]);
		$this->actingAs($this->admin);

		self::assertSame([], $this->runCheck());
		Http::assertSentCount(1);
	}

	public function testHeaderReachingTheClientIsAnError(): void
	{
		Http::fake(['*' => Http::response('', 200, ['X-Accel-Redirect' => '/_lychee_files/app/resources/x-accel-probe.txt'])]);
		$this->actingAs($this->admin);

		$result = $this->runCheck();

		self::assertCount(1, $result);
		self::assertSame(MessageType::ERROR, $result[0]->type);
		self::assertSame(XAccelRedirectCheck::class, $result[0]->from);
		self::assertStringContainsString('does not handle X-Accel-Redirect', $result[0]->message);
	}

	public function testOtherStatusIsAnError(): void
	{
		Http::fake(['*' => Http::response('Not found', 404)]);
		$this->actingAs($this->admin);

		$result = $this->runCheck();

		self::assertCount(1, $result);
		self::assertSame(MessageType::ERROR, $result[0]->type);
		self::assertStringContainsString('HTTP 404', $result[0]->message);
	}

	public function testOtherContentIsAnError(): void
	{
		Http::fake(['*' => Http::response('something else', 200)]);
		$this->actingAs($this->admin);

		$result = $this->runCheck();

		self::assertCount(1, $result);
		self::assertSame(MessageType::ERROR, $result[0]->type);
		self::assertStringContainsString('HTTP 200', $result[0]->message);
	}

	public function testUnreachableProbeIsAWarning(): void
	{
		Http::fake(['*' => Http::failedConnection('Connection refused')]);
		$this->actingAs($this->admin);

		$result = $this->runCheck();

		self::assertCount(1, $result);
		self::assertSame(MessageType::WARNING, $result[0]->type);
		self::assertStringContainsString('could not verify', $result[0]->message);
	}

	public function testLycheeOrgImageCallsTheLoopback(): void
	{
		Http::fake(['*' => Http::response($this->probeContent(), 200)]);
		$this->actingAs($this->admin);

		$this->runCheck(is_lychee_org_image: true);

		Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://127.0.0.1:8000/x-accel-probe?'));
	}

	public function testOtherInstallsCallAppUrl(): void
	{
		config(['app.url' => 'https://photos.example.com/lychee/']);
		Http::fake(['*' => Http::response($this->probeContent(), 200)]);
		$this->actingAs($this->admin);

		$this->runCheck(is_lychee_org_image: false);

		Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'https://photos.example.com/lychee/x-accel-probe?'));
	}

	public function testRequestedUrlIsAValidProbeUrl(): void
	{
		Http::fake(['*' => Http::response($this->probeContent(), 200)]);
		$this->actingAs($this->admin);
		$this->runCheck(is_lychee_org_image: true);
		$sent = Http::recorded()[0][0]->url();

		$response = $this->get(substr($sent, strlen('http://127.0.0.1:8000')));

		$this->assertOk($response);
		self::assertSame(XAccelRedirect::headerValue(realpath(XAccelProbeController::probePath())), $response->headers->get('X-Accel-Redirect'));
	}

	public function testNonAdminIsSkipped(): void
	{
		Http::fake();
		$this->actingAs($this->userMayUpload1);

		self::assertSame([], $this->runCheck());
		Http::assertNothingSent();
	}

	public function testGuestIsSkipped(): void
	{
		Http::fake();

		self::assertSame([], $this->runCheck());
		Http::assertNothingSent();
	}

	public function testConsoleRunsWithoutUser(): void
	{
		Http::fake(['*' => Http::response($this->probeContent(), 200)]);

		self::assertSame([], $this->runCheck(is_console: true));
		Http::assertSentCount(1);
	}

	private function probeContent(): string
	{
		return file_get_contents(XAccelProbeController::probePath());
	}

	/**
	 * @return DiagnosticData[]
	 */
	private function runCheck(bool $is_lychee_org_image = true, bool $is_console = false): array
	{
		$check = new class($is_lychee_org_image, $is_console) extends XAccelRedirectCheck {
			public function __construct(
				private bool $is_lychee_org_image,
				private bool $is_console,
			) {
			}

			protected function isLycheeOrgImage(): bool
			{
				return $this->is_lychee_org_image;
			}

			protected function isConsole(): bool
			{
				return $this->is_console;
			}
		};
		$data = [];

		return $check->handle($data, fn (array $data): array => $data);
	}
}
