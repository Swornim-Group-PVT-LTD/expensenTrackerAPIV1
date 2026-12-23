<?php

namespace Tests\Feature;

use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    public function test_account_emails_render_with_escaped_content_and_branded_links(): void
    {
        config(['mail.frontend_url' => 'https://example.org', 'mail.brand' => 'Swornim Group']);
        $this->view('emails.welcome', ['name' => '<Sachin>'])
            ->assertSee('&lt;Sachin&gt;', false)
            ->assertSee('href="https://example.org"', false)
            ->assertSee('https://example.org/app-logo.png')
            ->assertSee('Swornim Group');

        foreach (['otp', 'reset-password'] as $view) {
            $this->view("emails.$view", ['otp' => '001234', 'minutes' => 7])
                ->assertSee('001234')->assertSee('7 minutes');
        }

        $this->view('emails.password-changed')->assertSee('Your password has changed');
        $this->view('emails.notification', ['heading' => 'Request', 'body' => '<test>'])
            ->assertSee('&lt;test&gt;', false);
        $this->view('emails.verify-email', ['url' => 'https://example.org/verify'])->assertSee('Verify Email');
        $this->view('emails.login-alert', ['device' => 'Firefox', 'time' => '12:00 UTC'])->assertSee('Firefox');
        $this->view('emails.invoice', [
            'number' => '001', 'amount' => 'NPR 450', 'dueDate' => '2026-10-01', 'url' => 'https://example.org/invoice',
        ])->assertSee('NPR 450');
    }

    public function test_invoice_uses_swornim_branding_and_emphasises_key_details(): void
    {
        config(['mail.frontend_url' => null, 'mail.brand' => 'Expense Tracker']);

        $this->view('emails.invoice', [
            'number' => 'SWOR-INV-2', 'amount' => 'AUD 1,000.00',
            'invoiceDate' => '2026-11-30', 'dueDate' => '2026-12-10',
            'attached' => true, 'intro' => '<test>',
        ])
            ->assertSee('<strong>Dear Valued Customer,</strong>', false)
            ->assertSee('font-size:23px', false)
            ->assertSee('AUD 1,000.00')
            ->assertSee('vertical-transprent-1024x644.png')
            ->assertSee('<strong>Regards,</strong>', false)
            ->assertSee('SWORNIM GROUP PVT LTD')
            ->assertSee('mailto:info@swornimgroup.com.np', false)
            ->assertSee('https://www.swornimgroup.com.np')
            ->assertSee('&lt;test&gt;', false)
            ->assertDontSee('Expense Tracker Team');

        // The shared layout retains the default branding and sign-off for account emails.
        $this->view('emails.password-changed')
            ->assertSee('Expense Tracker Team')
            ->assertDontSee('info@swornimgroup.com.np');
    }
}

