<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ErrorMonitoringTest extends TestCase
{
    public function test_new_error_emails_admin_once_per_hour(): void
    {
        config(['app.error_alert_email' => 'admin@example.test', 'mail.default' => 'array']);
        $sent = fn () => count(Mail::mailer('array')->getSymfonyTransport()->messages());

        $boom = fn () => report(new \RuntimeException('saldo gagal dihitung'));
        $boom();
        $boom(); // error yang sama (baris sama): tidak dikirim lagi
        $this->assertSame(1, $sent());
        $this->assertStringContainsString('saldo gagal dihitung', Mail::mailer('array')->getSymfonyTransport()->messages()[0]->toString());

        report(new \LogicException('lain')); // error berbeda: dikirim
        $this->assertSame(2, $sent());
    }

    public function test_no_email_without_address(): void
    {
        config(['app.error_alert_email' => null, 'mail.default' => 'array']);
        report(new \RuntimeException('x'));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }
}
