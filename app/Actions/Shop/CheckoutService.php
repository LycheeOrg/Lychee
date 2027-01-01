<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Actions\Shop;

use App\Actions\Shop\Gateway\OrderCreatedResponse;
use App\Actions\Shop\Gateway\PaypalGateway;
use App\DTO\CheckoutDTO;
use App\Enum\OmnipayProviderType;
use App\Enum\PaymentStatusType;
use App\Exceptions\Internal\LycheeLogicException;
use App\Factories\OmnipayFactory;
use App\Models\Order;
use App\Services\MoneyService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Omnipay\Common\Exception\InvalidCreditCardException;
use Omnipay\Common\GatewayInterface;
use Omnipay\Common\Message\RedirectResponseInterface;
use Omnipay\Common\Message\ResponseInterface;
use Omnipay\Dummy\Message\Response as DummyResponse;
use Omnipay\Mollie\Message\Response\FetchTransactionResponse;

/**
 * Service for handling checkout operations using Omnipay.
 */
class CheckoutService
{
	/**
	 * Client-supplied keys which are forwarded to the payment gateway.
	 */
	private const array ALLOWED_ADDITIONAL_KEYS = ['card', 'cardToken', 'paymentToken'];

	private GatewayInterface $gateway;

	public function __construct(
		private readonly OmnipayFactory $omnipay_factory,
		private readonly MoneyService $money_service,
	) {
	}

	/**
	 * Process an order payment.
	 *
	 * @param Order               $order           The order to processed
	 * @param string              $return_url      The URL to return to after successful payment
	 * @param string              $cancel_url      The URL to return to after canceled payment
	 * @param array<string,mixed> $additional_data Additional data for the payment gateway
	 */
	public function processPayment(Order $order, string $return_url, string $cancel_url, array $additional_data = []): CheckoutDTO
	{
		$params = $order->whileLocked(fn (): ?array => $this->startPayment($order, $return_url, $cancel_url, $additional_data));

		if ($params === null) {
			return new CheckoutDTO(
				is_success: false,
				message: 'Order cannot be checked out.',
			);
		}

		/** @var OmnipayProviderType $provider : we can narrow it because we can process the payment */
		$provider = $order->provider;

		try {
			// Create the purchase request
			$request = $this->gateway->purchase($params);

			// Send the purchase request
			/** @var ResponseInterface $response */
			$response = $request->send();
			// Handle the response
			if ($response->isRedirect()) {
				if ($response instanceof FetchTransactionResponse) {
					$metadata = $response->getMetadata();
					$reference = $response->getTransactionReference();
					$metadata['transactionReference'] = $reference;
					Session::put('metadata.' . $order->id, $metadata);
				}
				if (!$response instanceof RedirectResponseInterface) {
					throw new LycheeLogicException('Expected RedirectResponseInterface for redirect response.');
				}
				// Redirect to offsite payment gateway
				// Get the redirect URL using reflection
				$redirect_url = $response->getRedirectUrl();

				return new CheckoutDTO(
					is_success: true,
					is_redirect: true,
					redirect_url: $redirect_url,
				);
			}

			if ($response->isSuccessful()) {
				if ($response instanceof DummyResponse || $response instanceof OrderCreatedResponse) {
					// We need those metadata for later completion
					$metadata = [];
					$reference = $response->getTransactionReference();
					$metadata['transactionReference'] = $reference;
					Session::put('metadata.' . $order->id, $metadata);
				}
				// Payment was successful
				$order->transaction_id = $response->getTransactionReference();
				$order->save();

				return new CheckoutDTO(
					is_success: true,
					is_redirect: false,
				);
			}
			// Payment failed
			$order->status = PaymentStatusType::FAILED;
			$order->save();

			return new CheckoutDTO(
				is_success: false,
				message: $response->getMessage(),
			);
		} catch (\Exception|InvalidCreditCardException $e) {
			Log::error('Error processing payment: ' . $e->getMessage(), [
				'order_id' => $order->id,
				'transaction_id' => $order->transaction_id,
				'provider' => $provider->value,
				'exception' => $e,
			]);

			$order->status = PaymentStatusType::FAILED;
			$order->save();

			return new CheckoutDTO(
				is_success: false,
				message: 'An error occurred while processing the payment. Please try again later.',
			);
		}
	}

