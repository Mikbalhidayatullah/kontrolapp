<?php

namespace Tests\Feature;

use App\Models\PerjadinEntry;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerjadinListPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function entry(User $user): PerjadinEntry
    {
        return PerjadinEntry::unguarded(fn () => PerjadinEntry::create([
            'category' => 'Perjadin Luar Daerah', 'skpd_name' => 'Instansi Contoh',
            'executor_name' => 'Pegawai Contoh', 'position_name' => 'Staf', 'grade' => '3A',
            'start_date' => '2026-08-01', 'end_date' => '2026-08-03',
            'assignment_number' => 'ST-LIST-01', 'assignment_date' => '2026-07-30',
            'destination_city' => 'Jakarta', 'grand_total' => 1234567, 'created_by' => $user->id,
        ]));
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }

    public function test_list_is_compact_and_all_existing_actions_and_exports_remain(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $entry = $this->entry($user);
        $response = $this->actingAs($user)->get(route('perjadin', ['month' => 8, 'year' => 2026]))->assertOk();
        $response->assertSee('data-list-summary', false)->assertSee('workspace-filter', false)
            ->assertSee('Pegawai Contoh')->assertSee('ST-LIST-01')->assertSee('1.234.567')
            ->assertSee('Lainnya')->assertSee('Hapus data perjadin ini?')
            ->assertDontSee('Data dipisah per kategori perjalanan dinas');
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(4, $xpath->query('//*[@data-list-summary]/div')->length);
        foreach (['month', 'year', 'category', 'keyword'] as $name) {
            $this->assertSame(1, $xpath->query('//*[@name="'.$name.'"][@aria-label]')->length);
        }
        foreach (['perjadin.payment.toggle', 'perjadin.duplicate', 'perjadin.destroy'] as $route) {
            $url = route($route, $entry);
            $this->assertSame(1, $xpath->query('//details[@data-row-actions]//form[starts-with(@action,"'.$url.'?")]')->length);
        }
        $this->assertSame(1, $xpath->query('//details[@data-row-actions]//input[@name="_method"][@value="DELETE"]')->length);
        $this->assertSame(1, $xpath->query('//details[@data-receipt-export]//form')->length);
        $this->assertSame(1, $xpath->query('//form[@data-bpk-funding-form]')->length);
        $this->assertSame(1234567, $entry->fresh()->grand_total);
        $this->assertNull($entry->fresh()->paid_at);
    }

    public function test_verifikator_does_not_gain_delete_or_bpk_access_from_action_menu(): void
    {
        $user = User::factory()->create(['role' => 'verifikator', 'is_active' => true]);
        $this->entry($user);
        $response = $this->actingAs($user)->get(route('perjadin', ['month' => 8, 'year' => 2026]))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(0, $xpath->query('//details[@data-row-actions]//input[@value="DELETE"]')->length);
        $this->assertSame(0, $xpath->query('//form[@data-bpk-funding-form]')->length);
        $this->assertSame(1, $xpath->query('//details[@data-row-actions]')->length);
    }
}
