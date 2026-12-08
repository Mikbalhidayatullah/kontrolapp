<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class SharedUiComponentsTest extends TestCase
{
    public function test_panels_and_headings_share_tones_and_escape_content(): void
    {
        $html = Blade::render('<x-ui.panel tag="article" data-summary-tone="finance"><x-ui.form-heading number="02" title="Anggaran" description="Nilai &amp; rincian" /></x-ui.panel>');
        $this->assertStringContainsString('<article', $html);
        $this->assertStringContainsString('ui-panel', $html);
        $this->assertStringContainsString('data-summary-tone="finance"', $html);
        $this->assertStringContainsString('data-form-heading', $html);
        $this->assertStringContainsString('Anggaran', $html);
    }

    public function test_button_keeps_existing_style_and_passes_behavior_attributes(): void
    {
        $html = Blade::render('<x-ui.button type="submit" name="intent" value="save" data-save disabled>Simpan</x-ui.button>');
        $this->assertStringContainsString('bg-slate-900', $html);
        $this->assertStringContainsString('hover:bg-sky-700', $html);
        $this->assertStringContainsString('type="submit"', $html);
        $this->assertStringContainsString('name="intent"', $html);
        $this->assertStringContainsString('data-save', $html);
        $this->assertStringContainsString('disabled', $html);
        $link = Blade::render('<x-ui.button href="/users/create">Tambah User</x-ui.button>');
        $this->assertStringContainsString('<a ', $link);
        $this->assertStringNotContainsString('type=', $link);
    }

    public function test_table_keeps_header_rows_and_custom_sticky_attributes(): void
    {
        $html = Blade::render('<x-ui.table head-class="sticky top-0 z-10" data-example><x-slot:head><tr><th>Nama</th></tr></x-slot:head><tr><td>Pegawai</td></tr></x-ui.table>');
        $this->assertStringContainsString('sticky top-0 z-10', $html);
        $this->assertStringContainsString('data-example', $html);
        $this->assertStringContainsString('<th>Nama</th>', $html);
        $this->assertStringContainsString('<td>Pegawai</td>', $html);
        $this->assertStringContainsString('<tbody', $html);
    }

    public function test_input_keeps_validation_and_escapes_its_value(): void
    {
        $html = Blade::render('<x-ui.input id="employee" name="employee" :value="$name" required />', ['name' => '<Pegawai>']);
        $this->assertStringContainsString('name="employee"', $html);
        $this->assertStringContainsString('required', $html);
        $this->assertStringContainsString('&lt;Pegawai&gt;', $html);
        $this->assertStringNotContainsString('value="<Pegawai>"', $html);
    }
}
