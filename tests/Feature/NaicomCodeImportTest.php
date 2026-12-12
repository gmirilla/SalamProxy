<?php

namespace Tests\Feature;

use App\Models\NaicomCodeMap;
use App\Services\Naicom\Codes\CodeImporter;
use App\Services\Naicom\Codes\CodeMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class NaicomCodeImportTest extends TestCase
{
    use RefreshDatabase;

    private function import(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'codes').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        $w->getCurrentSheet()->setName('STATE CODES');
        foreach ([['CODE', 'State', 'Country'], ['', 'LAG - Lagos', 'NGA'], ['', 'FCT - Federal Capital Territory', 'NGA'], ['', '222 - NEW ONE', 'NGA']] as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->addNewSheetAndMakeItCurrent()->setName('VEHICLE BRANDS');
        foreach ([['Brand Code', 'Description'], [1, 'Toyota']] as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();
        app(CodeImporter::class)->importWorkbook($path);
        unlink($path);
    }

    public function test_codes_come_from_name_prefix_and_junk_is_dropped(): void
    {
        $this->import();
        $this->assertSame(['FCT', 'LAG'], DB::table('naicom_codes')->where('list', 'NIGERIAN_STATES')->orderBy('code')->pluck('code')->all());
    }

    public function test_matching_leaves_unknowns_for_review_and_keeps_manual_edits(): void
    {
        $this->import();
        $m = app(CodeMatcher::class);
        $states = [(object) ['code' => 'ABJ', 'name' => 'Abuja'], (object) ['code' => 'LAG', 'name' => 'LAGOS'], (object) ['code' => 'ZZ', 'name' => 'Nowhere']];
        $this->assertSame(['matched' => 2, 'unresolved' => 1], $m->states($states));
        $this->assertSame('FCT', NaicomCodeMap::lookup('NIGERIAN_STATES', 'ABJ'));
        $this->assertNull(NaicomCodeMap::lookup('NIGERIAN_STATES', 'ZZ'));

        $this->assertSame(['matched' => 5, 'unresolved' => 2], $m->brands(['Toyota' => 3, 'TOYOTA ' => 2, 'TVS' => 2]));

        NaicomCodeMap::where('local_value', 'tvs')->update(['naicom_value' => '9']);
        $m->brands(['TVS' => 2]);
        $this->assertSame('9', NaicomCodeMap::lookup('VEHICLE_BRAND', 'tvs'));
    }

    public function test_usage_is_derived_from_product_code(): void
    {
        app(CodeMatcher::class)->usage();
        $this->assertSame('PRIVATE', NaicomCodeMap::lookup('VEHICLE_USAGE', '010101'));
        $this->assertSame('COMMERCIAL', NaicomCodeMap::lookup('VEHICLE_USAGE', '010403'));
    }
}
