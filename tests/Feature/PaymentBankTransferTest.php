<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\LrfkEntry;
use App\Models\PerjadinEntry;
use App\Models\PerjadinPaymentGroup;
use App\Models\User;
use App\Services\PerjadinBankTransferExcelExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class PaymentBankTransferTest extends TestCase
{
    use RefreshDatabase;

    private function entry(User $user, array $overrides = []): PerjadinEntry
    {
        return PerjadinEntry::unguarded(fn () => PerjadinEntry::create(array_replace([
            'category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Dinas Pendidikan',
            'executor_name' => 'Pegawai Contoh, SE', 'position_name' => 'Staf', 'grade' => '3A',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-03', 'assignment_number' => 'ST-BG',
            'assignment_date' => '2026-11-30', 'destination_city' => 'Jakarta',
            'grand_total' => 100000, 'created_by' => $user->id,
        ], $overrides)));
    }

    private function xml(string $path): \SimpleXMLElement
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertNotFalse(simplexml_load_string($zip->getFromName($name)), $name);
            }
        }
        $xml = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $xml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $zip->close();

        return $xml;
    }

    private function value(\SimpleXMLElement $xml, string $ref): string
    {
        $cells = $xml->xpath('//s:c[@r="'.$ref.'"]');
        if (! $cells) return '';
        $ns = $cells[0]->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return (string) ($ns->v ?? $ns->is->t);
    }

    public function test_export_matches_reference_columns_and_separates_clearing_with_correct_live_totals(): void
    {
        $user = User::factory()->create();
        $first = $this->entry($user);
        $second = $this->entry($user, ['grand_total' => 200000]);
        $employee = new PerjadinEmployee(['bank_account_name' => '=NAMA TETAP', 'bank_account_number' => '0001234567', 'bank_name' => 'BPD MALUKU']);
        $first->setRelation('employee', $employee);
        $second->setRelation('employee', $employee);
        $groups = collect([['entries' => collect([$first, $second]), 'paymentGroup' => new PerjadinPaymentGroup(['purpose' => 'Kegiatan Contoh'])]]);
        $path = app(PerjadinBankTransferExcelExporter::class)->export($groups, ['recipients' => [
            $first->id => ['account_code' => '5.1.02.04.001.00001'],
            $second->id => ['clearing' => true, 'bank_deduction' => 2900, 'account_code' => '5.1.02.04.001.00002'],
        ]]);
        try {
            $xml = $this->xml($path);
            $this->assertSame('NO.REKENING', $this->value($xml, 'C9'));
            $this->assertSame('POTONGAN BANK', $this->value($xml, 'F9'));
            $this->assertSame('KODE REK', $this->value($xml, 'I9'));
            $this->assertSame('=NAMA TETAP', $this->value($xml, 'B10'));
            $this->assertSame('0001234567', $this->value($xml, 'C10'));
            $this->assertSame('0', $this->value($xml, 'F10'));
            $this->assertSame('100000', $this->value($xml, 'G10'));
            $this->assertSame('5.1.02.04.001.00001', $this->value($xml, 'I10'));
            $this->assertSame('2900', $this->value($xml, 'F14'));
            $this->assertSame('197100', $this->value($xml, 'G14'));
            $this->assertSame('300000', $this->value($xml, 'E19'));
            $this->assertSame('297100', $this->value($xml, 'G19'));
            $this->assertSame('E10-F10', (string) $xml->xpath('//s:c[@r="G10"]/s:f')[0]);
            $this->assertEmpty($xml->xpath('//s:c[@r="B10"]/s:f'));
            $this->assertEmpty($xml->xpath('//s:f[contains(., "#REF!")]'));
            $this->assertCount(9, $xml->xpath('//s:row[@r="9"]/s:c'));
        } finally {
            unlink($path);
        }
    }

    public function test_confirmation_has_export_options_and_download_accepts_them_without_changing_trip_totals(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $group = PerjadinPaymentGroup::create(['assignment_number' => $entry->assignment_number, 'assignment_date' => $entry->assignment_date, 'purpose' => 'Kegiatan Contoh']);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        $preview->assertSee('Potongan Bank')->assertSee('Kliring')->assertSee('Kode Rekening LRFK');
        $row = ['bank_version' => 0, 'clearing' => '1', 'bank_deduction' => '2900', 'account_code' => '5.1.02.04.001.00001'];
        $response = $this->post(route('perjadin-payments.export.xlsx'), [
            'confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1',
            'recipient_payload' => json_encode([$entry->id => $row]),
        ])->assertSessionHasNoErrors()->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $xml = $this->xml($path);
            $this->assertNotEmpty($xml->xpath('//s:c[s:v="97100"]'));
        } finally {
            unlink($path);
        }
        $this->assertSame(100000, $entry->fresh()->grand_total);
        $this->assertNull($entry->fresh()->paid_at);
        $this->assertDatabaseCount('perjadin_employees', 0);
    }

    public function test_invalid_deductions_are_rejected_before_bank_updates(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $group = PerjadinPaymentGroup::create(['assignment_number' => $entry->assignment_number, 'assignment_date' => $entry->assignment_date, 'purpose' => 'Kegiatan Contoh']);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        foreach ([-1, 100001, '2.9', 'abc'] as $fee) {
            $this->post(route('perjadin-payments.export.xlsx'), [
                'confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1',
                'recipients' => [$entry->id => ['bank_version' => 0, 'bank_deduction' => $fee]],
            ])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_deduction');
        }
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_linked_lrfk_is_prefilled_and_manual_override_only_affects_download(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $account = LrfkEntry::create(['dataset_version' => 'data_olahan', 'level' => 'rekening', 'kode_rekening' => '5.1.02.04.001.00001', 'program_kegiatan' => 'Perjalanan Dinas', 'pagu_anggaran' => 1000000, 'sort_order' => 1]);
        $entry = $this->entry($user, ['lrfk_entry_id' => $account->id]);
        $group = PerjadinPaymentGroup::create(['assignment_number' => $entry->assignment_number, 'assignment_date' => $entry->assignment_date, 'purpose' => 'Kegiatan Contoh']);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        $preview->assertSee('value="5.1.02.04.001.00001"', false);
        $response = $this->post(route('perjadin-payments.export.xlsx'), [
            'confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1',
            'transfer' => ['heading' => 'REKENING SUMBER CONTOH', 'clearing_heading' => 'KLIRING CONTOH', 'date' => '2026-12-04'],
            'recipients' => [$entry->id => ['bank_version' => 0, 'account_code' => '5.1.02.04.001.00002']],
        ])->assertSessionHasNoErrors()->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $xml = $this->xml($path);
            $this->assertSame('5.1.02.04.001.00002', $this->value($xml, 'I10'));
            $this->assertSame('REKENING SUMBER CONTOH', $this->value($xml, 'A7'));
        } finally {
            unlink($path);
        }
        $this->assertSame($account->id, $entry->fresh()->lrfk_entry_id);
        $this->assertSame('5.1.02.04.001.00001', $account->fresh()->kode_rekening);
    }

    public function test_only_clearing_or_only_ordinary_entries_have_non_circular_zero_subtotals(): void
    {
        $user = User::factory()->create();
        $entry = $this->entry($user);
        $entry->setRelation('employee', null)->setRelation('lrfkEntry', null);
        $groups = collect([['entries' => collect([$entry]), 'paymentGroup' => new PerjadinPaymentGroup(['purpose' => 'Contoh'])]]);
        foreach ([false, true] as $clearing) {
            $path = app(PerjadinBankTransferExcelExporter::class)->export($groups, ['recipients' => [$entry->id => ['clearing' => $clearing]]]);
            try {
                $xml = $this->xml($path);
                foreach ($xml->xpath('//s:c[s:f]') as $cell) {
                    $ref = (string) $cell['r'];
                    $formula = (string) $cell->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main')->f;
                    $this->assertDoesNotMatchRegularExpression('/(?<![A-Z0-9])'.preg_quote($ref, '/').'(?![0-9])/', $formula);
                }
                $this->assertCount(1, $xml->xpath('//s:c[s:is/s:t="Pegawai Contoh, SE"]'));
            } finally {
                unlink($path);
            }
        }
    }

    public function test_legacy_exporter_is_still_available(): void
    {
        $path = app(\App\Services\PerjadinPaymentExcelExporter::class)->export(collect(), ['label' => 'Desember', 'year' => 2026]);
        try {
            $xml = $this->xml($path);
            $this->assertStringContainsString('DAFTAR PENERIMAAN PERJALANAN DINAS', $xml->asXML());
        } finally {
            unlink($path);
        }
    }

    public function test_bank_column_autofits_and_print_uses_normal_portrait_margins(): void
    {
        $user = User::factory()->create();
        $entry = $this->entry($user);
        $entry->setRelation('employee', new PerjadinEmployee(['bank_name' => 'BPD MALUKU']))->setRelation('lrfkEntry', null);
        $groups = collect([['entries' => collect([$entry]), 'paymentGroup' => new PerjadinPaymentGroup(['purpose' => 'Contoh'])]]);
        $path = app(PerjadinBankTransferExcelExporter::class)->export($groups);
        try {
            $xml = $this->xml($path);
            $column = $xml->xpath('//s:col[@min="4"]')[0];
            $this->assertGreaterThanOrEqual(13, (float) $column['width']);
            $this->assertSame('1', (string) $column['bestFit']);
            $margins = $xml->xpath('//s:pageMargins')[0];
            $this->assertSame('0.7', (string) $margins['left']);
            $this->assertSame('0.7', (string) $margins['right']);
            $this->assertSame('0.75', (string) $margins['top']);
            $this->assertSame('0.75', (string) $margins['bottom']);
            $page = $xml->xpath('//s:pageSetup')[0];
            $this->assertSame('portrait', (string) $page['orientation']);
            $this->assertSame('1', (string) $page['fitToWidth']);
            $zip = new ZipArchive;
            $zip->open($path);
            $types = simplexml_load_string($zip->getFromName('[Content_Types].xml'));
            $types->registerXPathNamespace('t', 'http://schemas.openxmlformats.org/package/2006/content-types');
            $this->assertNotEmpty($types->xpath('//t:Override[@PartName="/xl/theme/theme1.xml"][@ContentType="application/vnd.openxmlformats-officedocument.theme+xml"]'));
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function test_long_text_gets_taller_rows_and_long_bank_names_wrap_with_bounded_width(): void
    {
        $user = User::factory()->create();
        $entry = $this->entry($user);
        $entry->setRelation('employee', new PerjadinEmployee(['bank_name' => str_repeat('BANK PANJANG ', 7)]))->setRelation('lrfkEntry', null);
        $groups = collect([['entries' => collect([$entry]), 'paymentGroup' => new PerjadinPaymentGroup(['purpose' => str_repeat('Monitoring sekolah dan evaluasi kegiatan. ', 12)])]]);
        $path = app(PerjadinBankTransferExcelExporter::class)->export($groups);
        try {
            $xml = $this->xml($path);
            $this->assertSame('40', (string) $xml->xpath('//s:col[@min="4"]')[0]['width']);
            $this->assertGreaterThan(200, (float) $xml->xpath('//s:row[@r="10"]')[0]['ht']);
            $style = (int) $xml->xpath('//s:c[@r="D10"]')[0]['s'];
            $zip = new ZipArchive;
            $zip->open($path);
            $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
            $styles->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $alignment = $styles->xpath('//s:cellXfs/s:xf['.($style + 1).']/s:alignment')[0];
            $zip->close();
            $this->assertSame('1', (string) $alignment['wrapText']);
        } finally {
            unlink($path);
        }
    }
}
