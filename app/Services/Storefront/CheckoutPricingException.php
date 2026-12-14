<?php

namespace App\Services\Storefront;

/** A cart line that can't be ordered; the message is safe to show the shopper. */
class CheckoutPricingException extends \RuntimeException
{
}
