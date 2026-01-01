<?php

namespace KnitPayUPI\Gateways\UpiQR\GpayBiz;

use KnitPay\Gateways\UpiQR\Config as Config_UPIQR;

/**
 * Title: Google Pay for Business Config
 * Copyright: 2020-2025 Knit Pay
 *
 * @author  Knit Pay
 * @version 1.8.0.0
 * @since   1.8.0.0
 */
class Config extends Config_UPIQR {
	public $merchant_id;
	public $cookies;
	public $connection_data;
	public $wiz_global_data;
}
