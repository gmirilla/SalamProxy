<?php

namespace App\Support;

/** Masks values in a nested array, keeping the shape so payloads stay readable. */
class PiiMasker
{
    public static function mask(mixed $data): mixed
    {
        if (is_array($data)) {
            return array_map(fn ($v) => self::mask($v), $data);
        }
        if (is_string($data) && $data !== '') {
            $keep = min(2, intdiv(mb_strlen($data), 4));

            return mb_substr($data, 0, $keep).str_repeat('•', max(mb_strlen($data) - $keep, 1));
        }

        return is_scalar($data) && ! is_bool($data) ? '••••' : $data;
    }
}
