<?php

namespace App\Support;

class Phone
{
    /**
     * Digits only, Pakistani numbers as 92XXXXXXXXXX (03.., 3.., 0092..,
     * +92..), anything else passed through. Null when too short to be a
     * real number, so blanks never match each other.
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '03') && strlen($digits) === 11) {
            $digits = '92' . substr($digits, 1);
        } elseif (str_starts_with($digits, '3') && strlen($digits) === 10) {
            $digits = '92' . $digits;
        }

        return strlen($digits) >= 7 && strlen($digits) <= 15 ? $digits : null;
    }

    /** wa.me link with an optional pre-filled message, or null without a number. */
    public static function whatsappLink(?string $phone, string $text = ''): ?string
    {
        $number = self::normalize($phone);
        if (!$number) {
            return null;
        }

        return 'https://wa.me/' . $number . ($text !== '' ? '?text=' . rawurlencode($text) : '');
    }
}
