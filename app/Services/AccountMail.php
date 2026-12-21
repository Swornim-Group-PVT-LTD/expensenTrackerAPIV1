<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AccountMail
{
    public static function send(string $email, string $subject, string $template, array $data = []): void
    {
        try {
            Mail::send("emails.$template", $data, fn ($message) => $message->to($email)->subject($subject));
        } catch (\Throwable $exception) {
            // Keep account responses independent of delivery, without logging codes or addresses.
            Log::warning('Account email delivery failed.', [
                'template' => $template,
                'exception_type' => get_class($exception),
            ]);
        }
    }

    public static function passwordChanged(string $email): void
    {
        self::send($email, 'ExpenseTracker password changed', 'password-changed');
    }
}
