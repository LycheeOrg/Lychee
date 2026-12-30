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

namespace Tests\Webshop\Checkout;

use App\Actions\Shop\BasketService;
use App\Actions\Shop\CheckoutService;
use App\Enum\OmnipayProviderType;
use App\Enum\PaymentStatusType;
use App\Enum\PurchasableLicenseType;
use App\Enum\PurchasableSizeVariantType;
use App\Exceptions\Shop\OrderIsNotPendingException;
use App\Factories\OmnipayFactory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\MoneyService;
use Omnipay\Common\GatewayInterface;

/**
 * A basket change and the start of the payment race each other.
 *
 * Each test replays one interleaving of two concurrent requests: the request which loses
 * the race holds a copy of the order loaded before the other one committed its change.
 * The provider must be asked for the price of exactly the items which are delivered.
 */
class BasketChangeDuringPaymentTest extends BaseCheckoutControllerTest
{
	private BasketService $basket_service;

	protected function setUp(): void
	{
		parent::setUp();

		$this->basket_service = resolve(BasketService::class);

		$this->test_order->provider = OmnipayProviderType::DUMMY;
		$this->test_order->save();
	}

	public function testAlbumCannotBeAddedOnceThePaymentHasStarted(): void
	{
		$stale_basket = $this->loadBasketThenStartPayment();

		$this->assertThrows(
			fn () => $this->basket_service->addAlbumToBasket(
				$stale_basket,
				$this->album1,
				PurchasableSizeVariantType::ORIGINAL,
				PurchasableLicenseType::PERSONAL,
			),
			OrderIsNotPendingException::class
		);

		$this->assertOrderUnchangedSinceThePaymentStarted();
	}

	public function testPhotoCannotBeAddedOnceThePaymentHasStarted(): void
	{
		$stale_basket = $this->loadBasketThenStartPayment();

		$this->assertThrows(
			fn () => $this->basket_service->addPhotoToBasket(
				$stale_basket,
				$this->photo1,
				$this->album1->id,
				PurchasableSizeVariantType::ORIGINAL,
				PurchasableLicenseType::PERSONAL,
			),
			OrderIsNotPendingException::class
		);

		$this->assertOrderUnchangedSinceThePaymentStarted();
	}

	public function testItemCannotBeRemovedOnceThePaymentHasStarted(): void
	{
		$stale_basket = $this->loadBasketThenStartPayment();
		$item_id = $stale_basket->items->firstOrFail()->id;

		$this->assertThrows(
			fn () => $this->basket_service->removeItemFromBasket($stale_basket, $item_id),
			OrderIsNotPendingException::class
		);

		$this->assertOrderUnchangedSinceThePaymentStarted();
	}

	public function testBasketCannotBeDeletedOnceThePaymentHasStarted(): void
	{
		$stale_basket = $this->loadBasketThenStartPayment();

		$this->assertThrows(
			fn () => $this->basket_service->deleteBasket($stale_basket),
			OrderIsNotPendingException::class
		);

		$this->assertOrderUnchangedSinceThePaymentStarted();
	}

	public function testPaymentChargesTheItemsAddedAfterItsRequestLoadedTheBasket(): void
	{
		// The payment request has loaded the basket with its single item...
		$stale_order = Order::findOrFail($this->test_order->id);
		$this->assertCount(1, $stale_order->items);

		// ...when a concurrent request adds a photo and commits.
		$this->basket_service->addPhotoToBasket(
			Order::findOrFail($this->test_order->id),
			$this->photo1,
			$this->album1->id,
			PurchasableSizeVariantType::ORIGINAL,
			PurchasableLicenseType::PERSONAL,
		);
		$full_total = Order::findOrFail($this->test_order->id)->calculateTotal();

		// A Dummy gateway which records the parameters of the purchase request.
		$spy = new class() extends \Omnipay\Dummy\Gateway {
			/** @var array<string,mixed> */
			public static array $captured = [];

			public function purchase(array $parameters = [])
			{
				self::$captured = $parameters;

				return parent::purchase($parameters);
			}
		};
		$spy->initialize((array) config('omnipay.Dummy'));
		$this->app->instance(OmnipayFactory::class, new class($spy) extends OmnipayFactory {
			public function __construct(
				private GatewayInterface $spy,
			) {
			}

			public function create_gateway(OmnipayProviderType $provider): GatewayInterface
			{
				return $this->spy;
			}
		});

		$result = resolve(CheckoutService::class)->processPayment(
			$stale_order,
			'https://example.com/return',
			'https://example.com/cancel',
			['card' => $this->validCard()],
		);

		$this->assertTrue($result->is_success);
		$this->assertSame(resolve(MoneyService::class)->toDecimal($full_total), $spy::$captured['amount'], 'The provider must be asked for the price of every item in the order');

		$order = Order::findOrFail($this->test_order->id);
		$this->assertSame(PaymentStatusType::PROCESSING, $order->status);
		$this->assertCount(2, $order->items);
		$this->assertTrue($full_total->equals($order->amount_cents), 'The recorded total must be the amount asked from the provider');
	}

	/**
	 * Load the basket as a basket request does, then start the payment in another request.
	 *
	 * @return Order the basket as the basket request still holds it: pending
	 */
	private function loadBasketThenStartPayment(): Order
	{
		$stale_basket = Order::findOrFail($this->test_order->id);

		$response = $this->postJson('Shop/Checkout/Process', ['additional_data' => ['card' => $this->validCard()]]);
		$this->assertOk($response);
		$response->assertJson(['is_success' => true]);

		$this->assertSame(PaymentStatusType::PENDING, $stale_basket->status);
		$this->assertSame(PaymentStatusType::PROCESSING, Order::findOrFail($this->test_order->id)->status);

		return $stale_basket;
	}

	private function assertOrderUnchangedSinceThePaymentStarted(): void
	{
		$order = Order::findOrFail($this->test_order->id);
		$this->assertSame(PaymentStatusType::PROCESSING, $order->status);
		$this->assertSame(1, OrderItem::query()->where('order_id', '=', $order->id)->count());
		$this->assertTrue($order->calculateTotal()->equals($order->amount_cents));
	}

	/**
	 * @return array<string,string>
	 */
	private function validCard(): array
	{
		return [
			'number' => self::VALID_CARD_NUMBER_SUCCESS,
			'expiryMonth' => '12',
			'expiryYear' => date('Y'),
			'cvv' => '123',
		];
	}
}
