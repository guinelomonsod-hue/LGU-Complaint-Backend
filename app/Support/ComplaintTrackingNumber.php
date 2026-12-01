<?php

namespace App\Support;

use Illuminate\Support\Str;

final class ComplaintTrackingNumber
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(): string
    {
        $bytes = random_bytes(10);
        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $value = '';
        foreach (str_split($bits, 5) as $chunk) {
            $value .= self::ALPHABET[bindec($chunk)];
        }

        return 'BS-' . implode('-', str_split($value, 4));
    }
}
