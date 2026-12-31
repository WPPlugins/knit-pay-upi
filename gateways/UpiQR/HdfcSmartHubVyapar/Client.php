<?php

namespace KnitPayUPI\Gateways\UpiQR\HdfcSmartHubVyapar;

use Exception;
use KnitPayUPI\Gateways\UpiQR\RemoteApiClient;
use Zxing\QrReader;
use Pronamic\WordPress\DateTime\DateTime;

/**
 * Title: HDFC SmartHub Vyapar Client
 * Copyright: 2020-2026 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.4.0.0
 * @since   1.4.0.0
 */
class Client {
	const CONNECTION_TIMEOUT = 10;
	
	private $device_id;
	private $session_id;
	private $pin;
	private $tid;
	private $phone_number;
	private $app_version;
	private $config_id;
	private $encryption_key;

	public function __construct( Config $config ) {
		$this->device_id     = $config->device_id;
		$this->session_id    = $config->session_id;
		$this->pin           = $config->pin;
		$this->tid           = $config->tid;
		$this->phone_number  = $config->phone_number;
		$this->app_version   = $config->app_version;
		$this->config_id     = $config->config_id;
		$this->encryption_key = $config->encryption_key;
	}

	private function get_endpoint() {
		return 'https://hdfcmmp.mintoak.com';
	}
	
	public function validate_user() {
		$path = '/OneAppAuth/v3/ValidateUser';
		
		$data = [
			'loginId'        => $this->phone_number,
			'appVersion'     => $this->app_version,
			'devicePlatform' => 'android',
		];
		
		$headers = [ 'deviceid' => $this->device_id ];

		$response = $this->hdfc_post( $path, $data, $this->encryption_key, $headers );

		$this->session_id = $response->sessionId;
		update_post_meta( $this->config_id, '_pronamic_gateway_upi_qr_hdfc_smarthub_session_id', $response->sessionId );

		return $response;
	}

	public function verify_otp( $otp ) {
		$path = '/OneAppAuth/VerifyOTP';
		
		$data = [
			'loginId' => $this->phone_number,
			'otp'     => $otp,
		];
		
		$response = $this->hdfc_post( $path, $data, $this->encryption_key );
		if ( 'Success' === $response->status ) {
			return $this->verify_pin();
		}
		
		return $response;
	}
	
	public function verify_pin() {
		$path = '/OneAppAuth/VerifyPin';
		
		$data = [
			'loginId'  => $this->phone_number,
			'authType' => 'mPin',
			'mPin'     => $this->pin,
		];

		$response = $this->hdfc_post( $path, $data, $this->encryption_key );
		return $response;
	}
	
	public function init_qr_pay( $data, $encryption_key_data = null ) {
		$path = '/HDFC/OneApp/QRPay';

		$qr_image = $this->hdfc_post( $path, $data, $encryption_key_data, [], true );

		try {
			$qr_code = new QrReader( $qr_image->data, QrReader::SOURCE_TYPE_BLOB, false );

			$qr_text = $qr_code->text();
		  
			// Decoding EMV QR string
			$qr_data = self::decode_emv_qr( $qr_text );
		} catch ( \InvalidArgumentException $e ) {
			throw new \InvalidArgumentException( 'Error occured while reading QR: ' . $e->getMessage() );
		}
		
		return (object) [
			'qr_text'            => $qr_text,
			'mTxnid'             => $qr_data['62']['05'],
			'encryption_key_data' => $qr_image->encryption_key_data,
		];
	}

	public function init_upi_collect( $data, $encryption_key_data = null ) {
		$path = '/HDFC/OneApp/UPICollect';

		$this->validate_vpa( $data, $encryption_key_data );
		$response = $this->hdfc_post( $path, $data, $encryption_key_data, [], true );

		return (object) [
			'mTxnid'             => $response->mTxnid,
			'encryption_key_data' => $response->encryption_key_data,
		];
	}

	public function init_sms_pay( $data, $encryption_key_data = null ) {
		$path = '/HDFC/payment/link-pay';

		$response = $this->hdfc_post( $path, $data, $encryption_key_data, [], true );

		return (object) [
			'mTxnid'             => $response->mTxnid,
			'encryption_key_data' => $response->encryption_key_data,
		];
	}

	private function validate_vpa( $data, $encryption_key_data = null ) {
		$path = '/HDFC/V9/ValidateVPA';

		$data = [
			'vpa'        => $data['payerVpa'],
			'terminalId' => $this->tid,
		];

		try {
			$response = $this->hdfc_post( $path, $data, $encryption_key_data, [], true );
		} catch ( Exception $e ) {
			if ( str_contains( $e->getMessage(), 'UPI ID not available' ) ) {
				throw new Exception( 'UPI ID not available.' );
			}
			throw new Exception( $e->getMessage() );
		}

		return $response;
	}
	
