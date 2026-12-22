<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceEmail;
use App\Models\Invoice;
use App\Services\EmailTemplateCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class InvoiceEmailController extends Controller
{
    private function ownedInvoice(Request $request, string $sn): Invoice
    {
        abort_unless($request->user()->customerid, 403);

        return Invoice::with(['items', 'currency'])
            ->where('sn', $sn)
            ->where('customerid', $request->user()->customerid)
            ->firstOrFail();
    }

    public function prepare(Request $request, string $sn)
    {
        $invoice = $this->ownedInvoice($request, $sn);
        $number = (string) ($invoice->invoice_number ?: $invoice->sn);
        return response()->json([
            'data' => $invoice,
            'subject' => EmailTemplateCatalog::invoiceSubject($number, EmailTemplateCatalog::invoiceSettings()),
        ]);
    }

    public function send(Request $request, string $sn)
    {
        $invoice = $this->ownedInvoice($request, $sn);
        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'cc' => ['nullable', 'email:rfc', 'max:255', 'different:email'],
            'subject' => ['nullable', 'string', 'max:250', 'regex:/^[^\r\n]+$/u'],
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        // The browser reuses the existing invoice PDF renderer; the server checks
        // ownership, file type and size and fixes the attachment filename.
        $pdf = file_get_contents($request->file('pdf')->getRealPath());
        if ($pdf === false || !str_starts_with($pdf, '%PDF-')) {
            return response()->json(['message' => 'The invoice PDF is invalid.'], 422);
        }

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return response()->json(['message' => 'Email delivery is not configured. Please contact support.'], 503);
        }

        $settings = EmailTemplateCatalog::invoiceSettings();
        $number = (string) ($invoice->invoice_number ?: $invoice->sn);
        $subject = $validated['subject'] ?? EmailTemplateCatalog::invoiceSubject($number, $settings);
        $filename = (preg_replace('/[^a-zA-Z0-9_-]/', '_', $number) ?: 'invoice') . '.pdf';
        $details = [
            'number' => $number,
            'amount' => trim(($invoice->currency->currency ?? '') . ' ' . number_format((float) $invoice->total_amount, 2)),
            'invoiceDate' => $invoice->invoice_date?->format('Y-m-d'),
            'dueDate' => $invoice->due_date?->format('Y-m-d'),
            'attached' => true,
            'intro' => $settings['intro'],
        ];

        $logId = DB::table('invoice_email_logs')->insertGetId([
            'invoice_sn' => $invoice->sn,
            'customerid' => $invoice->customerid,
            'sender_user_id' => $request->user()->id,
            'recipient' => $validated['email'],
            'cc' => $validated['cc'] ?? null,
            'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $mailer = Mail::to($validated['email']);
            if (!empty($validated['cc'])) {
                $mailer->cc($validated['cc']);
            }
            $mailer->send(new InvoiceEmail($subject, $details, $pdf, $filename));
        } catch (\Throwable $exception) {
            $this->recordResult($logId, 'failed');
            Log::warning('Invoice email delivery failed.', [
                'email_log_id' => $logId,
                'exception_type' => get_class($exception),
            ]);
            return response()->json(['message' => 'Unable to send invoice email. Please try again or contact support.'], 502);
        }

        $this->recordResult($logId, 'sent');
        return response()->json(['message' => 'Invoice sent successfully.']);
    }

    private function recordResult(int $logId, string $status): void
    {
        // Do not report a failed delivery / encourage a duplicate send if
        // SMTP already accepted the message but updating the audit record fails.
        try {
            DB::table('invoice_email_logs')->where('id', $logId)->update([
                'status' => $status, 'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Could not update invoice email audit status.', [
                'email_log_id' => $logId, 'status' => $status,
            ]);
        }
    }
}
