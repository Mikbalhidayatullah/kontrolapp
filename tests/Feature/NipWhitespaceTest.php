<?php

namespace Tests\Feature;

use App\Models\PerjadinEmployee;
use App\Models\PerjadinEntry;
use App\Models\PerjadinPaymentGroup;
use App\Models\User;
use Database\Seeders\FlightTicketSbuSeeder;
use Database\Seeders\TravelDestinationRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NipWhitespaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_and_update_clean_spaces_before_validation_and_storage(): void
    {
        $user = $this->user();
        $data = $this->account();
        $data['nip'] = '19900101 202001 1 001';
        $this->actingAs($user)->post(route('perjadin-employees.store'), $data)->assertSessionHasNoErrors();
        $employee = PerjadinEmployee::firstOrFail();
        $this->assertSame('199001012020011001', $employee->nip);
        $data['nip'] = "19910101\u{00A0}202001\u{200B}1\u{0085}\u{FEFF}002";
        $data['bank_version'] = $employee->bank_version;
        $this->put(route('perjadin-employees.update', $employee), $data)->assertSessionHasNoErrors();
        $this->assertSame('199101012020011002', $employee->fresh()->nip);
    }

    public function test_spaced_duplicate_and_invalid_nips_are_still_rejected(): void
    {
        $this->actingAs($this->user())->post(route('perjadin-employees.store'), $this->account())->assertSessionHasNoErrors();
        foreach (['19900101 202001 1 001', '19900101-202001-1-001', '19900101 202001 1 00', ['invalid']] as $nip) {
            $data = array_replace($this->account(), ['nip' => $nip]);
            $this->post(route('perjadin-employees.store'), $data)->assertSessionHasErrors('nip');
        }
        $this->assertDatabaseCount('perjadin_employees', 1);
    }

    public function test_nip_inputs_do_not_have_a_native_digit_only_pattern_or_eighteen_character_limit(): void
    {
        $this->actingAs($this->user());
        $this->assertNipInput($this->get(route('perjadin-employees.create'))->assertOk()->getContent(), 'nip');
        $employee = PerjadinEmployee::create($this->account());
        $this->assertNipInput($this->get(route('perjadin-employees.edit', $employee))->assertOk()->getContent(), 'nip');
        $this->assertNipInput($this->get(route('add-perjadin'))->assertOk()->getContent(), 'employee_nip');
        $entry = $this->entry(auth()->user());
        $response = $this->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($entry)->id]])->assertOk();
        $this->assertNipInput($response->getContent(), 'nip-'.$entry->id);
    }

    public function test_payment_json_payload_normalizes_nip_before_matching_and_grouping(): void
    {
        $user = $this->user();
        $employee = PerjadinEmployee::create($this->account());
        $first = $this->entry($user);
        $second = $this->entry($user);
        $preview = $this->actingAs($user)->post(route('perjadin-payments.confirm'), ['payment_group_ids' => [$this->group($first)->id]])->assertOk();
        $row = ['employee_id' => $employee->id, 'nip' => '19900101 202001 1 001', 'bank_version' => 0, 'bank_account_name' => 'PEGAWAI CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU'];
        $other = array_replace($row, ['nip' => "19900101\u{00A0}202001 1 001"]);
        $response = $this->post(route('perjadin-payments.export.xlsx'), ['confirmation_token' => $preview->viewData('confirmationToken'), 'confirmed' => '1', 'recipient_payload' => json_encode([$first->id => $row, $second->id => $other])])->assertDownload();
        $this->assertSame('199001012020011001', $first->fresh()->employee_nip);
        $this->assertSame('199001012020011001', $second->fresh()->employee_nip);
        $this->assertDatabaseCount('perjadin_employees', 1);
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_perjadin_cleans_spaced_nip_before_input_length_validation(): void
    {
        $user = $this->user();
        $this->seed([FlightTicketSbuSeeder::class, TravelDestinationRegionSeeder::class]);
        $this->actingAs($user)->post(route('add-perjadin.store'), [
            'category' => 'Perjadin Luar Daerah', 'funding_category_mode' => 'new', 'new_funding_category' => 'GU 1', 'skpd_name' => 'Instansi Contoh', 'executor_name' => 'PEGAWAI CONTOH',
            'employee_nip' => implode(' ', str_split('199001012020011001')), 'employee_status' => 'PNS', 'position_name' => 'Staf', 'echelon_level' => 'Non Eselon', 'grade_number' => '3', 'grade_letter' => 'A',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'assignment_number' => 'ST-CONTOH', 'assignment_date' => '2026-12-01', 'assignment_purpose' => 'Kegiatan contoh', 'destination_city' => 'Jakarta', 'signature_location' => 'Sofifi',
        ])->assertSessionHasNoErrors();
        $this->assertSame('199001012020011001', PerjadinEntry::firstOrFail()->employee_nip);
        $this->assertSame('199001012020011001', PerjadinEmployee::firstOrFail()->nip);
    }

    private function assertNipInput(string $html, string $id): void
    {
        $dom = new \DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $input = (new \DOMXPath($dom))->query('//input[@id="'.$id.'"]')->item(0);
        $this->assertNotNull($input);
        $this->assertSame('', $input->getAttribute('pattern'));
        $this->assertSame('64', $input->getAttribute('maxlength'));
    }

    private function user(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function account(): array
    {
        return ['name' => 'PEGAWAI CONTOH', 'nip' => '199001012020011001', 'bank_account_name' => 'PEGAWAI CONTOH', 'bank_account_number' => '0012345678', 'bank_name' => 'BPD MALUKU'];
    }

    private function entry(User $user): PerjadinEntry
    {
        return PerjadinEntry::unguarded(fn () => PerjadinEntry::create(['category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Instansi Contoh', 'executor_name' => 'PEGAWAI CONTOH', 'position_name' => 'Staf', 'grade' => '3A', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'assignment_number' => 'ST-CONTOH', 'assignment_date' => '2026-12-01', 'destination_city' => 'Jakarta', 'grand_total' => 100000, 'created_by' => $user->id]));
    }

    private function group(PerjadinEntry $entry): PerjadinPaymentGroup
    {
        return PerjadinPaymentGroup::create(['assignment_number' => $entry->assignment_number, 'assignment_date' => $entry->assignment_date, 'purpose' => 'Kegiatan contoh']);
    }
}
