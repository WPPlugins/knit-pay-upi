<?php
namespace KnitPayUPI\Gateways\UpiQR\HdfcSmartHubVyapar;

use KnitPay\Gateways\UpiQR\Gateway as UPI_Gateway;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Core\PaymentMethod;
use Pronamic\WordPress\Pay\Payments\PaymentStatus as Core_Statuses;
use Exception;
use KnitPay\Gateways\PaymentMethods;
use Pronamic\WordPress\Pay\Fields\TextField;

/**
 * Title: HDFC SmartHub Vyapar Gateway
 * Copyright: 2020-2025 Knit Pay
 *
 * @author Knit Pay
 * @version 1.4.0.0
 * @since 1.4.0.0
 */
class Gateway extends UPI_Gateway {
	private $api;

	/**
	 * Constructs and initializes an HDFC SmartHub Vyapar gateway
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

		$this->enable_polling    = true;
		$this->merchant_verified = true; // TODO: Implement merchant verification logic

		$this->register_upi_connect_payment_method();
	}

	private function register_upi_connect_payment_method() {
		$method = new PaymentMethod( PaymentMethods::UPI_COLLECT );

		$field_customer_upi_id = new TextField( 'knit_pay_customer_upi_id' );
		$field_customer_upi_id->set_label( __( 'UPI ID', 'knit-pay-lang' ) );
		$field_customer_upi_id->set_required( true );
		$field_customer_upi_id->meta_key = 'customer_upi_id';

		$method->add_field( $field_customer_upi_id );
		$this->register_payment_method( $method );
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

		if ( PaymentMethods::UPI_COLLECT === $payment->get_payment_method() ) {
			$upi_id = $payment->get_meta( 'customer_upi_id' );
			if ( empty( $upi_id ) || ! preg_match( '/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z]{2,64}$/', $upi_id ) ) {
				throw new Exception( 'Invalid UPI ID format.' );
			} elseif ( '5' !== $this->config->payment_template ) {
				throw new Exception( 'UPI Collect payment method is currently only supported with Payment Template 5.' );
			}
		}
		
		// Check connection.
		if ( '' === $this->config->tid ) {
			throw new Exception( 'HDFC SmartHub Vyapar is not connected' );
		}
		
		try {
			$knit_pay_upi_data         = $this->knit_pay_upi_data( $payment );
			$knit_pay_upi_data['data'] =
			wp_parse_args(
				$knit_pay_upi_data['data'],
				[
					'transaction_id' => $payment->get_transaction_id(),
					'tid'            => $this->config->tid,
				]
			);

			$result = $this->api->encrypt_key_rapid( $knit_pay_upi_data, true );

			$payment->set_meta( 'hdfc_smarthub_key', $result->data->hdfc_smarthub_data->encryption_key );
			$payment->set_meta( 'kpp_charge_id', $result->id );
		} catch ( Exception $e ) {
			throw new Exception( $e->getMessage() );
		}

		// Refresh Session
		$this->refresh_session();

		$hdfc_payment_data = [
			'terminalId'  => $this->config->tid,
			'amount'      => $payment->get_total_amount()->number_format( null, '.', '' ),
			'description' => $payment->get_description(),
			'appTxnid'    => $payment->get_transaction_id(),
			'pgId'        => 1,
		];

		if ( PaymentMethods::UPI_COLLECT === $payment->get_payment_method() ) {
			$hdfc_payment_data['payerVpa'] = $payment->get_meta( 'customer_upi_id' );
			$payment_resonse_data          = $this->api->init_upi_collect( $hdfc_payment_data, $payment->get_meta( 'hdfc_smarthub_key' ) );
		} else {
			$payment_resonse_data = $this->api->init_qr_pay( $hdfc_payment_data, $payment->get_meta( 'hdfc_smarthub_key' ) );

			$payment->set_meta( 'qr_text', $payment_resonse_data->qr_text );
		}

		$payment->set_transaction_id( $payment_resonse_data->mTxnid );
		$payment->set_meta( 'hdfc_smarthub_key', $payment_resonse_data->encyption_key_data );
	}
	
	public function get_upi_qr_text( $payment ) {
		return $payment->get_meta( 'qr_text' );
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

		if ( '' === $this->config->session_id ) {
			throw new Exception( 'HDFC SmartHub Vyapar is not connected' );
		}

		$check_status_count = isset( $_POST['check_status_count'] ) ? sanitize_text_field( $_POST['check_status_count'] ) : '0';
		$check_status_count = intval( $check_status_count );
		if ( $check_status_count % 3 === 0 ) {
			$transaction_data = $this->api->get_transaction_details( $payment->get_date(), $payment->get_meta( 'hdfc_smarthub_key' ) );
		} else {
			$transaction_data = $this->api->get_mini_statement( $payment->get_meta( 'hdfc_smarthub_key' ) );
		}

		if ( 'Success' !== $transaction_data->status ) {
			return;
		}
		
		$found_transaction = (object) [];
		foreach ( $transaction_data->transactionParams as $transaction ) {
			if ( $payment->get_transaction_id() === $transaction->txnid ) {
				$found_transaction = $transaction;
			}
		}
		
		if ( property_exists( $found_transaction, 'status' ) ) {
			if ( $found_transaction->amount !== $payment->get_total_amount()->number_format( null, '.', '' ) ) {
				$payment->set_status( Core_Statuses::FAILURE );
				return;
			}
			
			if ( Statuses::COMPLETED !== $found_transaction->status ) {
				$this->expire_old_upi_payment( $payment );
			}
			
			$payment->set_status( Statuses::transform( $found_transaction->status ) );
			
			if ( Core_Statuses::OPEN !== $payment->get_status() ) {
				$payment->delete_meta( 'hdfc_smarthub_key' );
				$payment->add_note( '<strong>HDFC SmartHub Response:</strong><br><pre>' . print_r( $found_transaction, true ) . '</pre><br>' );
			}
		} else {
			$this->expire_old_upi_payment( $payment );
		}
	}

	private function refresh_session() {
		try {
			$session_data = $this->api->validate_user();
		} catch ( Exception $e ) {
			throw $e;
		}
		
		if ( 'Success' === $session_data->status ) {
			if ( 'OTP Sent' === trim( $session_data->respMessage ) ) {
				Integration::clear_config( $this->config->config_id );
				throw new Exception( 'HDFC SmartHub Vyapar is not connected' );
			}
			
			update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_hdfc_smarthub_session_id', $session_data->sessionId );
			
			$this->api->verify_pin();
		}
	}
}
