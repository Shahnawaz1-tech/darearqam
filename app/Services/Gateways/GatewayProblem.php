<?php

namespace App\Services\Gateways;

use RuntimeException;

/**
 * The gateway did not answer, or not in a way that can be understood. The text
 * goes to the log, so it never holds keys or what the gateway sent.
 */
class GatewayProblem extends RuntimeException {}
