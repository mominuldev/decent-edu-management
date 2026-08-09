<?php

namespace App\Services\Payment;

use RuntimeException;

/** The provider refused, was unreachable, or sent something that could not be verified. */
class GatewayException extends RuntimeException {}
