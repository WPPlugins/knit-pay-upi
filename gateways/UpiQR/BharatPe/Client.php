<?php

namespace KnitPayUPI\Gateways\UpiQR\BharatPe;

use KnitPayUPI\Gateways\UpiQR\RemoteApiClient;
use Exception;

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit();

/**
 * Title: BharatPe API Client
 * Copyright: 2020-2026 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.9.5.0
 * @since   1.3.0.0
 */
class Client {
	const BASE_URL = 'https://business.bharatpe.in/';

	const API_BASE_URL = 'https://api-enterprise.bharatpe.in/';

	const MERCHANT_API_URL = 'https://api-merchant.bharatpe.in/';

	const CONNECTION_TIMEOUT = 20;

	const ERROR_SESSION_EXPIRED = 401;

	const LOGIN_JOURNEY = 'LOGIN_GENERATE_OTP';

	const APP_VERSION = '2.9.14';

	private $config;

	public function __construct( Config $config ) {
		$this->config = $config;
	}

	public function init_session( $preserve_session = false ) {
		$response = wp_remote_get(
			self::API_BASE_URL . 'api/v3/auth/csrf',
			[
				'headers' => $this->get_api_headers(),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);

		$result     = json_decode( wp_remote_retrieve_body( $response ) );
		$csrf_token = $result->pat ?? '';

		if ( empty( $csrf_token ) ) {
			if ( ! $preserve_session ) {
				update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_bharatpe_integration_mode', 'manual' );
				throw new Exception( 'Connection in automatic mode failed, switching to manual mode.' );
			}

			throw new Exception( 'Could not refresh the BharatPe session. Please try again.' );
		}

		$this->config->csrf_token = $csrf_token;

		update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_bharatpe_csrf_token', $csrf_token );
	}

	public function request_otp() {
		$response = wp_remote_post(
			self::API_BASE_URL . 'api/v3/auth/request-otp',
			[
				'body'    => wp_json_encode(
					[
						'mobile'  => $this->config->phone_number,
						'journey' => self::LOGIN_JOURNEY,
					]
				),
				'headers' => $this->get_api_headers( [ 'x-csrf-token' => $this->config->csrf_token ] ),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( in_array( $status_code, [ 401, 403, 419 ], true ) ) {
			throw new Exception( 'BharatPe session expired.', self::ERROR_SESSION_EXPIRED );
		}

		$result = json_decode( wp_remote_retrieve_body( $response ) );

		if ( isset( $result->success ) && $result->success ) {
			return $result;
		} elseif ( isset( $result->message ) ) {
			throw new Exception( $result->message );
		}

		throw new Exception( 'Something went wrong. Please try again later.' );
	}

	public function verify_otp( $otp ) {
		$response = wp_remote_post(
			self::API_BASE_URL . 'api/v3/auth/verify-otp',
			[
				'body'    => wp_json_encode(
					[
						'mobile'      => $this->config->phone_number,
						'otp'         => $otp,
						'uuid'        => $this->config->uuid,
						'journey'     => self::LOGIN_JOURNEY,
						'appVersion'  => self::APP_VERSION,
						'deviceInfo'  => [
							'deviceId' => $this->get_device_id(),
							'platform' => 'web',
							'version'  => '1',
						],
					]
				),
				'headers' => $this->get_api_headers( [ 'x-csrf-token' => $this->config->csrf_token ] ),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( in_array( $status_code, [ 401, 403, 419 ], true ) ) {
			throw new Exception( 'BharatPe session expired.', self::ERROR_SESSION_EXPIRED );
		}

		$result = json_decode( wp_remote_retrieve_body( $response ) );

		if ( isset( $result->success ) && $result->success ) {
			return $result;
		} elseif ( isset( $result->message ) ) {
			throw new Exception( $result->message );
		}

		throw new Exception( 'Something went wrong. Please try again later.' );
	}

	public function get_user_info() {
		$response = wp_remote_get(
			self::API_BASE_URL . 'api/v3/user/info',
			[
				'headers' => $this->get_api_headers( [ 'token' => 'Bearer ' . $this->config->token ] ),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);
		$result   = json_decode( wp_remote_retrieve_body( $response ) );

		if ( ! isset( $result ) ) {
			throw new Exception( 'Something went wrong. Please try again later.' );
		} elseif ( isset( $result->success ) && $result->success ) {
			if ( empty( $result->data->businessName ) ) {
				try {
					$merchant_info = $this->get_merchant_info();
					if ( ! empty( $merchant_info->businessName ) ) {
						$result->data->businessName = $merchant_info->businessName;
					}
				} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// It's okay if we don't get the business name.
				}
			}

			return $result;
		} elseif ( property_exists( $result, 'message' ) ) {
			throw new Exception( $result->message );
		}

		throw new Exception( 'Something went wrong. Please try again later.' );
	}

	public function get_merchant_info() {
		$response = wp_remote_get(
			self::MERCHANT_API_URL . 'merchant/v3/getmerchantinfo',
			[
				'headers' => $this->get_api_headers( [ 'token' => $this->config->token ] ),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);
		$result   = json_decode( wp_remote_retrieve_body( $response ) );

		if ( ! isset( $result ) ) {
			throw new Exception( 'Something went wrong. Please try again later.' );
		} elseif ( ! empty( $result->status ) && ! empty( $result->data ) ) {
			return $result->data;
		} elseif ( property_exists( $result, 'message' ) ) {
			throw new Exception( $result->message );
		}

		throw new Exception( 'Something went wrong. Please try again later.' );
	}

	public function get_qr_code( $bharatpe_data ) {
		if ( '' === $this->config->token ) {
			throw new Exception( 'BharatPe for Business is not connected.' );
		}

		$response = wp_remote_get(
			'https://payments-tesseract.bharatpe.in/api/merchant/v1/downloadQr',
			[
				'body'    => json_decode( $bharatpe_data, true ),
				'headers' => $this->get_headers(),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);
		$result   = wp_remote_retrieve_body( $response );

		$result = json_decode( $result );

		if ( ! isset( $result ) ) {
			throw new Exception( 'Something went wrong. Please try again later.' );
		}

		if ( $result->status ) {
			return $result->data->url;
		} else {
			throw new Exception( $result->responseMessage, $result->responseCode );
		}
	}

	public function get_transaction_details( $bharatpe_data ) {
		if ( '' === $this->config->token ) {
			throw new Exception( 'BharatPe for Business is not connected.' );
		} elseif ( empty( $this->config->connection_data ) ) {
			Integration::clear_config( $this->config->config_id );
			throw new Exception( 'BharatPe for Business is not connected.' );
		}

		if ( get_transient( 'knit_pay_upi_checking_status_' . $this->config->config_id ) ) {
			return;
		}
		set_transient( 'knit_pay_upi_checking_status_' . $this->config->config_id, true, 6 );

		$response = wp_remote_get(
			'https://payments-tesseract.bharatpe.in/api/v1/merchant/transactions',
			[
				'body'    => json_decode( $bharatpe_data, true ),
				'headers' => $this->get_headers(),
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);
		$result   = wp_remote_retrieve_body( $response );

		$result = json_decode( $result );

		if ( ! isset( $result ) ) {
			throw new Exception( 'Something went wrong. Please try again later.' );
		}

		if ( true === $result->status ) {
			return $result->data->transactions;
		} elseif ( isset( $result->responseCode ) && isset( $result->responseMessage ) ) {
			if ( '401' === $result->responseCode ) {
				Integration::clear_config( $this->config->config_id );
			}
			throw new Exception( $result->responseMessage, $result->responseCode );
		}
	}

	public function get_bharatpe_connection_data() {
		$data = [
			'mode'                => 'live',
			'gateway'             => 'bharat-pe',
			'source'              => 'config',
			'amount'              => '0',
			'currency'            => 'INR',
			'knitpay_version'     => KNITPAY_VERSION,
			'knitpay_upi_version' => KNITPAY_UPI_VERSION,
			'php_version'         => PHP_VERSION,
			'website_url'         => home_url( '/' ),
			'data'                => [
				'mid'            => $this->config->merchant_id,
				'phone_number'   => $this->config->phone_number,
				'transaction_id' => '',
			],
		];

		$result = RemoteApiClient::request( $data, self::CONNECTION_TIMEOUT );

		return $result->data->bharat_pe_data;
	}

	private function get_headers() {
		return [
			'token' => $this->config->token,
		];
	}

	private function get_device_id() {
		$device_id = get_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_bharatpe_device_id', true );

		if ( empty( $device_id ) ) {
			$device_id = str_replace( '-', '', wp_generate_uuid4() );
			update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_bharatpe_device_id', $device_id );
		}

		return $device_id;
	}

	private function get_api_headers( $extra_headers = [] ) {
		return array_merge(
			[
				'Accept'       => 'application/json, text/plain, */*',
				'Content-Type' => 'application/json',
				'Referer'      => self::BASE_URL,
				'Origin'       => untrailingslashit( self::BASE_URL ),
			],
			$extra_headers
		);
	}
}
