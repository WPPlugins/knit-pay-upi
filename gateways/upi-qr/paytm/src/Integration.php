<?php

namespace KnitPayUPI\Gateways\UpiQR\Paytm;

use Pronamic\WordPress\Pay\AbstractGatewayIntegration;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use KnitPay\Gateways\UpiQR\Integration as UPI_Integration;

/**
 * Title: PhonePe for Business Integration
 * Copyright: 2020-2024 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.0.0
 * @since   1.0.0
 */
class Integration extends UPI_Integration {
	/**
	 * Construct UPI QR integration.
	 *
	 * @param array $args Arguments.
	 */
	public function __construct( $args = [] ) {
		$args = wp_parse_args(
			$args,
			[
				'id'       => 'paytm-business',
				'name'     => 'Paytm for Business',
				'provider' => 'paytm-business',
			]
		);

		parent::__construct( $args );
	}
	
	public function get_config( $post_id ) {
		$config = new Config();
		$config->copy_properties( parent::get_config( $post_id ) );
		
		$config->mid             = $this->get_meta( $post_id, 'upi_qr_paytm_mid' );
		$config->hide_mobile_qr  = false;
		$config->hide_pay_button = true;

		return $config;
	}
	
	/**
	 * Get settings fields.
	 *
	 * @return array
	 */
	public function get_settings_fields() {
		$fields = [];

		// Prerequisite.
		$fields[] = [
			'section'  => 'general',
			'type'     => 'custom',
			'title'    => 'Prerequisite',
			'callback' => function () {
				$knit_pay_pro_setup_url = admin_url( 'admin.php?page=knit_pay_pro_setup_page' );
				$link                   = '<a target="_blank" href="' . $knit_pay_pro_setup_url . '">' . __( 'Knit Pay >> Knit Pay Pro Setup', 'knit-pay-upi' ) . '</a>';
				$message                = sprintf( __( 'Please visit the %s page to configure "Knit Pay - Pro".', 'knit-pay-upi' ), $link );

				echo '<ol><li>We rely on the third-party service provider RapidAPI for the setup of Knit Pay UPI. RapidAPI will charge you based on your monthly usage.</li>
                    	<li>Choose a plan that suits your usage. Each plan includes a certain
                    		number of free transactions. If you exceed the transaction quota,
                    		additional charges will apply for receiving extra transactions. <br> <a
                    		target="_blank"
                    		href="https://rapidapi.com/knitpay/api/knit-pay-upi/pricing">https://rapidapi.com/knitpay/api/knit-pay-upi/pricing</a></li>
                        <li>' . $message . '</li>
                    </ol>';
			},
		];

		// MID.
		$fields[] = [
			'section'  => 'general',
			'meta_key' => '_pronamic_gateway_upi_qr_paytm_mid',
			'title'    => __( 'Paytm MID', 'knit-pay-lang' ),
			'type'     => 'text',
			'classes'  => [ 'regular-text', 'code' ],
			'required' => true,
		];

		$fields = array_merge( $fields, parent::get_settings_fields() );

		unset( $fields['payment_instruction'] );
		unset( $fields['mobile_payment_instruction'] );
		unset( $fields['payment_success_status'] );
		unset( $fields['transaction_id_field'] );
		unset( $fields['hide_mobile_qr'] );
		unset( $fields['hide_pay_button'] );

		return $fields;
	}

	/**
	 * Get settings fields.
	 *
	 * @return array
	 */
	public function get_about_settings_fields( $fields ) {
		
		return $fields;
	}

	/**
	 * Get gateway.
	 *
	 * @param int $post_id Post ID.
	 * @return Gateway
	 */
	public function get_gateway( $config_id ) {
		return new Gateway( $this->get_config( $config_id ) );
	}
}