	/**
	 * Freeze the order and prepare the purchase request for the payment provider.
	 *
	 * Called while the order row is locked, on the order as it is now: the total is
	 * computed from the current items and written together with the PROCESSING status.
	 * A change of the basket waits for the lock and then finds the order no longer
	 * pending, so the provider is asked for the price of exactly the items delivered.
	 *
	 * @param Order               $order           The order to process
	 * @param string              $return_url      The URL to return to after successful payment
	 * @param string              $cancel_url      The URL to return to after canceled payment
	 * @param array<string,mixed> $additional_data Additional data for the payment gateway
	 *
	 * @return array<string,mixed>|null The purchase parameters, null if the order cannot be checked out
	 */
	private function startPayment(Order $order, string $return_url, string $cancel_url, array $additional_data): ?array
	{
		if (!$order->canProcessPayment()) {
			return null;
		}

		/** @var OmnipayProviderType $provider : we can narrow it because we can process the payment */
		$provider = $order->provider;
		$this->gateway = $this->omnipay_factory->create_gateway($provider);

		$order->amount_cents = $order->calculateTotal();
		$params = $this->preparePurchaseParameters($order, $return_url, $cancel_url, $additional_data);

		$order->status = PaymentStatusType::PROCESSING;
		$order->save();

		return $params;
	}

	/**
	 * Complete the payment process after a successful payment.
	 *
	 * @param Order             $order    The order being processed
	 * @param ResponseInterface $response The payment gateway response
	 *
	 * @return Order The updated order
	 */
	public function completePayment(Order $order, ResponseInterface $response): Order
	{
		$transaction_id = $response->getTransactionReference();
		$order->markAsPaid($transaction_id);

		return $order;
	}

	/**
	 * Handle the return from the payment gateway.
	 *
	 * @param Order               $order    The order being processed
	 * @param OmnipayProviderType $provider The payment provider used
	 *
	 * @return Order|null The updated order if found, null otherwise
	 */
	public function handlePaymentReturn(Order $order, OmnipayProviderType $provider): ?Order
	{
		$metadata = Session::get('metadata.' . $order->id, []);
		Log::info('Payment return metadata', ['metadata' => $metadata]);

		$gateway = $this->omnipay_factory->create_gateway($provider);

		// Concurrent return requests are processed one after the other, on the status as it is now.
		return $order->whileLocked(function () use ($order, $gateway, $metadata, $provider): Order {
			// Another return request has already handled this order: keep its final state untouched.
			if ($order->status !== PaymentStatusType::PROCESSING) {
				Log::error('Error handling payment return: Order with invalid status.', ['order_id' => $order->id]);

				return $order;
			}

			try {
				$response = $gateway->completePurchase($metadata)->send();
				if ($response->isSuccessful()) {
					return $this->completePayment($order, $response);
				}
				Log::warning('Payment was not successful for order ' . $order->transaction_id);
			} catch (\Exception $e) {
				Log::error('Error handling payment return: ' . $e->getMessage(), [
					'provider' => $provider,
					'exception' => $e,
				]);
			}
			$order->status = PaymentStatusType::FAILED;
			$order->save();

			return $order;
		});
	}

	/**
	 * Prepare parameters for the purchase request.
	 *
	 * @param Order               $order           The order being processed
	 * @param string              $return_url      The return URL after successful payment
	 * @param string              $cancel_url      The cancel URL after failed payment
	 * @param array<string,mixed> $additional_data Additional data for the payment gateway
	 *
	 * @return array<string,mixed>
	 */
	private function preparePurchaseParameters(Order $order, string $return_url, string $cancel_url, array $additional_data = []): array
	{
		// This is slightly different for Paypal
		if ($this->gateway instanceof PaypalGateway) {
			return $this->gateway->getOrderDetails($order);
		}

		$amount = $this->money_service->toDecimal($order->amount_cents);
		$currency = $order->amount_cents->getCurrency()->getCode();

		$params = [
			'amount' => $amount,
			'currency' => $currency,
			'returnUrl' => $return_url,
			'cancelUrl' => $cancel_url,
			'transactionId' => $order->transaction_id,
			'description' => 'Order #' . $order->id,
		];

		// Add customer details if available
		if ($order->email !== null) {
			$params['email'] = $order->email;
		}

		if ($order->user !== null) {
			$params['name'] = $order->user->name;
		}

		// Only accept an explicit allow-list of client-supplied keys.
		// Omnipay maps keys to setters case-insensitively and with underscore/camelCase
		// normalisation (and has aliasing setters such as amountInteger, notifyUrl, ...),
		// so a deny-list of trusted keys cannot be made reliable.
		$additional_data = array_intersect_key($additional_data, array_flip(self::ALLOWED_ADDITIONAL_KEYS));

		// Trusted parameters are applied last so they can never be overridden.
		return array_merge($additional_data, $params);
	}
}
