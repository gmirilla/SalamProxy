<?php

namespace App\Services\Naicom\Mapping;

use Illuminate\Support\Facades\DB;

/** Read-only: one Elite customer, with the property names the mapping engine expects. */
class EliteClientSource
{
    public function find(int $partnerId): ?object
    {
        return DB::connection('Elite')->table('res_partner as x')
            ->leftJoin('res_country_state as s', 's.id', '=', 'x.state_id')
            ->where('x.id', $partnerId)
            ->select('x.id', 'x.name', 'x.firstname', 'x.lastname', 'x.is_company', 'x.gender', 'x.dob',
                'x.x_national_Id_number', 'x.bvn', 'x.x_cac', 'x.email', 'x.phone', 'x.mobile', 's.code as state_code')
            ->first();
    }
}
