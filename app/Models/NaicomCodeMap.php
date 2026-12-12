<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NaicomCodeMap extends Model
{
    protected $guarded = [];

    /** NAICOM code for an Elite value, or null if not mapped. */
    public static function lookup(string $list, ?string $localValue): ?string
    {
        if ($localValue === null || $localValue === '') {
            return null;
        }

        return static::query()->where('list', $list)->where('local_value', $localValue)->value('naicom_value');
    }
}
