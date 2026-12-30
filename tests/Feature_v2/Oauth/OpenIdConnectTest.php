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

namespace Tests\Feature_v2\Oauth;

use App\Enum\OauthProvidersType;
use App\Models\OauthCredential;
use Firebase\JWT\JWT;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Psr\Http\Message\RequestInterface;
use function Safe\json_encode;
use function Safe\openssl_pkey_get_details;
use function Safe\openssl_pkey_new;
use function Safe\parse_url;
use Tests\Feature_v2\Base\BaseApiWithDataTest;

/**
 * Drives the generic OpenID Connect driver against a fake identity provider:
 * the Guzzle handler answers discovery, the token endpoint and the JWKS, so no
 * request leaves the test.
 */
class OpenIdConnectTest extends BaseApiWithDataTest
{
	private const ISSUER = 'https://idp.example.com';
	private const CLIENT_ID = 'lychee';
	private const KEY_ID = 'idp-key';
	private const SUBJECT = 'oidc-subject';
	private const NONCE = 'the-nonce';
	private const STATE = 'the-state';
	private const CODE_VERIFIER = 'the-code-verifier';

	private static ?\OpenSSLAsymmetricKey $idp_key = null;

	/** @var array<int,array{request:RequestInterface}> */
	private array $idp_requests = [];

	public function testProvidersListOpenIdConnectOnceConfigured(): void
	{
		$this->fakeIdentityProvider();

		$response = $this->getJson('Oauth::providers');
		$this->assertOk($response);
		self::assertContains(OauthProvidersType::OPENIDCONNECT->value, $response->json());
	}

	public function testAuthenticateRedirectsToTheDiscoveredAuthorizationEndpoint(): void
	{
		$this->fakeIdentityProvider();

		$response = $this->get('/auth/openidconnect/authenticate');

		$response->assertRedirect();
		$location = $response->headers->get('Location');
		self::assertStringStartsWith(self::ISSUER . '/authorize?', $location);

		parse_str(parse_url($location, PHP_URL_QUERY), $query);
		self::assertSame(self::CLIENT_ID, $query['client_id']);
		self::assertSame('code', $query['response_type']);
		self::assertSame('openid email profile', $query['scope']);
		self::assertSame(url('/auth/openidconnect/redirect'), $query['redirect_uri']);
		self::assertSame('S256', $query['code_challenge_method']);
		$response->assertSessionHas('state', $query['state']);
		$response->assertSessionHas('openidconnect_nonce', $query['nonce']);
		$response->assertSessionHas('code_verifier');

		self::assertSame([self::ISSUER . '/.well-known/openid-configuration'], $this->requestedUrls());
	}

	public function testCallbackLogsInTheUserLinkedToTheSubject(): void
	{
		$this->linkSubjectToUser();
		$this->fakeIdentityProvider($this->idToken(self::idpKey()));

		$response = $this->returnFromIdentityProvider();

		$response->assertRedirect(route('gallery'));
		$this->assertAuthenticatedAs($this->userMayUpload1);

		$token_request = $this->idpRequest('/token');
		parse_str((string) $token_request->getBody(), $form);
		self::assertSame('the-code', $form['code']);
		self::assertSame(self::CODE_VERIFIER, $form['code_verifier']);
	}

	public function testCallbackRefusesAnIdTokenNotSignedByTheProvider(): void
	{
		$this->linkSubjectToUser();
		$forger_key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		$this->fakeIdentityProvider($this->idToken($forger_key));

		$response = $this->returnFromIdentityProvider();

		$this->assertGuest();
		self::assertInstanceOf(\InvalidArgumentException::class, $response->exception);
		self::assertStringContainsString('Signature verification failed', $response->exception->getMessage());
	}

	/**
	 * Return from the identity provider with the session the authenticate step left behind.
	 */
	private function returnFromIdentityProvider(): TestResponse
	{
		return $this->withSession([
			'state' => self::STATE,
			'openidconnect_nonce' => self::NONCE,
			'code_verifier' => self::CODE_VERIFIER,
		])->get('/auth/openidconnect/redirect?code=the-code&state=' . self::STATE);
	}

	private function linkSubjectToUser(): void
	{
		OauthCredential::create([
			'provider' => OauthProvidersType::OPENIDCONNECT,
			'user_id' => $this->userMayUpload1->id,
			'token_id' => self::SUBJECT,
		]);
	}

	/**
	 * Point the openidconnect driver at a fake identity provider whose token endpoint returns $id_token.
	 */
	private function fakeIdentityProvider(string $id_token = ''): void
	{
		$identity_provider = function (RequestInterface $request) use ($id_token): PromiseInterface {
			$body = match ($request->getUri()->getPath()) {
				'/.well-known/openid-configuration' => [
					'issuer' => self::ISSUER,
					'authorization_endpoint' => self::ISSUER . '/authorize',
					'token_endpoint' => self::ISSUER . '/token',
					'userinfo_endpoint' => self::ISSUER . '/userinfo',
					'jwks_uri' => self::ISSUER . '/jwks',
					'id_token_signing_alg_values_supported' => ['RS256'],
					'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
				],
				'/token' => [
					'access_token' => 'the-access-token',
					'token_type' => 'Bearer',
					'expires_in' => 300,
					'id_token' => $id_token,
				],
				'/jwks' => ['keys' => [$this->idpPublicJwk()]],
				default => throw new \LogicException('Unexpected request to the identity provider: ' . $request->getUri()),
			};

			return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], json_encode($body)));
		};

		$handler = HandlerStack::create($identity_provider);
		$handler->push(Middleware::history($this->idp_requests));

		Config::set('services.openidconnect', [
			'client_id' => self::CLIENT_ID,
			'client_secret' => 'the-client-secret',
			'redirect' => '/auth/openidconnect/redirect',
			'base_url' => self::ISSUER,
			'guzzle' => ['handler' => $handler],
		]);
	}

	private function idToken(\OpenSSLAsymmetricKey $signing_key): string
	{
		return JWT::encode([
			'iss' => self::ISSUER,
			'sub' => self::SUBJECT,
			'aud' => self::CLIENT_ID,
			'iat' => time(),
			'exp' => time() + 300,
			'nonce' => self::NONCE,
			'email' => 'oidc-user@example.com',
		], $signing_key, 'RS256', self::KEY_ID);
	}

	/**
	 * @return array<string,string>
	 */
	private function idpPublicJwk(): array
	{
		$rsa = openssl_pkey_get_details(self::idpKey())['rsa'];

		return [
			'kty' => 'RSA',
			'kid' => self::KEY_ID,
			'use' => 'sig',
			'alg' => 'RS256',
			'n' => Base64UrlSafe::encodeUnpadded($rsa['n']),
			'e' => Base64UrlSafe::encodeUnpadded($rsa['e']),
		];
	}

	private static function idpKey(): \OpenSSLAsymmetricKey
	{
		return self::$idp_key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
	}

	/**
	 * @return string[]
	 */
	private function requestedUrls(): array
	{
		return array_map(fn (array $transaction): string => (string) $transaction['request']->getUri(), $this->idp_requests);
	}

	private function idpRequest(string $path): RequestInterface
	{
		foreach ($this->idp_requests as $transaction) {
			if ($transaction['request']->getUri()->getPath() === $path) {
				return $transaction['request'];
			}
		}

		self::fail('The identity provider received no request to ' . $path);
	}
}
