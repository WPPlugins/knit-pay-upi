<?php

namespace KnitPayUPI\Gateways\UpiQR\BharatPe;

use KnitPay\Gateways\UpiQR\Config as Config_UPIQR;

/**
 * Title: BharatPe Config
 * Copyright: 2020-2026 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.6.1.0
 * @since   1.3.0.0
 */
class Config extends Config_UPIQR {
	public $integration_mode;
	public $merchant_id;
	public $token;
	public $payment_status_mode;
	public $connection_data;

	public $csrf_token;
	public $bharatpe_session;
	public $xsrf_token;
	public $uuid;
	public $phone_number;
}