	public function get_user_terminal_info() {
		$path = '/HDFC360/user-terminal-info';
		
		$data = (object) [];
		
		$response = $this->hdfc_post( $path, $data, $this->encryption_key, [], true );
		
		return $response;
	}
	
	
	public function get_mini_statement( $encryption_key_data = null ) {
		$path = '/HDFC360/OneApp/V3/merchant-txn-detail';

		$data = [
			'tidList'     => [ $this->tid ],
			'type'        => 'terminal',
			'serviceType' => 'miniStatement',
			'count'       => '10',
		];

		$response = $this->hdfc_post( $path, $data, $encryption_key_data, [], true );

		return $response;
	}
	
	public function get_transaction_details( $start_date, $encryption_key_data = null ) {
		// Fetching last 10 transactions (failed, pending, void, success).
		$mini_statements = $this->get_mini_statement( $encryption_key_data );

		$path = '/HDFC360/OneApp/V3/merchant-txn-detail';

		$start_date = $start_date->get_local_date()->format( 'Y-m-d' );
		$end_data   = ( new DateTime() )->get_local_date()->format( 'Y-m-d' );

		$data = [
			'tidList'   => [ $this->tid ],
			'type'      => 'terminal',
			'txnsType'  => [ 'SaleSuccess' ],
			'startDate' => $start_date,
			'endDate'   => $end_data,
			'count'     => '100',
		];

		$response = $this->hdfc_post( $path, $data, $encryption_key_data, [], true );

		// Merging all successful transactions with mini statement trasnactions.
		if ( is_array( $mini_statements->transactionParams ) && is_array( $response->transactionParams ) ) {
			$merged = array_merge( $mini_statements->transactionParams, $response->transactionParams );
			$unique = array_intersect_key( $merged, array_unique( array_map( 'serialize', $merged ) ) );
			$unique = array_values( $unique );

			// Sort by sortTime in descending order.
			usort(
				$unique,
				function ( $a, $b ) {
					return ( $b->sortTime ?? 0 ) <=> ( $a->sortTime ?? 0 );
				}
			);

			$response->transactionParams = $unique;
		}
		
		return $response;
	}
	
	private function hdfc_post( $path, $data, $encryption_key_data = null, $headers = [], $allow_retry = false ) {
		if ( isset( $encryption_key_data ) && property_exists( $encryption_key_data, 'encryption_key' ) ) {
			$encryption_key           = $encryption_key_data->encryption_key;
			$encrypted_encryption_key = $encryption_key_data->encrypted_encryption_key;
		} else {
			$encryption_key_response = $this->encrypt_key_rapid();

			$encryption_key_data = $encryption_key_response->encryption_key;

			$encryption_key           = $encryption_key_data->encryption_key;
			$encrypted_encryption_key = $encryption_key_data->encrypted_encryption_key;
		}
		$encryption_key = base64_decode( $encryption_key );
		$aesiv          = random_bytes( 16 );

		$payload   = $this->encrypt( wp_json_encode( $data ), $encryption_key, $aesiv );
		$body_data = [
			'KEY'     => $encrypted_encryption_key,
			'IV'      => base64_encode( $aesiv ),
			'PAYLOAD' => $payload,
		];

		$headers = wp_parse_args(
			$headers,
			$this->get_request_headers()
		);

		$response = wp_remote_post(
			$this->get_endpoint() . $path,
			[
				'body'    => wp_json_encode( $body_data ),
				'headers' => $headers,
				'timeout' => self::CONNECTION_TIMEOUT,
			]
		);

		if ( is_wp_error( $response ) ) {
			throw new Exception( 'Could not connect to HDFC SmartHub Vyapar. Please try again after some time.' );
		}

		$response_code = wp_remote_retrieve_response_code( $response );

		if ( 401 === $response_code && $allow_retry ) {
			// Refresh access token.
			$this->refresh_session();

			$headers = wp_parse_args(
				$this->get_request_headers(),
				$headers
			);

			return $this->hdfc_post( $path, $data, $encryption_key_data, $headers );
		}

		if ( $response_code >= 400 ) {
			if ( 403 === $response_code ) {
				throw new Exception( 'HDFC SmartHub Vyapar blocked this request (HTTP 403). This usually happens when the server is outside India or the IP is temporarily restricted. Please try again after some time from an India-based server.' );
			}

			throw new Exception( 'HDFC SmartHub Vyapar request failed (HTTP ' . $response_code . '). Please try again after some time.' );
		}

		$result = wp_remote_retrieve_body( $response );
		
		if ( ! isset( $result ) ) {
			throw new Exception( 'Something went wrong. Please try again later.' );
		}
		
		$result_data = json_decode( $result );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			// If not json, then try to decrypt.
			$decrypted_data = $this->decrypt( $result, $encryption_key, $aesiv );

			if ( $decrypted_data ) {
				$result_data = json_decode( $decrypted_data );
			} else {
				return (object) [
					'data'               => $result, 
					'encryption_key_data' => $encryption_key_data,
				];
			}
		}

