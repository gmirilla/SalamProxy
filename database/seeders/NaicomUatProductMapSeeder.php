<?php

namespace Database\Seeders;

use App\Models\NaicomCodeMap;
use Illuminate\Database\Seeder;

/**
 * UAT only: NAICOM UAT test products (portal export 2026-12-10) mapped to Elite product_code.
 * Production approval codes differ; enter those through the admin panel.
 * Unclear cases are deliberately left out (see docs/naicom-data-profile.md).
 */
class NaicomUatProductMapSeeder extends Seeder
{
    public function run(): void
    {
        $map = [
            // Motor -> PR418 Motor Third Party / PR419 Motor Comprehensive
            '010101' => ['PR418', 'Motor Private Third-Party'],
            '010201' => ['PR418', 'Motor Third-Party commercial'],
            '010401' => ['PR418', 'Motorcycle Private Third-Party'],
            '010403' => ['PR418', 'Motorcycle Third-party Commercial'],
            '010501' => ['PR418', 'Motor Third Party Commercial - Truck'],
            '010102' => ['PR419', 'Motor Private Comprehensive'],
            '010202' => ['PR419', 'Motor Comprehensive commercial'],
            '010402' => ['PR419', 'Motorcycle Comprehensive Private'],
            '010404' => ['PR419', 'Motorcycle Comprehensive Commercial'],
            '010502' => ['PR419', 'Motor Comprehensive Commercial - Truck'],
        ];
        foreach ($map as $local => [$naicom, $label]) {
            NaicomCodeMap::updateOrCreate(
                ['list' => 'PRODUCT', 'local_value' => $local],
                ['naicom_value' => $naicom, 'local_label' => $label, 'notes' => 'UAT test product']
            );
        }
    }
}
