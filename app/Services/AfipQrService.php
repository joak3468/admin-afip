<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Carbon;

class AfipQrService
{
    public function urlForInvoice(Invoice $i): ?string
    {
        if (! $i->afip_cae) return null;

        $map = config('einvoice.voucher_map');
        $voucherType = (int) data_get($map, $i->afip_voucher_type ?: 'FC', 11);
        $cuit = (int) config('einvoice.cuit');

        $ivaCondition = 'CF';
        $cuit = null;
        if ($i->location && $i->location->billingData) {
            $ivaCondition = $i->location->billingData->iva_condition ?? 'CF';
            $cuit = $i->location->billingData->cuit;
        } else {
            $ivaCondition = $i->client?->iva_condition ?? 'CF';
            $cuit = $i->client?->cuit;
        }
        $docType = $ivaCondition === 'RI' ? 80 : 99;
        $docNro  = $docType === 80 ? (int) preg_replace('/\D+/', '', (string) $cuit) : 0;

        $payload = [
            'ver'       => 1,
            'fecha'     => Carbon::parse($i->issued_at ?? now())->format('Y-m-d'),
            'cuit'      => $cuit,
            'ptoVta'    => (int) ($i->afip_pos ?? config('einvoice.default_pos',1)),
            'tipoCmp'   => $voucherType,
            'nroCmp'    => (int) preg_replace('/^\d{4}-/', '', (string) ($i->number ?? '0000-00000000')),
            'importe'   => (float) $i->total_amount,
            'moneda'    => 'PES',
            'ctz'       => 1,
            'tipoDocRec'=> $docType,
            'nroDocRec' => $docNro,
            'tipoCodAut'=> 'E',
            'codAut'    => $i->afip_cae,
        ];

        $b64 = base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE));
        return 'https://www.afip.gob.ar/fe/qr/?p=' . $b64;
    }

    public function pngBase64ForUrl(string $url, int $size = 160): string
    {
        $png = \SimpleSoftwareIO\QrCode\Facades\QrCode::format('png')->size($size)->generate($url);
        return base64_encode($png);
    }
}
