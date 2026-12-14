<?php

namespace App\Console\Commands;

use App\Services\Naicom\CustomerGapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NaicomRefreshDataGaps extends Command
{
    protected $signature = 'naicom:refresh-data-gaps';

    protected $description = 'Rebuild the "needs customer data" queue from approved Elite policies of every class (read-only on Elite)';

    public function handle(CustomerGapBuilder $builder): int
    {
        $elite = DB::connection('Elite');
        $per = $elite->table('epgi_policy as p')
            ->join('product_category as pc', 'pc.id', '=', 'p.product_class_id')
            ->leftJoin('epgi_policy_risk as r', function ($j) {
                $j->on('r.policy_id', '=', 'p.id')->whereRaw("pc.name::text ilike '%motor%'");
            })
            ->where('p.state', 'approved')
            ->groupBy('p.insured_id')
            ->selectRaw('p.insured_id, count(distinct p.id) as policies, count(r.id) as vehicles, string_agg(distinct pc.name::text, \',\') as classes, min(case when p.date_to >= current_date then p.date_to end) as next_expiry');

        $rows = $elite->table('res_partner as x')
            ->joinSub($per, 'm', 'm.insured_id', '=', 'x.id')
            ->leftJoin('res_country_state as s', 's.id', '=', 'x.state_id')
            ->select('x.id', 'x.name', 'x.firstname', 'x.lastname', 'x.is_company', 'x.gender', 'x.dob',
                'x.x_national_Id_number', 'x.bvn', 'x.x_cac', 'x.email', 'x.phone', 'x.mobile',
                's.code as state_code', 'm.vehicles', 'm.next_expiry', 'm.policies', 'm.classes')
            ->orderBy('x.id')->cursor();

        $this->info('Customers needing data: '.$builder->rebuild($rows));

        return self::SUCCESS;
    }
}
