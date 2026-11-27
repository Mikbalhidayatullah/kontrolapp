<?php

namespace Tests\Feature;

use App\Models\PerjadinRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerjadinRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'verifikator'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function payload(User $receiver): array
    {
        return [
            'description' => 'SPJ bidang SMA perjalanan dinas', 'division' => 'SMA',
            'destination' => 'Jakarta', 'deliverer_name' => 'Bapak Ridwan',
            'received_on' => '2026-11-25', 'receiver_id' => $receiver->id,
            'checklist' => array_fill_keys(array_keys(PerjadinRegistration::PROOFS), 'present'),
            'notes' => '',
        ];
    }

    public function test_all_roles_can_register_and_print_without_perjadin_entries(): void
    {
        foreach (['admin', 'bendahara', 'verifikator', 'operator'] as $role) {
            $user = $this->actor($role);
            $this->actingAs($user)->get(route('perjadin-registrations.index'))->assertOk()->assertSeeText('Registrasi SPJ');
            $this->get(route('perjadin-registrations.create'))->assertOk();
            $this->post(route('perjadin-registrations.store'), $this->payload($user))->assertSessionHasNoErrors()->assertRedirect();
            $entry = PerjadinRegistration::latest('id')->first();
            $this->assertSame('ready', $entry->status);
            $this->assertSame($user->id, $entry->created_by);
            $this->get(route('perjadin-registrations.show', $entry))->assertOk();
            $this->get(route('perjadin-registrations.print', [$entry, 1]))->assertOk()->assertSeeText('Tanda Terima Berkas Asli SPJ');
        }
        $this->assertDatabaseCount('perjadin_entries', 0);
    }

    public function test_missing_documents_require_notes_and_generate_return_evidence(): void
    {
        $user = $this->actor();
        $payload = $this->payload($user);
        $payload['checklist']['boarding_pass'] = 'missing';
        $this->actingAs($user)->post(route('perjadin-registrations.store'), $payload)->assertSessionHasErrors('notes');
        $this->assertDatabaseCount('perjadin_registrations', 0);
        $payload['notes'] = 'Boarding pass pulang belum diserahkan.';
        $this->post(route('perjadin-registrations.store'), $payload)->assertSessionHasNoErrors();
        $entry = PerjadinRegistration::first();
        $this->assertSame('returned', $entry->status);
        $this->get(route('perjadin-registrations.print', [$entry, 1]))->assertOk()
            ->assertSeeText('Bukti Pemeriksaan dan Pengembalian Berkas')->assertSeeText($payload['notes']);
        $this->post(route('perjadin-registrations.handover', $entry))->assertSessionHasErrors('status');
    }

    public function test_corrections_keep_number_and_historical_print_snapshot(): void
    {
        $user = $this->actor();
        $payload = $this->payload($user);
        $payload['checklist']['hotel'] = 'missing';
        $payload['notes'] = 'Bill hotel belum ada';
        $this->actingAs($user)->post(route('perjadin-registrations.store'), $payload);
        $entry = PerjadinRegistration::first();
        $number = $entry->number;
        $this->put(route('perjadin-registrations.update', $entry), [...$this->payload($user), 'revision' => 1])->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame($number, $entry->number);
        $this->assertSame(2, $entry->revision);
        $this->assertSame('ready', $entry->status);
        $user->update(['name' => 'Nama akun berubah']);
        $this->get(route('perjadin-registrations.print', [$entry, 1]))->assertOk()->assertSeeText('Bill hotel belum ada')->assertDontSeeText('Nama akun berubah');
        $this->get(route('perjadin-registrations.print', [$entry, 2]))->assertOk()->assertSeeText('Tanda Terima Berkas Asli SPJ');
        $this->put(route('perjadin-registrations.update', $entry), [...$this->payload($user), 'revision' => 1])->assertSessionHasErrors('revision');
    }

    public function test_numbering_is_annual_and_handover_is_audited_and_not_repeated(): void
    {
        $user = $this->actor();
        $this->travelTo(now()->setDate(2026, 11, 27));
        $this->actingAs($user)->post(route('perjadin-registrations.store'), $this->payload($user));
        $first = PerjadinRegistration::first();
        $this->assertSame('001/2026', $first->number);
        $this->post(route('perjadin-registrations.store'), $this->payload($user));
        $this->assertSame('002/2026', PerjadinRegistration::latest('id')->first()->number);
        $this->post(route('perjadin-registrations.handover', $first))->assertSessionHasNoErrors();
        $this->assertSame('handed_over', $first->fresh()->status);
        $this->assertSame(2, $first->fresh()->revision);
        $this->post(route('perjadin-registrations.handover', $first))->assertSessionHasErrors('status');
        $this->put(route('perjadin-registrations.update', $first), [...$this->payload($user), 'revision' => 2])->assertSessionHasErrors('status');
        $this->travelTo(now()->setDate(2027, 1, 1));
        $this->post(route('perjadin-registrations.store'), $this->payload($user));
        $this->assertSame('001/2027', PerjadinRegistration::latest('id')->first()->number);
    }

    public function test_checklist_must_be_explicit_and_receiver_active_and_guests_blocked(): void
    {
        $this->get(route('perjadin-registrations.index'))->assertRedirect(route('login'));
        $user = $this->actor();
        $payload = $this->payload($user);
        unset($payload['checklist']['st']);
        $this->actingAs($user)->post(route('perjadin-registrations.store'), $payload)->assertSessionHasErrors('checklist.st');
        $inactive = $this->actor();
        $inactive->update(['is_active' => false]);
        $this->post(route('perjadin-registrations.store'), $this->payload($inactive))->assertSessionHasErrors('receiver_id');
        $payload = $this->payload($user);
        $payload['checklist'] = array_fill_keys(array_keys(PerjadinRegistration::PROOFS), 'not_applicable');
        $this->post(route('perjadin-registrations.store'), $payload)->assertSessionHasErrors('checklist');
    }

    public function test_search_status_and_unknown_print_revision_are_handled(): void
    {
        $user = $this->actor();
        $this->actingAs($user)->post(route('perjadin-registrations.store'), $this->payload($user));
        $entry = PerjadinRegistration::first();
        $this->get(route('perjadin-registrations.index', ['keyword' => 'Ridwan', 'status' => 'ready']))
            ->assertOk()->assertSeeText($entry->number);
        $this->get(route('perjadin-registrations.index', ['status' => 'returned']))
            ->assertOk()->assertDontSeeText($entry->number);
        $this->get(route('perjadin-registrations.print', [$entry, 999]))->assertNotFound();
        $this->get(route('perjadin-registrations.edit', $entry))->assertOk();
    }
}
