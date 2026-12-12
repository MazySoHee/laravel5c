<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_pages_are_in_indonesian(): void
    {
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertSee('Kembali ke Beranda');

        foreach ([403 => 'Akses ditolak', 419 => 'Sesi sudah habis', 429 => 'Terlalu banyak percobaan', 500 => 'Ada yang tidak beres', 503 => 'Sedang dalam perbaikan'] as $code => $text) {
            $html = view("errors.$code")->render();
            $this->assertStringContainsString($text, $html);
        }
    }
}
