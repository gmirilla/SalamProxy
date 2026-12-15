<?php

namespace App\Console\Commands;

use App\Enums\SubmissionStatus;
use App\Models\NaicomSubmission;
use App\Services\Naicom\Mapping\EliteMotorSource;
use App\Services\Naicom\Mapping\MotorPolicyMapper;
use Illuminate\Console\Command;

class NaicomDryRunMotor extends Command
{
    protected $signature = 'naicom:dry-run-motor
        {--policy= : one policy number}
        {--limit=0 : max vehicles, newest policies first (0 = all)}
        {--save : store each payload in the ledger as a dry run (needs --policy or --limit)}';

    protected $description = 'Build NAICOM motor payloads from Elite without sending anything; report what is missing (no PII printed)';

    public function handle(EliteMotorSource $source, MotorPolicyMapper $mapper): int
    {
        if ($this->option('save') && ! $this->option('policy') && ! (int) $this->option('limit')) {
            $this->error('--save needs --policy or --limit, to avoid copying the whole book of customer data.');

            return self::FAILURE;
        }

        $mappingVersion = \App\Models\NaicomMappingProfile::active('client')->version;
        $total = $ready = $riskReady = 0;
        $counts = [];
        foreach ($source->risks($this->option('policy'), (int) $this->option('limit')) as [$policy, $risk, $partner, $covers]) {
            ['payload' => $payload, 'issues' => $issues] = $mapper->map($policy, $risk, $partner, $covers);
            $errors = array_filter($issues, fn ($i) => $i['severity'] === 'error');
            $total++;
            $errors || $ready++;
            array_filter($errors, fn ($i) => ! str_starts_with($i['field'], 'client.')) || $riskReady++;
            foreach ($issues as $i) {
                $k = "{$i['severity']}: {$i['field']} {$i['code']}";
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
            if ($this->option('save')) {
                NaicomSubmission::updateOrCreate(
                    ['idempotency_key' => "dryrun:motor:{$risk->risk_id}"],
                    [
                        'type' => 'policy_motor', 'subject_table' => 'epgi_policy_risk', 'subject_id' => $risk->risk_id,
                        'reference' => $policy->policy_no, 'status' => SubmissionStatus::Pending, 'dry_run' => true,
                        'method' => 'POST', 'endpoint' => 'v2/policy/bulk/motor/{requestId}', 'payload' => $payload, 'mapping_version' => $mappingVersion,
                        'error_message' => implode('; ', array_map(fn ($i) => "{$i['field']} {$i['code']}", $errors)) ?: null,
                    ]
                );
            }
        }

        arsort($counts);
        $this->info("Vehicles: $total | no errors: $ready | with errors: ".($total - $ready));
        $this->info("Policy and vehicle data complete (ignoring customer gaps): $riskReady");
        $this->table(['issue', 'vehicles'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());

        return self::SUCCESS;
    }
}
