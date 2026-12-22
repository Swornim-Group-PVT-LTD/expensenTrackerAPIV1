<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class InvoiceEmail extends Mailable
{
    public function __construct(
        public string $mailSubject,
        public array $invoiceDetails,
        private string $pdf,
        private string $filename
    ) {}

    public function build()
    {
        return $this->subject($this->mailSubject)
            ->view('emails.invoice', $this->invoiceDetails)
            ->attachData($this->pdf, $this->filename, ['mime' => 'application/pdf']);
    }
}
