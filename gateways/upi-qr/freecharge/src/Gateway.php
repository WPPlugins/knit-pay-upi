<?php
namespace KnitPayUPI\Gateways\UpiQR\Freecharge;

use KnitPay\Gateways\UpiQR\Gateway as UPI_Gateway;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use Pronamic\WordPress\Pay\Payments\PaymentStatus as Core_Statuses;
use Exception;

/**
 * Title: FreeCharge Gateway
 * Copyright: 2020-2025 Knit Pay
 *
 * @author Knit Pay
 * @version 1.7.0.0
 * @since 1.7.0.0
 */
class Gateway extends UPI_Gateway {
	private $api;

	/**
	 * Constructs and initializes an UPI QR gateway
	 *
	 * @param Config $config
	 *            Config.
	 */
	public function __construct( Config $config ) {
		// Supported features.
		$this->supports = [
			'payment_status_request',
		];
		
		$this->api = new API( $config );
		
		$this->config = $config;
		parent::__construct( $config );

		$this->enable_polling = true;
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
		try {
			$this->api->check_connection();
		} catch ( Exception $e ) {
			throw new Exception( $e->getMessage() );
		}

		try {
			$knit_pay_upi_data         = $this->knit_pay_upi_data( $payment );
			$knit_pay_upi_data['data'] =
			wp_parse_args(
				$knit_pay_upi_data['data'],
				[
					'request_type'   => 'transaction_history',
					'transaction_id' => $payment->get_transaction_id(),
				]
			);
			
			$result = $this->api->get_request_data_rapid( $knit_pay_upi_data, true );

			$payment->set_meta( 'freecharge_data', $result->data->freecharge_data );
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
	 * @param Payment $payment
	 *            Payment.
	 */
	public function update_status( Payment $payment ) {
		if ( Core_Statuses::SUCCESS === $payment->get_status() ) {
			return;
		}

		if ( array_key_exists( 'status', $_REQUEST ) ) {
			$payment_status = sanitize_text_field( $_REQUEST['status'] );
			if ( 'Expired' === $payment_status || 'Cancelled' === $payment_status ) {
				$payment->set_status( $payment_status );
				return;
			}
		}

		$transaction_history = $this->api->get_transaction_history( $payment->get_meta( 'freecharge_data' ) );

		if ( empty( $transaction_history->globalTransactions ) ) {
			return;
		}
		
		$found_transaction = (object) [];
		foreach ( $transaction_history->globalTransactions as $transaction ) {
			$payment_information_details = $transaction->billerInfo->billerMetaData[1]->sectionDetails;
			foreach ( $payment_information_details as $detail ) {
				if ( 'Comments' === $detail->name ) {
					if ( $detail->value === $payment->get_transaction_id() ) {
						$found_transaction = $transaction;
						break 2;
					}
					continue 2;
				}
			}
		}

		if ( property_exists( $found_transaction, 'txnDetails' ) ) {
			$txn_details     = $found_transaction->txnDetails;
			$expected_amount = floatval( $payment->get_total_amount()->number_format( null, '.', '' ) );
			if ( floatval( $txn_details->amount ) !== $expected_amount ) {
				$payment->set_status( Core_Statuses::FAILURE );
				return;
			}
			
			if ( Statuses::SUCCESS !== $txn_details->status ) {
				$this->expire_old_upi_payment( $payment );
			}
			
			$payment->set_status( Statuses::transform( $txn_details->status ) );
			
			if ( Core_Statuses::OPEN !== $payment->get_status() ) {
				$payment->add_note( '<strong>FreeCharge Response:</strong><br><pre>' . print_r( $found_transaction, true ) . '</pre><br>' );
			}
		} else {
			$this->expire_old_upi_payment( $payment );
		}
	}
}
