<?php

namespace KnitPayUPI\Gateways\UpiQR\Mobikwik;

use KnitPay\Gateways\UpiQR\Config as Config_UPIQR;

/**
 * Title: MobiKwik Config
 * Copyright: 2020-2025 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.6.0.0
 * @since   1.6.0.0
 */
class Config extends Config_UPIQR {
	public $token;
	public $payment_status_mode;
}
