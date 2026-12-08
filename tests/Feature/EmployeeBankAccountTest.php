<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\PerjadinPaymentGroup;
use App\Models\User;
use App\Services\PerjadinAccountWorkbookReader;
use App\Services\PerjadinEmployeeService;
use Database\Seeders\FlightTicketSbuSeeder;
use Database\Seeders\TravelDestinationRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class EmployeeBankAccountTest extends TestCase
{
    // Synthetic identity and account fixtures; never use the private workbook here.
    use RefreshDatabase;

    public function test_identity_search_does_not_expose_bank_data_or_auto_link_spelling_variants(): void
    {
        $user = User::factory()->create(['role' => 'verifikator', 'is_active' => true]);
        $employee = $this->employee();
        $this->actingAs($user)->getJson(route('perjadin-employees.search', ['q' => 'Contoh']))
            ->assertOk()->assertJsonPath('0.nip', $employee->nip)
            ->assertDontSee('0012345678')->assertDontSee('bank_account_number');
        $service = app(PerjadinEmployeeService::class);
        $this->assertNull($service->suggest('Muhammad Pegawai Contoh', null));
        $this->assertSame($employee->id, $service->suggest('MUHAMAD PEGAWAI CONTOH', null)?->id);
        $this->actingAs($user)->post(route('perjadin-payments.confirm'))->assertForbidden();
    }

    public function test_employee_link_requires_consent_for_a_different_name_and_nip_must_agree(): void
    {
        $employee = $this->employee();
        $service = app(PerjadinEmployeeService::class);
        try {
            $service->resolveIdentity(['employee_id' => $employee->id, 'employee_nip' => $employee->nip, 'executor_name' => 'Muhammad Pegawai Contoh']);
            $this->fail('Spelling mismatch must require consent.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('employee_link_confirmed', $e->errors());
        }
        $result = $service->resolveIdentity(['employee_id' => $employee->id, 'employee_nip' => $employee->nip, 'executor_name' => 'Muhammad Pegawai Contoh', 'employee_link_confirmed' => true]);
        $this->assertSame($employee->id, $result['employee_id']);
        $this->expectException(ValidationException::class);
        $service->resolveIdentity(['employee_id' => $employee->id, 'employee_nip' => '198001012010011001', 'executor_name' => $employee->name]);
    }

    public function test_payment_export_requires_preview_and_explicit_confirmation(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $group = $this->group($entry);
        $this->actingAs($user)->post(route('perjadin-payments.export.xlsx'), ['payment_group_ids' => [$group->id]])
            ->assertSessionHasErrors('confirmation_token');
        $response = $this->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        $response->assertSee('value="BPD MALUKU"', false);
        $token = $response->viewData('confirmationToken');
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token, 'recipients' => [$entry->id => $this->recipient()]])
            ->assertSessionHasErrors('confirmed');
        $this->assertDatabaseCount('perjadin_employees', 0);
    }

    public function test_confirmed_export_saves_account_and_keeps_executor_name_and_amounts(): void
    {
        $user = User::factory()->create(['role' => 'bendahara', 'is_active' => true]);
        $entry = $this->entry($user);
        $group = $this->group($entry);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id], 'month' => 1, 'year' => 2000])->assertOk();
        $response = $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $this->recipient()]]);
        $response->assertDownload();
        $employee = PerjadinEmployee::firstOrFail();
        $this->assertSame('0012345678', $employee->bank_account_number);
        $this->assertSame('MUHAMAD PEGAWAI CONTOH', $employee->bank_account_name);
        $this->assertSame('Muhammad Pegawai Contoh, SE', $entry->fresh()->executor_name);
        $this->assertSame(100000, $entry->fresh()->grand_total);
        $this->assertSame($employee->id, $entry->fresh()->employee_id);
        $this->assertNull($entry->fresh()->paid_at);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 1);
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('0012345678', $xml);
        $this->assertStringContainsString('Nama Pemilik Rekening', $xml);
        $this->assertStringContainsString('Nama Bank', $xml);
        $this->assertStringContainsString('Tanda Tangan', $xml);
        $this->assertSame(1, substr_count($xml, '0012345678'));
        $zip->close();
        unlink($response->baseResponse->getFile()->getPathname());
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $this->recipient()]])->assertSessionHasErrors('confirmation_token');
    }

    public function test_export_rejects_concurrent_changes_and_unreviewed_recipients(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $group = $this->group($entry);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        $entry->update(['grand_total' => 200000]);
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $this->recipient()]])->assertSessionHasErrors('confirmation_token');
        $this->assertDatabaseCount('perjadin_employees', 0);
    }

    public function test_existing_spelling_candidate_requires_explicit_link_confirmation_at_export(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = $this->entry($user);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $data = $this->recipient() + ['employee_id' => $employee->id];
        $data['bank_version'] = 0;
        unset($data['link_confirmed']);
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $data]])->assertSessionHasErrors('recipients.'.$entry->id.'.link_confirmed');
        $this->assertNull($entry->fresh()->employee_id);
    }

    public function test_import_skips_numeric_nips_and_is_idempotent_without_overwriting(): void
    {
        $this->withoutMockingConsoleOutput();
        $path = tempnam(sys_get_temp_dir(), 'account-import-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="PNS" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
        $cell = fn ($ref, $text) => '<c r="'.$ref.'" t="inlineStr"><is><t>'.$text.'</t></is></c>';
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">'.$cell('A1', 'NIP Pegawai').$cell('B1', 'Nama Pegawai').$cell('D1', 'Nama Bank').$cell('E1', 'Nomor Rekening Bank Pegawai').'</row><row r="2">'.$cell('A2', '199001012020011001').$cell('B2', 'MUHAMAD PEGAWAI CONTOH').$cell('D2', 'BPD MALUKU').$cell('E2', '0012345678').'</row><row r="3"><c r="A3"><v>1.99001012020011e17</v></c>'.$cell('B3', 'NIP TIDAK AKURAT').$cell('D3', 'BPD MALUKU').$cell('E3', '0012345679').'</row></sheetData></worksheet>');
        $zip->close();
        try {
            $this->assertSame(0, $this->artisan('perjadin:import-rekening', ['file' => $path]), Artisan::output());
            $this->assertDatabaseCount('perjadin_employees', 1);
            $this->assertSame('0012345678', PerjadinEmployee::first()->bank_account_number);
            PerjadinEmployee::first()->update(['bank_account_name' => 'NAMA TERKONFIRMASI']);
            $this->assertSame(0, $this->artisan('perjadin:import-rekening', ['file' => $path]), Artisan::output());
            $this->assertDatabaseCount('perjadin_employees', 1);
            $this->assertSame('NAMA TERKONFIRMASI', PerjadinEmployee::first()->bank_account_name);
            $archived = PerjadinEmployee::first();
            $archived->delete();
            $this->assertSame(0, $this->artisan('perjadin:import-rekening', ['file' => $path]), Artisan::output());
            $this->assertNull(PerjadinEmployee::first());
            $this->assertSame(1, PerjadinEmployee::withTrashed()->count());
            $this->assertTrue(PerjadinEmployee::withTrashed()->first()->trashed());
        } finally {
            unlink($path);
        }
    }

    public function test_bank_version_change_does_not_overwrite_the_new_account(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = $this->entry($user);
        $entry->update(['employee_id' => $employee->id, 'employee_nip' => $employee->nip]);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $employee->update(['bank_version' => 1, 'bank_account_number' => '0123456789']);
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $this->recipient() + ['employee_id' => $employee->id]]])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_version');
        $this->assertSame('0123456789', $employee->fresh()->bank_account_number);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_repeated_recipient_uses_one_account_and_one_audit_record(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $first = $this->entry($user);
        $second = $this->entry($user);
        $group = $this->group($first);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        $row = $this->recipient() + ['employee_id' => $employee->id];
        $response = $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$first->id => $row, $second->id => $row]])->assertDownload();
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 1);
        $this->assertSame($employee->id, $second->fresh()->employee_id);
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_json_recipient_payload_handles_large_forms_and_rejects_invalid_json(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $token = $preview->viewData('confirmationToken');
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token, 'confirmed' => '1', 'recipient_payload' => '{broken'])->assertSessionHasErrors('recipient_payload');
        $response = $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token, 'confirmed' => '1', 'recipient_payload' => json_encode([$entry->id => $this->recipient()])])->assertDownload();
        $this->assertSame('0012345678', PerjadinEmployee::first()->bank_account_number);
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_missing_recipients_expiry_and_incomplete_purpose_prevent_download(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $group = $this->group($entry);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertOk();
        $token = $preview->viewData('confirmationToken');
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token, 'confirmed' => '1', 'recipients' => [$entry->id + 1 => $this->recipient()]])->assertSessionHasErrors('recipients');
        $this->travel(31)->minutes();
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token, 'confirmed' => '1', 'recipients' => [$entry->id => $this->recipient()]])->assertSessionHasErrors('confirmation_token');
        $group->update(['purpose' => '']);
        $this->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$group->id]])->assertSessionHasErrors('purpose');
        $this->assertDatabaseCount('perjadin_employees', 0);
    }

    public function test_malformed_token_and_recipient_keys_return_validation_errors_not_server_errors(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $token = $preview->viewData('confirmationToken');
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token.'.expires', 'confirmed' => '1', 'recipients' => [$entry->id => $this->recipient()]])->assertSessionHasErrors('confirmation_token');
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $token, 'confirmed' => '1', 'recipients' => [$entry->id.'x' => $this->recipient()]])->assertSessionHasErrors('recipients');
    }

    public function test_invalid_old_identity_and_account_fields_do_not_crash_retry_forms(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $this->actingAs($user)->withSession(['_old_input' => ['employee_id' => [$employee->id], 'employee_nip' => ['invalid']]])->get(route('add-perjadin'))->assertOk();
        $entry = $this->entry($user);
        $preview = $this->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $row = $this->recipient();
        $row['bank_account_name'] = ['invalid'];
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $row]])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_account_name');
        $this->get(route('perjadin-payments.confirm.show', $preview->viewData('confirmationToken')))->assertOk();
    }

    public function test_workbook_reader_preserves_zero_padding_and_rejects_unsafe_numeric_accounts(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'account-reader-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="PNS" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="0000000000"/></numFmts><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="164"/></cellXfs></styleSheet>');
        $cell = fn ($ref, $text) => '<c r="'.$ref.'" t="inlineStr"><is><t>'.$text.'</t></is></c>';
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">'.$cell('A1', 'NIP Pegawai').$cell('B1', 'Nama Pegawai').$cell('D1', 'Nama Bank').$cell('E1', 'Nomor Rekening Bank Pegawai').'</row><row r="2">'.$cell('A2', '199001012020011001').$cell('B2', 'PEGAWAI').$cell('D2', 'BPD MALUKU').'<c r="E2" s="1"><v>12345678</v></c></row></sheetData></worksheet>');
        $zip->close();
        try {
            $rows = app(PerjadinAccountWorkbookReader::class)->read($path);
            $this->assertSame('0012345678', $rows[0]['bank_account_number']);
            $zip->open($path);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<v>12345678</v>', '<f>1+1</f><v>12345678</v>', $xml));
            $zip->close();
            $rows = app(PerjadinAccountWorkbookReader::class)->read($path);
            $this->assertFalse($rows[0]['account_is_safe']);
        } finally {
            unlink($path);
        }
    }

    public function test_other_institution_employee_nip_is_saved_in_add_edit_and_receipt_defaults(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->seed([FlightTicketSbuSeeder::class, TravelDestinationRegionSeeder::class]);
        $payload = ['category' => 'Perjadin Luar Daerah', 'funding_category_mode' => 'new', 'new_funding_category' => 'GU 1', 'skpd_name' => 'Dinas Lain', 'executor_name' => 'Pelaksana Dinas Lain, SE', 'employee_nip' => '198001012010011001', 'employee_status' => 'PNS', 'position_name' => 'Staf', 'echelon_level' => 'Non Eselon', 'grade_number' => '3', 'grade_letter' => 'A', 'start_date' => '2026-10-11', 'end_date' => '2026-10-12', 'assignment_number' => 'ST-NEW', 'assignment_date' => '2026-10-10', 'assignment_purpose' => 'Kegiatan pendidikan', 'destination_city' => 'Jakarta', 'signature_location' => 'Sofifi'];
        $this->actingAs($user)->post(route('add-perjadin.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $entry = PerjadinEntry::firstOrFail();
        $this->assertSame('198001012010011001', $entry->employee_nip);
        $this->assertSame('Dinas Lain', $entry->employee->institution);
        $this->get(route('perjadin.edit', $entry))->assertOk()->assertSee('value="198001012010011001"', false);
        $this->get(route('perjadin.show', $entry))->assertOk()->assertViewHas('receiptDefaults', fn ($values) => $values['recipient_nip'] === '198001012010011001');
        $payload['executor_name'] = 'Pelaksana Dinas Lain, S.Pd';
        $payload['employee_id'] = $entry->employee_id;
        $this->put(route('perjadin.update', $entry), $payload)->assertSessionHasErrors('employee_link_confirmed');
        $payload['employee_link_confirmed'] = '1';
        $this->put(route('perjadin.update', $entry), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Pelaksana Dinas Lain, S.Pd', $entry->fresh()->executor_name);
        $this->assertSame('Pelaksana Dinas Lain, SE', $entry->employee->fresh()->name);
    }

    public function test_unknown_recipients_can_export_blank_bank_cells_without_creating_employees(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $first = $this->entry($user);
        $second = $this->entry($user);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($first)->id]])->assertOk();
        $blank = ['employee_id' => '', 'nip' => '', 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $response = $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$first->id => $blank, $second->id => $blank]])->assertDownload();
        $this->assertDatabaseCount('perjadin_employees', 0);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
        $this->assertNull($first->fresh()->employee_id);
        $this->assertSame(100000, $first->fresh()->grand_total);
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $xml = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $count = 0;
        foreach ($xml->children($ns)->sheetData->row as $row) {
            $cells = $row->children($ns)->c;
            if ((string) $cells[1]->children($ns)->is->t !== $first->executor_name) {
                continue;
            }
            foreach ([16, 17, 18] as $column) {
                $this->assertSame('', (string) $cells[$column]->children($ns)->is->t);
            }
            $count++;
        }
        $this->assertSame(2, $count);
        $zip->close();
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_missing_bank_data_does_not_bypass_existing_accounts_or_allow_partial_data(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = $this->entry($user);
        $entry->update(['employee_id' => $employee->id, 'employee_nip' => $employee->nip]);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $blank = ['employee_id' => $employee->id, 'nip' => $employee->nip, 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $blank]])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_account_name');
        $blank['bank_account_name'] = 'DIISI SEBAGIAN';
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $blank]])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_account_number');
        $this->assertSame('0012345678', $employee->fresh()->bank_account_number);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
    }

    public function test_identity_only_employee_can_export_without_bank_details(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $employee->update(['bank_account_name' => null, 'bank_account_number' => null, 'bank_name' => null]);
        $entry = $this->entry($user);
        $entry->update(['employee_id' => $employee->id, 'employee_nip' => $employee->nip]);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $blank = ['employee_id' => $employee->id, 'nip' => $employee->nip, 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $response = $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $blank]])->assertDownload();
        $this->assertNull($employee->fresh()->bank_account_number);
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_blank_export_still_checks_an_existing_nip_when_payload_nip_is_empty(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = $this->entry($user);
        $entry->update(['employee_nip' => $employee->nip]);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $blank = ['employee_id' => '', 'nip' => '', 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipient_payload' => json_encode([$entry->id => $blank])])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_account_name');
    }

    public function test_same_nip_cannot_mix_blank_and_filled_bank_rows_in_one_export(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $first = $this->entry($user);
        $second = $this->entry($user);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($first)->id]])->assertOk();
        $blank = array_replace($this->recipient(), ['bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => '']);
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$first->id => $blank, $second->id => $this->recipient()]])->assertSessionHasErrors('recipients.'.$second->id.'.nip');
        $this->assertDatabaseCount('perjadin_employees', 0);
    }

    public function test_blank_export_rejects_an_unlinked_exact_name_in_archives(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = $this->entry($user);
        $entry->update(['executor_name' => $employee->name]);
        $employee->delete();
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $blank = ['employee_id' => '', 'nip' => '', 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $blank]])->assertSessionHasErrors('recipients.'.$entry->id.'.nip');
    }

    public function test_unrelated_identity_cannot_suppress_an_exact_name_stored_account(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $entry = $this->entry($user);
        $entry->update(['executor_name' => $employee->name]);
        $other = PerjadinEmployee::create(['name' => 'PEGAWAI LAIN', 'nip' => '199101012020011002']);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $blank = ['employee_id' => $other->id, 'nip' => $other->nip, 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$entry->id => $blank]])->assertSessionHasErrors('recipients.'.$entry->id.'.bank_account_name');
    }

    public function test_linked_identity_cannot_mix_blank_and_filled_rows_when_posted_nip_is_cleared(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = $this->employee();
        $employee->update(['bank_account_name' => null, 'bank_account_number' => null, 'bank_name' => null]);
        $first = $this->entry($user);
        $second = $this->entry($user);
        foreach ([$first, $second] as $entry) {
            $entry->update(['employee_id' => $employee->id]);
        }
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($first)->id]])->assertOk();
        $blank = ['employee_id' => $employee->id, 'nip' => '', 'bank_version' => 0, 'bank_account_name' => '', 'bank_account_number' => '', 'bank_name' => ''];
        $filled = $this->recipient() + ['employee_id' => $employee->id];
        $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipients' => [$first->id => $blank, $second->id => $filled]])->assertSessionHasErrors('recipients.'.$second->id.'.nip');
        $this->assertDatabaseCount('perjadin_employee_bank_changes', 0);
        $this->assertNull($employee->fresh()->bank_account_number);
    }

    private function employee(): PerjadinEmployee
    {
        return PerjadinEmployee::create(['nip' => '199001012020011001', 'name' => 'MUHAMAD PEGAWAI CONTOH', 'bank_account_name' => 'MUHAMAD PEGAWAI CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU']);
    }

    private function recipient(): array
    {
        return ['nip' => '199001012020011001', 'bank_account_name' => 'MUHAMAD PEGAWAI CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU', 'bank_version' => 0, 'link_confirmed' => '1'];
    }

    private function entry(User $user): PerjadinEntry
    {
        return PerjadinEntry::unguarded(fn () => PerjadinEntry::create(['category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Dinas Pendidikan', 'executor_name' => 'Muhammad Pegawai Contoh, SE', 'position_name' => 'Staf', 'grade' => '3A', 'start_date' => '2026-10-11', 'end_date' => '2026-10-12', 'assignment_number' => 'ST-01', 'assignment_date' => '2026-10-10', 'destination_city' => 'Jakarta', 'grand_total' => 100000, 'created_by' => $user->id]));
    }

    private function group(PerjadinEntry $entry): PerjadinPaymentGroup
    {
        return PerjadinPaymentGroup::create(['assignment_number' => $entry->assignment_number, 'assignment_date' => $entry->assignment_date, 'purpose' => 'Kegiatan pendidikan']);
    }
}
