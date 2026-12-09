<?php

namespace App\Services\Payments;

/** Paystack could not be reached or refused the request. The message is safe to log, not to show the customer. */
class PaystackException extends \RuntimeException {}
