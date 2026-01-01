<?php
namespace KnitPayUPI\Gateways\UpiQR\GpayBiz;

use KnitPay\Gateways\UpiQR\Gateway as UPI_Gateway;
use Pronamic\WordPress\Http\Facades\Http;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use Pronamic\WordPress\Pay\Payments\PaymentStatus as Core_Statuses;
use Exception;


/**
 * Title: Google Pay Business Gateway
 * Copyright: 2020-2025 Knit Pay
 *
 * @author Knit Pay
 * @version 1.8.0.0
 * @since 1.8.0.0
 */
class Gateway extends UPI_Gateway {
	private $client;

	/**
	 * Constructs and initializes an Google Pay Business gateway
	 *
	 * @param Config $config
	 *            Config.
	 */
	public function __construct( Config $config ) {     
		// Supported features.
		$this->supports = [
			'payment_status_request',
		];
		
		parent::__construct( $config );

		$this->merchant_verified      = true; // TODO: Implement merchant verification logic
		$this->payment_expiry_seconds = 300;
		$this->enable_polling         = true;

		$this->client = new Client( $config );
	}
	
	/**
	 * Start.
	 *
	 * @see UPI_Gateway::start()
	 *
	 * @param Payment $payment
	 *            Payment.
	 */
	public function start( Payment $payment ) {
		parent::start( $payment );
		$transaction_id = preg_replace( '/[^a-zA-Z0-9\s]/', '', $payment->get_transaction_id() );
		$payment->set_transaction_id( $transaction_id );

		// Check connection.
		$this->client->get_merchant_details();

		try {
			$knit_pay_upi_data         = $this->knit_pay_upi_data( $payment );
			$knit_pay_upi_data['data'] = wp_parse_args(
				$knit_pay_upi_data['data'],
				[
					'request_type'   => 'transaction_details',
					'mid'            => $this->config->merchant_id,
					'transaction_id' => $payment->get_transaction_id(),
				]
			);

			\KnitPayPro::check_knit_pay_pro_setup();

			$response = Http::post(
				\KNIT_PAY_UPI_RAPIDAPI_BASE_URL . 'payments/upi/request',
				[
					'body'    => wp_json_encode(
						$knit_pay_upi_data
					),
					'headers' => [
						'X-RapidAPI-Host' => \KNIT_PAY_UPI_RAPIDAPI_HOST,
						'X-RapidAPI-Key'  => get_option( 'knit_pay_pro_setup_rapidapi_key' ),
					],
				]
			);
			
			$result = $response->json();
			
			if ( '403' === (string) $response->status() ) {
				$api_link = ' https://rapidapi.com/knitpay/api/knit-pay-upi/pricing';
				throw new Exception( 'RapidAPI Error: ' . $result->message . $api_link );
			} elseif ( '200' !== (string) $response->status() ) {
				throw new Exception( 'RapidAPI Error: ' . $result->message );
			}

			$payment->set_meta( 'gpay_biz_data', $result->data->gpay_biz_data );
			$payment->set_meta( 'kpp_charge_id', $result->id );
		} catch ( Exception $e ) {
			throw new Exception( $e->getMessage() );
		}
	}

	public function get_output_fields( Payment $payment ) {
		$data = parent::get_output_fields( $payment );

		$data['tn'] = $data['tr'];

		return $data;
	}

	/**
	 * Update status of the specified payment.
	 *
	 * @param Payment $payment Payment.
	 */
	public function update_status( Payment $payment ) {
		if ( PaymentStatus::SUCCESS === $payment->get_status() ) {
			return;
		}

		if ( array_key_exists( 'status', $_REQUEST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$payment_status = sanitize_text_field( $_REQUEST['status'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'Expired' === $payment_status || 'Cancelled' === $payment_status ) {
				$payment->set_status( $payment_status );
				return;
			}
		}

		$transactions = $this->client->get_transaction_details( $payment->get_meta( 'gpay_biz_data' ) );

		$this->bulk_update_status( $transactions );
		$payment = get_pronamic_payment( $payment->get_id() );

		$this->expire_old_upi_payment( $payment );
	}

	private function bulk_update_status( $gpay_transactions ) {
		if ( empty( $gpay_transactions ) ) {
			return;
		}

		foreach ( $gpay_transactions as $transaction ) {
			if ( 'SUCCESS' !== $transaction['status'] ) {
				continue;
			}

			// Don't proceed if the transaction UTR is already linked to a payment.
			$payment = get_pronamic_payment_by_transaction_id( $transaction['utr'] );
			if ( null !== $payment ) {
				continue;
			}

			// Don't proceed if the transaction with transaction ID not found.
			$payment = get_pronamic_payment_by_transaction_id( $transaction['transaction_notes'] );
			if ( null === $payment ) {
				continue;
			}

			if ( floatval( $payment->get_total_amount()->number_format( null, '.', '' ) ) !== floatval( $transaction['amount'] ) ) {
				$payment->set_status( PaymentStatus::FAILURE );
				return;
			}

			$payment->set_transaction_id( $transaction['utr'] );

			if ( 'SUCCESS' === $transaction['status'] ) {
				$payment->set_status( Core_Statuses::SUCCESS );
			}

			//phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
			$payment->add_note( '<strong>GPay Response:</strong><br><pre>' . print_r( $transaction, true ) . '</pre><br>' );
			$payment->save();
		}
	}
}
