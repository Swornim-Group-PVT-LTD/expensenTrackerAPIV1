<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    public function test_all_email_templates_render_with_the_exact_logo_and_branded_signature(): void
    {
        config(['mail.frontend_url' => 'https://example.org', 'mail.brand' => 'Expense Tracker']);
        $logo = 'data:image/png;base64,' . base64_encode(file_get_contents(resource_path('images/swornim-group-logo.png')));
        $samples = [
            'welcome' => ['name' => '<Sachin>'],
            'otp' => ['otp' => '001234', 'minutes' => 7],
            'reset-password' => ['otp' => '001234', 'minutes' => 7],
            'password-changed' => [],
            'notification' => ['heading' => 'Request', 'body' => '<test>'],
            'verify-email' => ['url' => 'https://example.org/verify'],
            'login-alert' => ['device' => 'Firefox', 'time' => '12:00 UTC'],
            'invoice' => ['number' => '001', 'amount' => 'NPR 450', 'dueDate' => '2026-10-01', 'url' => 'https://example.org/invoice'],
        ];

        foreach ($samples as $template => $data) {
            $this->view("emails.$template", $data)
                ->assertSee('src="' . $logo . '"', false)
                ->assertSee($template === 'welcome' ? '<strong>Dear &lt;Sachin&gt;,</strong>' : '<strong>Dear Valued Customer,</strong>', false)
                ->assertSee('<strong>Regards,</strong>', false)
                ->assertSee('<strong>SWORNIM GROUP PVT LTD</strong>', false)
                ->assertSee('mailto:info@swornimgroup.com.np', false)
                ->assertSee('href="https://www.swornimgroup.com.np"', false)
                ->assertDontSee('Expense Tracker Team')
                ->assertDontSee('app-logo.png');
        }

        $this->view('emails.welcome', $samples['welcome'])
            ->assertSee('href="https://example.org"', false)
            ->assertSee('&lt;Sachin&gt;', false)
            ->assertDontSee('Dear Valued Customer');

        foreach (['otp', 'reset-password'] as $view) {
            $this->view("emails.$view", $samples[$view])
                ->assertSee('001234')->assertSee('7 minutes');
        }

        $this->view('emails.password-changed')->assertSee('Your password has changed');
        $this->view('emails.notification', $samples['notification'])->assertSee('&lt;test&gt;', false);
        $this->view('emails.verify-email', $samples['verify-email'])->assertSee('Verify Email');
        $this->view('emails.login-alert', $samples['login-alert'])->assertSee('Firefox');
        $this->view('emails.invoice', $samples['invoice'])->assertSee('NPR 450');
    }

    public function test_invoice_keeps_the_large_total_and_escaped_dynamic_content(): void
    {
        $this->view('emails.invoice', [
            'number' => 'SWOR-INV-2', 'amount' => 'AUD 1,000.00',
            'invoiceDate' => '2026-11-30', 'dueDate' => '2026-12-10',
            'attached' => true, 'intro' => '<test>',
        ])
            ->assertSee('font-size:23px', false)
            ->assertSee('AUD 1,000.00')
            ->assertSee('&lt;test&gt;', false);
    }

    public function test_sent_email_embeds_logo_without_a_remote_image_request(): void
    {
        config([
            'mail.from.address' => 'sender@example.org',
            'mail.from.name' => 'Swornim Group',
        ]);

        // Laravel's in-memory transport exercises message creation without sending a real email.
        $sent = Mail::mailer('array')->send(
            'emails.password-changed', [],
            fn ($message) => $message->to('recipient@example.org')->subject('Password changed')
        );
        $this->assertNotNull($sent);
        $email = $sent->getSymfonySentMessage()->getOriginalMessage();
        $this->assertStringContainsString('src="cid:', $email->getHtmlBody());
        $attachments = $email->getAttachments();
        $this->assertCount(1, $attachments);
        $this->assertSame('image/png', $attachments[0]->getMediaType() . '/' . $attachments[0]->getMediaSubtype());
    }
}
