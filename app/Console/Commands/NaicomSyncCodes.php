<?php

namespace App\Console\Commands;

use App\Services\Naicom\Codes\CodeImporter;
use App\Services\Naicom\Codes\CodeMatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NaicomSyncCodes extends Command
{
    protected $signature = 'naicom:sync-codes
        {--workbook= : NAICOM codes .xlsx}
        {--currencies= : Currencies .csv}
        {--map : Also map Elite states, vehicle brands and usage (reads Elite, writes only to this app)}';

    protected $description = 'Import NAICOM code lists and match Elite values to them';

    public function handle(CodeImporter $importer, CodeMatcher $matcher): int
    {
        foreach (['workbook', 'currencies'] as $opt) {
            if (($f = $this->option($opt)) && ! is_readable($f)) {
                $this->error("Cannot read $f");

                return self::FAILURE;
            }
        }
        if ($f = $this->option('workbook')) {
            foreach ($importer->importWorkbook($f) as $list => $n) {
                $this->line("$list: $n");
            }
        }
        if ($f = $this->option('currencies')) {
            $this->line('CURRENCY: '.$importer->importCurrencies($f));
        }
        if ($this->option('map')) {
            $elite = DB::connection('Elite');
            $matcher->usage();
            $s = $matcher->states($elite->select("select s.code, s.name from res_country_state s join res_country c on c.id = s.country_id where c.code = 'NG'"));
            $this->info("States: {$s['matched']} matched, {$s['unresolved']} to review");
            $rows = $elite->select("select coalesce(nullif(r.vehicle_make_text,''), mk.name::text) as brand, count(*) as n
                from epgi_policy_risk r
                join epgi_policy p on p.id = r.policy_id
                join product_category pc on pc.id = p.product_class_id
                left join epconfig_static_code mk on mk.id = r.vehicle_make_id
                where p.state = 'approved' and pc.name::text ilike '%motor%'
                group by 1");
            $brands = [];
            foreach ($rows as $r) {
                $brands[(string) $r->brand] = (int) $r->n;
            }
            $b = $matcher->brands($brands);
            $this->info("Vehicle brands: {$b['matched']} motor risks matched, {$b['unresolved']} to review");
        }

        return self::SUCCESS;
    }
}
