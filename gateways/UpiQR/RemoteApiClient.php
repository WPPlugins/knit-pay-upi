<?php
namespace KnitPayUPI\Gateways\UpiQR;

use Pronamic\WordPress\Http\Facades\Http;
use Exception;

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit();

/**
 * Title: Remote API Client for Knit Pay UPI
 * Copyright: 2020-2026 Knit Pay
 *
 * Shared helper for the remote API POST request + status check pattern
 * that was previously duplicated across all UPI gateway Client/API classes.
 *
 * @author  Knit Pay
 * @version 1.9.4.0
 * @since   1.9.4.0
 */
class RemoteApiClient {

	/**
	 * Default connection timeout in seconds.
	 */
	const DEFAULT_TIMEOUT = 10;

	/**
	 * Send a POST request to the Knit Pay UPI remote API endpoint and verify the response.
	 *
	 * This method consolidates the shared logic that was copy-pasted across
	 * KnitPayUPIGateway::get_gateway_data(), BharatPe\Client, GpayBiz\Client,
	 * PhonePe\Client, HDFC\Client, Freecharge\Client, and Mobikwik\Client.
	 *
	 * - Calls KnitPayPro::check_knit_pay_pro_setup() to verify the API key is configured.
	 * - POSTs the JSON-encoded $data to KNIT_PAY_UPI_RAPIDAPI_BASE_URL . 'payments/upi/request'.
	 * - Checks for 403 (with pricing link) and non-200 status codes, throwing on error.
	 *
	 * @param array    $data    The request payload (already assembled by the caller).
	 * @param int|null $timeout Optional. Connection timeout in seconds. Defaults to 10.
	 *
	 * @return object The decoded JSON response body (result object).
	 * @throws Exception When the API key is missing, the HTTP call fails, or the response status is not 200.
	 */
	public static function request( $data, $timeout = self::DEFAULT_TIMEOUT ) {
		\KnitPayPro::check_knit_pay_pro_setup();

		$args = [
			'body'    => wp_json_encode( $data ),
			'headers' => [
				'X-RapidAPI-Host' => \KNIT_PAY_UPI_RAPIDAPI_HOST,
				'X-RapidAPI-Key'  => get_option( 'knit_pay_pro_setup_rapidapi_key' ),
			],
		];

		if ( null !== $timeout ) {
			$args['timeout'] = $timeout;
		}

		$response = Http::post(
			\KNIT_PAY_UPI_RAPIDAPI_BASE_URL . 'payments/upi/request',
			$args
		);

		$result = $response->json();

		if ( '403' === (string) $response->status() ) {
			$api_link = ' https://rapidapi.com/knitpay/api/knit-pay-upi/pricing';
			throw new Exception( 'RapidAPI Error: ' . $result->message . $api_link );
		} elseif ( '200' !== (string) $response->status() ) {
			throw new Exception( 'RapidAPI Error: ' . $result->message );
		}

		return $result;
	}
}