<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class EmailTemplateCatalog
{
    public const INVOICE_SUBJECT = 'Invoice {{number}}';
    public const INVOICE_INTRO = 'Please find your invoice attached. Kindly review the details below.';

    public static function invoiceSettings(): array
    {
        $row = DB::table('email_template_settings')->where('template_key', 'invoice')->first();

        return [
            'subject_template' => $row->subject_template ?? self::INVOICE_SUBJECT,
            'intro' => $row->intro ?? self::INVOICE_INTRO,
        ];
    }

    public static function invoiceSubject(string $number, array $settings): string
    {
        // Invoice numbers are user-entered; never let them introduce mail headers.
        $number = preg_replace('/[\r\n]+/', ' ', $number);
        return str_replace('{{number}}', $number, $settings['subject_template']);
    }

    public static function templates(): array
    {
        return [
            'invoice' => ['name' => 'Invoice Email', 'description' => 'Sends an invoice as a PDF attachment.', 'editable' => true],
            'welcome' => ['name' => 'Welcome', 'description' => 'Welcomes a newly registered account.', 'editable' => false],
            'reset-password' => ['name' => 'Password Reset', 'description' => 'Password reset verification code.', 'editable' => false],
            'password-changed' => ['name' => 'Password Changed', 'description' => 'Password change security notification.', 'editable' => false],
            'otp' => ['name' => 'Admin Access OTP', 'description' => 'Admin access verification code.', 'editable' => false],
            'notification' => ['name' => 'Account Notification', 'description' => 'General account and admin request notifications.', 'editable' => false],
            'verify-email' => ['name' => 'Verify Email', 'description' => 'Account email verification.', 'editable' => false],
            'login-alert' => ['name' => 'Login Alert', 'description' => 'New sign-in security notification.', 'editable' => false],
        ];
    }

    public static function sampleData(string $key): array
    {
        return match ($key) {
            'invoice' => [
                'number' => 'INV-001', 'amount' => 'AUD 1,000.00',
                'invoiceDate' => '2026-11-30', 'dueDate' => '2026-12-10',
                'attached' => true, 'intro' => self::invoiceSettings()['intro'],
            ],
            'welcome' => ['name' => 'Sample Customer'],
            'reset-password', 'otp' => ['otp' => '000000', 'minutes' => 10],
            'notification' => ['heading' => 'Admin access request', 'body' => 'A sample account has requested admin access.'],
            'verify-email' => ['url' => 'https://example.org/verify'],
            'login-alert' => ['device' => 'Sample browser', 'time' => '12:00 UTC'],
            default => [],
        };
    }
}