		if ( ! isset( $result_data ) || ! isset( $result_data->status ) ) {
			throw new Exception( 'Something went wrong. Please try again later.' );
		} elseif ( 'Failed' === $result_data->status ) {
			if ( isset( $result_data->respMsg ) ) {
				$error = $result_data->respMsg;
			} elseif ( isset( $result_data->respMessage ) ) {
				$error = $result_data->respMessage;
			} elseif ( isset( $result_data->statusMessage ) ) {
				$error = $result_data->statusMessage;
			} else {
				$error = $result_data->message;
			}
			
			throw new Exception( $error );
		} elseif ( 'Success' !== $result_data->status && 'InProgress' !== $result_data->status ) {
			throw new Exception( $result_data->error, $result_data->status );
		} else {
			$result_data->encryption_key_data = $encryption_key_data;
			return $result_data;
		}
	}

	private function refresh_session() {
		$session_data = $this->validate_user();

		if ( 'Success' === $session_data->status ) {
			if ( 'OTP Sent' === trim( $session_data->respMessage ) ) {
				Integration::clear_config( $this->config_id );
				throw new Exception( 'HDFC SmartHub Vyapar is not connected' );
			}

			$this->verify_pin();
		}
	}

	private function get_request_headers() {
		return [
			'sessionid'    => $this->session_id,
			'content-type' => 'application/json',
		];
	}

	public function encrypt_key_rapid( $data = [], $return_charge_id = false ) {
		$data = wp_parse_args(
			$data,
			[
				'gateway'             => 'hdfc-smart-hub-vyapar',
				'knitpay_version'     => KNITPAY_VERSION,
				'knitpay_upi_version' => KNITPAY_UPI_VERSION,
				'php_version'         => PHP_VERSION,
				'website_url'         => home_url( '/' ),
				'source'              => 'config',
				'amount'              => '0',
				'currency'            => 'INR',
				'mode'                => 'live',
				'data'                => [],
			]
		);

		$result = RemoteApiClient::request( $data, self::CONNECTION_TIMEOUT );

		if ( version_compare( $result->data->hdfc_smarthub_data->app_version, $this->app_version, '>' ) ) {
			$this->app_version = $result->data->hdfc_smarthub_data->app_version;
			update_post_meta( $this->config_id, '_pronamic_gateway_upi_qr_hdfc_smarthub_app_version', $this->app_version );
		}

		$this->encryption_key = $result->data->hdfc_smarthub_data->encryption_key;
		update_post_meta( $this->config_id, '_pronamic_gateway_upi_qr_hdfc_smarthub_encryption_key', $this->encryption_key );

		return $return_charge_id ? $result : $result->data->hdfc_smarthub_data;
	}
	
	/**
	 * Decode an EMV QR code string into a structured associative array.
	 *
	 * EMV QR codes use Tag-Length-Value (TLV) format where each field has:
	 * - Tag (2 chars): field ID
	 * - Length (2 chars): number of characters in the value
	 * - Value: the actual data
	 *
	 * Some tags contain nested TLV structures and are parsed recursively.
	 *
	 * @param string $data  The TLV string to parse.
	 * @param int    $index Current position in the string (by-reference, advances as we parse).
	 *                      Defaults to 0 for the initial call; passed by nested calls.
	 * @return array Parsed TLV structure keyed by tag ID.
	 */
	public static function decode_emv_qr( $data, &$index = 0 ) {
		$parsed       = [];
		$nested_tags  = [ '26', '27', '29', '31', '62' ];

		while ( $index < strlen( $data ) ) {
			$id    = substr( $data, $index, 2 );
			$len   = intval( substr( $data, $index + 2, 2 ) );
			$value = substr( $data, $index + 4, $len );

			if ( in_array( $id, $nested_tags, true ) ) {
				$nested_index   = 0;
				$parsed[ $id ] = self::decode_emv_qr( $value, $nested_index );
			} else {
				$parsed[ $id ] = $value;
			}

			$index += 4 + $len;
		}

		return $parsed;
	}
	
	private function encrypt( $data, $key, $iv ) {
		$tag = '';

		$encrypted = openssl_encrypt( $data, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );

		return base64_encode( $encrypted . $tag );
	}
	
	private function decrypt( $data, $key, $iv ) {
		$data = base64_decode( $data );
		$tag  = substr( $data, strlen( $data ) - 16 );
		$data = substr( $data, 0, strlen( $data ) - 16 );

		try {
			return openssl_decrypt( $data, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		} catch ( \Exception $e ) {
			throw new Exception( 'Response Decryption Failed.' );
		}
	}
}
