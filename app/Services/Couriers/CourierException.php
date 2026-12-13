<?php

namespace App\Services\Couriers;

use RuntimeException;

/** A courier API call failed; the message is safe to show to an admin. */
class CourierException extends RuntimeException
{
}
