<?php

namespace App\Services\Naicom\Mapping;

use Illuminate\Support\Facades\DB;

/** Read-only queries for approved motor risks in Elite. */
class EliteMotorSource
{
    /** @return iterable<array{0:object,1:object,2:object,3:array}> [policy, risk, partner, covers] */
    public function risks(?string $policyNo = null, int $limit = 0): iterable
    {
        $elite = DB::connection('Elite');
        $q = $elite->table('epgi_policy_risk as r')
            ->join('epgi_policy as p', 'p.id', '=', 'r.policy_id')
            ->join('product_category as pc', 'pc.id', '=', 'p.product_class_id')
            ->leftJoin('res_currency as cur', 'cur.id', '=', 'p.currency_id')
            ->leftJoin('epconfig_static_code as mk', 'mk.id', '=', 'r.vehicle_make_id')
            ->leftJoin('epconfig_static_code as md', 'md.id', '=', 'r.vehicle_model_id')
            ->leftJoin('epconfig_static_code as vt', 'vt.id', '=', 'r.vehicle_type_id')
            ->leftJoin('epconfig_static_code as col', 'col.id', '=', 'r.vehicle_color_id')
            ->where('p.state', 'approved')
            ->whereRaw("pc.name::text ilike '%motor%'")
            ->select('r.id as risk_id', 'r.name', 'r.chassis_no', 'r.year_of_make', 'r.total_si_currency', 'r.total_premium_currency',
                'p.id as policy_id', 'p.policy_no', 'p.product_code', 'p.date_from', 'p.date_to', 'p.create_date',
                'p.business_type', 'p.referral_partner', 'p.insured_id', 'cur.name as currency',
                'vt.name as type_name', 'col.name as color_name')
            ->selectRaw("coalesce(nullif(r.vehicle_make_text,''), mk.name::text) as make")
            ->selectRaw("coalesce(nullif(r.vehicle_model_text,''), md.name::text) as model")
            ->orderByDesc('p.id')->orderBy('r.id');
        if ($policyNo !== null) {
            $q->where('p.policy_no', $policyNo);
        }
        if ($limit > 0) {
            $q->limit($limit);
        }

        foreach ($q->get()->chunk(500) as $chunk) {
            $partners = $elite->table('res_partner as x')
                ->leftJoin('res_country_state as s', 's.id', '=', 'x.state_id')
                ->whereIn('x.id', $chunk->pluck('insured_id')->unique()->all())
                ->select('x.id', 'x.name', 'x.firstname', 'x.lastname', 'x.is_company', 'x.gender', 'x.dob',
                    'x.x_national_Id_number', 'x.bvn', 'x.x_cac', 'x.email', 'x.phone', 'x.mobile', 's.code as state_code')
                ->get()->keyBy('id');
            $covers = $elite->table('epgi_policy_risk_cover as c')
                ->leftJoin('epconfig_static_code as sc', 'sc.id', '=', 'c.cover_id')
                ->whereIn('c.policy_risk_id', $chunk->pluck('risk_id')->all())
                ->select('c.policy_risk_id', 'c.cover_id', 'sc.name as cover_name', 'c.si_lc', 'c.premium_lc')
                ->orderBy('c.id')->get()->groupBy('policy_risk_id');

            foreach ($chunk as $row) {
                yield [$row, $row, $partners[$row->insured_id] ?? (object) [], ($covers[$row->risk_id] ?? collect())->all()];
            }
        }
    }
}
