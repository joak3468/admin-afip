<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class InvoiceSent extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invoice $invoice,
        public string $subjectLine,
        public string $bodyHtml,
        public bool $attachCerts = true,
    ) {}

    public function build()
    {
        $fromAddress = env('MAIL_FROM_ADDRESS', 'fumigacionesnorte.arg@gmail.com');
        $fromName = config('mail.from.name', 'FumigacionesNorte');
        
        $replyToAddress = env('MAIL_REPLY_TO_ADDRESS', 'fumigacionesnorte.arg@gmail.com');
        
        $mail = $this->subject($this->subjectLine)
            ->from($fromAddress, $fromName);
            
        $mail->replyTo($replyToAddress, $fromName);
        
        $mail->view('emails.invoices.sent')
            ->with([
                'invoice' => $this->invoice,
                'bodyHtml' => $this->bodyHtml,
            ]);
        if ($this->invoice->cert_path && Storage::disk('public')->exists($this->invoice->cert_path)) {
            $mail->attachFromStorageDisk(
                'public',
                $this->invoice->cert_path,
                'Certificado.pdf',
                ['mime' => 'application/pdf']
            );
        }
        if ($this->invoice->pdf_path && Storage::disk('public')->exists($this->invoice->pdf_path)) {
            $name = 'Factura-' . ($this->invoice->number ?: $this->invoice->id) . '.pdf';
            $mail->attachFromStorageDisk('public', $this->invoice->pdf_path, $name, ['mime' => 'application/pdf']);
        }

        if ($this->attachCerts) {
            foreach ($this->invoice->services as $svc) {
                $cert = $svc->certificate;
                if ($cert && $cert->pdf_path && Storage::disk('public')->exists($cert->pdf_path)) {
                    $mail->attachFromStorageDisk('public', $cert->pdf_path, 'Certificado-servicio-'.$svc->id.'.pdf');
                }
            }
        }

        return $mail;
    }
}
