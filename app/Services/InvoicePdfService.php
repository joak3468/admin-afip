<?php
namespace App\Services;
use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class InvoicePdfService {
    public function ensure(Invoice $invoice): string {
        $disk = \Storage::disk('public');
        $path = $invoice->pdf_path;
        $stale = true;

        if ($path && $disk->exists($path)) {
            $pdfMtime = $disk->lastModified($path);
            $stale = $pdfMtime < (optional($invoice->updated_at)->timestamp ?? 0);
        }

        return $stale ? $this->make($invoice) : $path;
    }


public function make(Invoice $invoice): string {
    $invoice->load(['client','location.billingData','items']);

    $qrDataUri = $this->buildAfipQrDataUri($invoice);

    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice_afip_c_original', [
            'invoice'     => $invoice,
            'qr_data_uri' => $qrDataUri,
        ])
        ->setPaper('A4', 'portrait')
        ->setOptions([
            'isRemoteEnabled'      => true,
            'isHtml5ParserEnabled' => true,
            'dpi'                  => 96,
            'defaultFont'          => 'DejaVu Sans',
        ]);

    $disk = \Storage::disk('public');
    $path = sprintf('invoices/invoice-%s.pdf', $invoice->number ?: $invoice->id);
    $disk->put($path, $pdf->output());
    $invoice->forceFill(['pdf_path' => $path])->save();
    $invoice->touch();

    return $path;
}

private function buildAfipQrParam($invoice): string {
    $cuitEmisor = (int) config('einvoice.cuit');
    $pos        = (int) ($invoice->afip_pos ?? 0);
    $numero     = (int) (explode('-', (string)($invoice->number ?? '0'))[1] ?? 0);
    $importe    = (float) ($invoice->total_amount ?? 0);
    $fecha      = optional($invoice->issued_at)->format('Y-m-d') ?? now()->format('Y-m-d');

    $tipoDocRec = $this->docFromClient($invoice);
    $cuitValue = null;
    if ($invoice->location && $invoice->location->billingData) {
        $cuitValue = $invoice->location->billingData->cuit;
    }
    if (!$cuitValue) {
        $cuitValue = $invoice->client->cuit ?? '';
    }
    $nroDocRec  = $tipoDocRec === 80 ? preg_replace('/\D+/', '', (string)$cuitValue) : '';

    $payload = [
        'ver'        => 1,
        'fecha'      => $fecha,
        'cuit'       => $cuitEmisor,
        'ptoVta'     => $pos,
        'tipoCmp'    => 11,
        'nroCmp'     => $numero,
        'importe'    => (float) number_format($importe, 2, '.', ''),
        'moneda'     => 'PES',
        'ctz'        => 1,
        'tipoDocRec' => $tipoDocRec,
        'nroDocRec'  => $nroDocRec,
        'tipoCodAut' => 'E',
        'codAut'     => (int) ($invoice->afip_cae ?? 0),
    ];

    $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
    return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
}


private function docFromClient(Invoice $inv) {
    $cuit = null;
    if ($inv->location && $inv->location->billingData) {
        $cuit = preg_replace('/\D+/', '', (string)($inv->location->billingData->cuit ?? ''));
    }
    if (!$cuit) {
        $cuit = preg_replace('/\D+/', '', (string)($inv->client?->cuit ?? $inv->client?->tax_id ?? ''));
    }
    return $cuit && strlen($cuit) === 11 ? 80 : '';
}

public function buildAfipQrUrl($invoice): string {
    $p = $this->buildAfipQrParam($invoice);
    return "https://servicioscf.afip.gob.ar/publico/comprobantes/cae.aspx?p={$p}";
}

public function buildAfipQrDataUri($invoice): string {
    $url = $this->buildAfipQrUrl($invoice);
    
    try {
        $svg = QrCode::format('svg')
            ->size(320)   
            ->margin(4)
            ->errorCorrection('M')
            ->generate($url);
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    } catch (\Exception $e) {
        try {
            $png = QrCode::format('png')
                ->size(320)   
                ->margin(4)
                ->errorCorrection('M')
                ->generate($url);
            return 'data:image/png;base64,' . base64_encode($png);
        } catch (\Exception $e2) {
            \Log::warning('No se pudo generar QR code', [
                'invoice_id' => $invoice->id ?? 'unknown',
                'error_svg' => $e->getMessage(),
                'error_png' => $e2->getMessage(),
            ]);
            $fallbackSvg = '<svg width="320" height="320" xmlns="http://www.w3.org/2000/svg"><text x="50%" y="50%" text-anchor="middle" dy=".3em">QR Error</text></svg>';
            return 'data:image/svg+xml;base64,' . base64_encode($fallbackSvg);
        }
    }
}
}
