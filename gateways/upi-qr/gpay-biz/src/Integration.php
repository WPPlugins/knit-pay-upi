<?php

namespace KnitPayUPI\Gateways\UpiQR\GpayBiz;

use KnitPay\Gateways\UpiQR\Integration as UPI_Integration;
use Exception;
use KnitPay\Utils as KnitPayUtils;

/**
 * Title: Google Pay Business Integration
 * Copyright: 2020-2025 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.8.0.0
 * @since   1.8.0.0
 */
class Integration extends UPI_Integration {
	/**
	 * Construct Google Pay Business integration.
	 *
	 * @param array $args Arguments.
	 */
	public function __construct( $args = [] ) {
		$args = wp_parse_args(
			$args,
			[
				'id'          => 'gpay-biz',
				'name'        => 'UPI/QR - GPay Business (Beta)',
				'product_url' => 'https://pay.google.com/g4b',
				'provider'    => 'gpay-biz',
			]
		);

		parent::__construct( $args );
	}
	
	/**
	 * Setup gateway integration.
	 *
	 * @return void
	 */
	public function setup() {
		parent::setup();
		
		// Refresh connection to keep session active.
		add_action( 'knit_pay_upi_gpay_biz_refresh_connection', [ $this, 'refresh_connection' ], 10, 1 );
	}
	
	/**
	 * Get config.
	 *
	 * @param int $post_id Config ID.
	 * @return Config
	 */
	public function get_config( $post_id ) {
		$config = new Config();
		$config->copy_properties( parent::get_config( $post_id ) );

		$config->merchant_id     = $this->get_meta( $post_id, 'upi_qr_gpay_biz_merchant_id' );
		$config->cookies         = $this->get_meta( $post_id, 'upi_qr_gpay_biz_cookies' );
		$config->connection_data = $this->get_meta( $post_id, 'upi_qr_gpay_biz_connection_data' );
		$config->wiz_global_data = $this->get_meta( $post_id, 'upi_qr_gpay_biz_wiz_global_data' );

		$config->hide_mobile_qr  = false;
		$config->hide_pay_button = true;

		return $config;
	}

	/**
	 * Get about settings fields.
	 *
	 * @return array
	 */
	public function get_about_settings_fields( $fields ) {
		$fields = $this->get_pro_about_settings_fields( $fields );
		
		// Terms and Conditions.
		$fields[] = [
			'section'  => 'general',
			'type'     => 'custom',
			'title'    => 'Google Pay for Business Terms and Conditions',
			'callback' => function () {
				echo 'Use this integration only if you have read and agree with the <a href="https://policies.google.com/terms">Terms and Conditions</a> of Google Pay for Business.';
			},
		];
		
		return $fields;
	}

	public function get_setup_settings_fields( $fields ) {
		$fields = $this->get_login_logout_fields( $fields );
		
		// WP Cron URL.
		/*
		$fields[] = [
			'section'  => 'general',
			'title'    => \__( 'WP Cron URL', 'knit-pay-upi' ),
			'type'     => 'text',
			'classes'  => [ 'large-text', 'code' ],
			'value'    => site_url( 'wp-cron.php' ),
			'readonly' => true,
			'callback' => function () {
				echo 'We recommend setting up WP-Cron to run at least twice per hour (every 30 minutes) to help prevent session timeouts. For reliable scheduling, configure your system task scheduler to call your site\'s <code>wp-cron.php</code>. See the documentation for details.<br>' .
				'<a target="_blank" rel="noopener noreferrer" href="https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/">https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/</a>';
			},
		];*/

		unset( $fields['payment_instruction'] );
		unset( $fields['mobile_payment_instruction'] );
		unset( $fields['payment_success_status'] );
		unset( $fields['transaction_id_field'] );
		unset( $fields['hide_mobile_qr'] );
		unset( $fields['hide_pay_button'] );
		unset( $fields['merchant_category_code'] );

		return $fields;
	}

