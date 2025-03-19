<?php

namespace KnitPayUPI\Gateways\UpiQR\Freecharge;

use Pronamic\WordPress\Pay\Core\GatewayConfig;
use KnitPay\Gateways\UpiQR\Config as Config_UPIQR;

/**
 * Title: FreeCharge Config
 * Copyright: 2020-2025 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.7.0.0
 * @since   1.7.0.0
 */
class Config extends Config_UPIQR {
	public $phone_number;
	public $cookie;
	public $otp_id;
	public $csrf_identifier;
	public $is_connected;
	
	public $config_id;
}
