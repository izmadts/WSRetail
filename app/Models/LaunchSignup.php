<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A visitor who asked to hear when the store opens (Settings > Ecommerce > Coming Soon). */
class LaunchSignup extends Model
{
    protected $fillable = ['name', 'phone', 'city', 'notified_at'];

    protected $casts = ['notified_at' => 'datetime'];

    /** Digits only, with a leading 0 for Pakistani mobiles written as 92... or 3... */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '92') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (str_starts_with($digits, '3') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        return $digits;
    }
}