	private function get_login_logout_fields( $fields ) {
		// Connection Status.
		$config_id = KnitPayUtils::get_gateway_config_id();
		if ( ! empty( $config_id ) ) {
			$config = $this->get_config( $config_id );
		}

		// Already connected, check status.
		if ( isset( $config ) && is_array( $config->cookies ) && ! empty( $config->merchant_id ) ) {
			try {
				$api_client = new Client( $config );
				$api_client->get_merchant_details();

				$fields[] = [
					'section'  => 'general',
					'type'     => 'custom',
					'title'    => 'Connected',
					'callback' => function () {
						echo '<span class="dashicons dashicons-yes"></span>';
					},
				];
			} catch ( Exception $e ) {
				$fields[] = [
					'section'  => 'general',
					'type'     => 'custom',
					'title'    => 'Connected',
					'callback' => function () {
						echo '<span class="dashicons dashicons-no"></span>';
					},
				];
				
				$message  = '<strong>Knit Pay</strong> - The connection to GPay could not be established. Please ensure that the provided merchant ID and cookies are accurate.';
				$message .= ' ' . $e->getMessage();

				wp_admin_notice( $message, [ 'type' => 'error' ] );
				return $fields;
			}
			
			$fields = parent::get_setup_settings_fields( $fields );

			return $fields;
		}

		// Steps to Integrate.
		/*
		$fields[] = [
			'section'  => 'general',
			'type'     => 'custom',
			'title'    => 'Steps to Integrate Google Pay Business',
			'callback' => function () {
				echo '<ol><li>Token and Merchant ID can be found in the Local Storage, after login at <a target="_blank" href="https://enterprise.bharatpe.in/">https://enterprise.bharatpe.in/</a></li>
					<ul>
						<li><a target="_blank" href="https://firefox-source-docs.mozilla.org/devtools-user/storage_inspector/local_storage_session_storage/index.html">Firefox Local Storage</a></li>
						<li><a target="_blank" href="https://developer.chrome.com/docs/devtools/storage/localstorage">Chrome Local Storage</a></li>
					</ul>
					<br><li>Feel free to <a target="_blank" href="https://www.knitpay.org/contact-us/">contact us</a> if you need help in generating retrieving Merchant ID and Token</li>
				  </ol>';
			},
		];*/

		// Merchant ID.
		$fields[] = [
			'section'  => 'general',
			'meta_key' => '_pronamic_gateway_upi_qr_gpay_biz_merchant_id',
			'title'    => __( 'Merchant ID', 'knit-pay-upi' ),
			'type'     => 'text',
			'classes'  => [ 'regular-text', 'code' ],
			'required' => true,
		];

		$fields[] = [
			'section'  => 'general',
			'meta_key' => '_pronamic_gateway_upi_qr_gpay_biz_cookies',
			'title'    => __( 'Cookies', 'knit-pay-upi' ),
			'type'     => 'textarea',
			'classes'  => [ 'regular-text', 'code' ],
			'required' => true,
		];
		
		return $fields;
	}

	protected function get_supported_template_list() {
		return [
			'0' => 'Default',
			'4' => '4',
			'5' => '5',
		];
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
	
	/**
	 * Save post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function save_post( $config_id ) {
		$config = $this->get_config( $config_id );

		if ( '' !== $config->connection_data ) {
			return;
		}

		if ( ! is_array( $config->cookies ) ) {
			$cookies = KnitPayUtils::convert_cookie_string_to_wp_cookies( $config->cookies, 'google.com' );

			update_post_meta( $config_id, '_pronamic_gateway_upi_qr_gpay_biz_cookies', $cookies );
		}

		try {
			$this->get_gpay_biz_connection_data( $config_id );
			$this->save_merchant_details( $config_id );
		} catch ( Exception $e ) {
			$this->knit_pay_post_save_notice( $e->getMessage() );
			return;
		}
	}

	// Get Business Name and VPA.
	private function save_merchant_details( $config_id ) {
		$config = $this->get_config( $config_id );

		try {
			$api           = new Client( $config );
			$merchant_info = $api->get_merchant_details();
		} catch ( Exception $e ) {
			$this->knit_pay_post_save_notice( $e->getMessage() );
			return;
		}
		
		update_post_meta( $config_id, '_pronamic_gateway_upi_qr_vpa', $merchant_info['vpa'] );
		update_post_meta( $config_id, '_pronamic_gateway_upi_qr_payee_name', $merchant_info['payee_name'] );
	}

	private function get_gpay_biz_connection_data( $config_id ) {
		$config = $this->get_config( $config_id );

		try {
			$api_client               = new Client( $config );
			$gpay_biz_connection_data = $api_client->get_gpay_biz_connection_data();
		} catch ( Exception $e ) {
			$this->knit_pay_post_save_notice( $e->getMessage() );
			return;
		}

		update_post_meta( $config_id, '_pronamic_gateway_upi_qr_gpay_biz_connection_data', wp_slash( $gpay_biz_connection_data ) );

		if ( ! as_has_scheduled_action( 'knit_pay_upi_gpay_biz_refresh_connection', [ 'config_id' => $config_id ], 'knit-pay-upi' ) ) {
			\as_schedule_recurring_action(
				time(),
				300,
				'knit_pay_upi_gpay_biz_refresh_connection',
				[ 'config_id' => $config_id ],
				'knit-pay-upi'
			);
		}
	}
	
	public function refresh_connection( $config_id ) {
		try {
			$config     = $this->get_config( $config_id );
			$api_client = new Client( $config );
			$api_client->get_merchant_details();
		} catch ( Exception $e ) {
			// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Don't show error, because this might be temporary issue and it might not cause any later issue.
		}
	}

	public static function clear_config( $config_id ) {
		delete_post_meta( $config_id, '_pronamic_gateway_upi_qr_gpay_biz_connection_data' );
		delete_post_meta( $config_id, '_pronamic_gateway_upi_qr_gpay_biz_cookies' );
		delete_post_meta( $config_id, '_pronamic_gateway_upi_qr_gpay_biz_wiz_global_data' );

		delete_transient( 'knit_pay_upi_gpay_get_wiz_data_' . $config_id );
		delete_transient( 'knit_pay_upi_gpay_rotate_cookies_' . $config_id );
		
		as_unschedule_all_actions( 'knit_pay_upi_gpay_biz_refresh_connection', [ 'config_id' => $config_id ], 'knit-pay-upi' );
	}
}
