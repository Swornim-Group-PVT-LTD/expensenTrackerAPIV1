<?php

namespace Tests\Feature;

use App\Mail\InvoiceEmail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceEmailFeatureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'mail.default' => 'smtp',
            'mail.brand' => 'ExpenseTracker',
            'mail.frontend_url' => 'https://example.org',
        ]);
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('currency');
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('sn');
            $table->string('customerid');
            $table->string('invoice_number');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('total_amount', 12, 2);
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
        });

        $migration = require database_path('migrations/2026_12_22_000001_create_email_template_settings_and_invoice_email_logs.php');
        $migration->up();
        DB::table('currencies')->insert(['id' => 1, 'currency' => 'AUD']);
        DB::table('invoices')->insert([
            ['sn' => 'INV1', 'customerid' => 'C1', 'invoice_number' => 'SW-01', 'currency_id' => 1, 'total_amount' => 1000, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-10'],
            ['sn' => 'INV2', 'customerid' => 'C2', 'invoice_number' => 'SW-02', 'currency_id' => 1, 'total_amount' => 200, 'invoice_date' => '2026-12-01', 'due_date' => null],
        ]);
    }

    private function signIn(?string $role = null): void
    {
        $user = new User(['customerid' => 'C1']);
        $user->forceFill(['id' => 1, 'access_role' => $role, 'is_active' => true]);
        Sanctum::actingAs($user);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF\n");
    }

    public function test_owner_can_prepare_and_send_an_invoice_using_the_default_template(): void
    {
        $this->signIn();
        Mail::fake();

        $this->getJson('/api/invoices/INV1/email')->assertOk()
            ->assertJsonPath('subject', 'Invoice SW-01');
        $this->withHeader('Accept', 'application/json')->post('/api/invoices/INV1/email', [
            'email' => 'client@example.org',
            'cc' => 'accounts@example.org',
            'pdf' => $this->pdf(),
        ])->assertOk();

        Mail::assertSent(InvoiceEmail::class, fn (InvoiceEmail $mail) =>
            $mail->hasTo('client@example.org') &&
            $mail->hasCc('accounts@example.org') &&
            $mail->mailSubject === 'Invoice SW-01' &&
            $mail->invoiceDetails['amount'] === 'AUD 1,000.00'
        );
        $this->assertDatabaseHas('invoice_email_logs', [
            'invoice_sn' => 'INV1', 'recipient' => 'client@example.org', 'status' => 'sent',
        ]);
    }

    public function test_invoice_send_rejects_invalid_email_and_other_customers_invoices(): void
    {
        $this->signIn();
        Mail::fake();
        $this->getJson('/api/invoices/INV2/email')->assertNotFound();
        $this->withHeader('Accept', 'application/json')->post('/api/invoices/INV2/email', ['email' => 'client@example.org', 'pdf' => $this->pdf()])->assertNotFound();
        $this->withHeader('Accept', 'application/json')->post('/api/invoices/INV1/email', ['email' => 'invalid', 'pdf' => $this->pdf()])->assertUnprocessable();
        $this->withHeader('Accept', 'application/json')->post('/api/invoices/INV1/email', ['email' => 'client@example.org', 'pdf' => UploadedFile::fake()->createWithContent('invoice.txt', 'Not PDF')])->assertUnprocessable();
        Mail::assertNothingSent();
    }

    public function test_transport_failure_is_not_reported_as_success(): void
    {
        $this->signIn();
        Mail::shouldReceive('to')->once()->with('client@example.org')
            ->andThrow(new \RuntimeException('Simulated SMTP error'));
        $this->withHeader('Accept', 'application/json')->post('/api/invoices/INV1/email', [
            'email' => 'client@example.org', 'pdf' => $this->pdf(),
        ])->assertStatus(502);
        $this->assertDatabaseHas('invoice_email_logs', [
            'invoice_sn' => 'INV1', 'status' => 'failed',
        ]);
    }

    public function test_template_endpoints_reject_regular_and_admin_accounts(): void
    {
        foreach ([null, User::ROLE_ADMIN] as $role) {
            $this->signIn($role);
            $this->getJson('/api/admin/email-templates')->assertForbidden();
            $this->getJson('/api/admin/email-templates/invoice')->assertForbidden();
            $this->putJson('/api/admin/email-templates/invoice', [
                'subject_template' => 'Invoice {{number}}', 'intro' => 'Hello',
            ])->assertForbidden();
        }
    }

    public function test_superadmin_can_preview_templates_and_update_invoice_copy_safely(): void
    {
        $this->signIn(User::ROLE_SUPERADMIN);
        $this->getJson('/api/admin/email-templates')->assertOk()->assertJsonCount(8, 'data');
        $this->getJson('/api/admin/email-templates/otp')->assertOk()->assertJsonPath('data.editable', false);
        $this->getJson('/api/admin/email-templates/layout')->assertNotFound();
        $response = $this->putJson('/api/admin/email-templates/invoice', [
            'subject_template' => 'Payment invoice {{number}}', 'intro' => '<script>sample</script>',
        ])->assertOk();
        $this->assertStringContainsString('&lt;script&gt;sample&lt;/script&gt;', $response->json('data.html'));
        $this->getJson('/api/invoices/INV1/email')->assertForbidden();
    }
}
