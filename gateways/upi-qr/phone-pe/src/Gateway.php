<?php
namespace KnitPayUPI\Gateways\UpiQR\PhonePe;

use KnitPayUPI\Gateways\UpiQR\Gateway as UPI_Gateway;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use Exception;

/**
 * Title: PhonePe Business Gateway
 * Copyright: 2020-2025 Knit Pay
 *
 * @author Knit Pay
 * @version 1.2.0.0
 * @since 1.2.0.0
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
		parent::__construct( $config );

		$this->api = new API( $config );

		$this->merchant_verified = true; // TODO: Implement merchant verification logic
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

		// Check connection.
		$this->refresh_token();

		$result = $this->get_gateway_data(
			$payment,
			[
				'phonepe_type'     => 'status',
				'current_user_mid' => $this->config->group_value,
			]
		);

		$payment->set_meta( 'phonepe_status_cs', $result->data->phonepe_data );
		$payment->set_meta( 'kpp_charge_id', $result->id );
	}

	/**
	 * Update status of the specified payment.
	 *
	 * @param Payment $payment
	 *            Payment.
	 */
	public function update_status( Payment $payment ) {
		parent::update_status( $payment );

		if ( '' === $this->config->refresh_token ) {
			throw new Exception( 'PhonePe for Business is not connected' );
		}

		if ( time() > $this->config->expires_at ) {
			$this->refresh_token();
		}

		$transaction_data = $this->api->get_transaction_details( $payment->get_transaction_id(), $payment->get_meta( 'phonepe_status_cs' ) );

		if ( property_exists( $transaction_data, 'paymentState' ) ) {
			if ( $transaction_data->amount !== $payment->get_total_amount()->get_minor_units()->to_int() ) {
				$payment->set_status( PaymentStatus::FAILURE );
				return;
			}
			
			if ( Statuses::COMPLETED === $transaction_data->paymentState ) {
				$payment->set_transaction_id( $transaction_data->utr );
			} else {
				$this->expire_old_upi_payment( $payment );
			}
			
			$payment->set_status( Statuses::transform( $transaction_data->paymentState ) );
			$payment->add_note( '<strong>PhonePe Response:</strong><br><pre>' . print_r( $transaction_data, true ) . '</pre><br>' );
		} else {
			$this->expire_old_upi_payment( $payment );
		}
	}

	private function refresh_token() {
		if ( '' === $this->config->refresh_token ) {
			throw new Exception( 'PhonePe for Business is not connected' );
		}

		try {
			$token_data = $this->api->refresh_token();
		} catch ( Exception $e ) {
			if ( false !== strpos( $e->getMessage(), 'Authorization failed' ) ) {
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_device_fingerprint' );
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_fingerprint' );
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_refresh_token' );
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_token' );
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_expires_at' );
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_user_group_id' );
				delete_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_group_value' );
			}

			// TODO send warning email to WordPress Admin.

			throw $e;
		}

		if ( $this->config->refresh_token !== $token_data->refreshToken ) {
			update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_refresh_token', $token_data->refreshToken );
			update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_token', $token_data->token );
			update_post_meta( $this->config->config_id, '_pronamic_gateway_upi_qr_phonepe_expires_at', $token_data->expiresAt - 900 );
		}
	}
}
