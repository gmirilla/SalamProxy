<?php

namespace App\Services\Naicom;

use Illuminate\Support\Facades\DB;

/** Read-only, live lookup of one customer's approved policies in Elite. */
class CustomerPolicies
{
    public const LIMIT = 200;

    /** @return list<object{policy_no:?string,class:?string,product:?string,date_from:?string,date_to:?string,currency:?string,premium:mixed,vehicles:int}> */
    public function approved(int $partnerId): array
    {
        return DB::connection('Elite')->table('epgi_policy as p')
            ->leftJoin('product_category as pc', 'pc.id', '=', 'p.product_class_id')
            ->leftJoin('product_product as pp', 'pp.id', '=', 'p.product_id')
            ->leftJoin('product_template as pt', 'pt.id', '=', 'pp.product_tmpl_id')
            ->leftJoin('res_currency as cur', 'cur.id', '=', 'p.currency_id')
            ->where('p.insured_id', $partnerId)
            ->where('p.state', 'approved')
            ->select('p.policy_no', 'pc.name as class', 'pt.name as product', 'p.date_from', 'p.date_to',
                'cur.name as currency', 'p.actual_total_premium_currency as premium')
            ->selectRaw("case when pc.name::text ilike '%motor%' then (select count(*) from epgi_policy_risk r where r.policy_id = p.id) else 0 end as vehicles")
            ->orderByDesc('p.date_to')
            ->limit(self::LIMIT)
            ->get()->all();
    }
}
