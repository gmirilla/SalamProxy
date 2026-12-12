<?php

namespace App\Console\Commands;

use App\Services\Naicom\Mapping\ClientMapper;
use App\Services\Naicom\Preflight\ClientPreflight;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NaicomPreflightClients extends Command
{
    protected $signature = 'naicom:preflight-clients {--class=Motor : product_category name} {--limit=0 : max insureds (0 = all)}';

    protected $description = 'Read-only: validate Elite insureds against NAICOM client rules. Prints aggregate counts only (no PII).';

    public function handle(ClientMapper $mapper, ClientPreflight $pre): int
    {
        $q = DB::connection('Elite')->table('res_partner as p')
            ->whereIn('p.id', function ($s) {
                $s->select('pol.insured_id')->from('epgi_policy as pol')
                    ->join('product_category as pc', 'pc.id', '=', 'pol.product_class_id')
                    ->where('pol.state', 'approved')
                    ->whereRaw('pc.name::text ilike ?', ['%'.$this->option('class').'%']);
            })
            ->select('p.id', 'p.name', 'p.firstname', 'p.lastname', 'p.is_company', 'p.gender', 'p.dob',
                'p.x_national_Id_number', 'p.bvn', 'p.x_cac', 'p.email', 'p.phone', 'p.mobile')
            ->orderBy('p.id');
        if ($limit = (int) $this->option('limit')) {
            $q->limit($limit);
        }

        $total = $blocked = $ready = 0;
        $counts = [];
        foreach ($q->cursor() as $row) {
            $total++;
            $issues = $pre->check($mapper->map($row));
            $pre->hasErrors($issues) ? $blocked++ : $ready++;
            foreach ($issues as $i) {
                $k = "{$i['severity']}: {$i['field']} {$i['code']}";
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        }
        arsort($counts);
        $this->info("Insureds checked: $total | no blocking errors: $ready | blocked: $blocked");
        $this->table(['issue', 'count'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());

        return self::SUCCESS;
    }
}
