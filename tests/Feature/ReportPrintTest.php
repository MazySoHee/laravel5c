<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_has_print_button_and_header(): void
    {
        $this->travelTo('2026-12-26 12:00');
        $this->actingAs(User::factory()->create(['name' => 'Budi Cetak']));

        $this->get(route('reports.index'))->assertOk()
            ->assertSee('Cetak / simpan PDF')->assertSee('window.print()', false)
            ->assertSee('Sakuria · Laporan Desember 2026')->assertSee('Budi Cetak');
    }

    public function test_print_header_shows_only_own_name(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Budi Cetak']));
        $this->actingAs(User::factory()->create(['name' => 'Orang Lain', 'phone' => '089999999996']));

        $this->get(route('reports.index'))->assertSee('Orang Lain')->assertDontSee('Budi Cetak');
    }
}
