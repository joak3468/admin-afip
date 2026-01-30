<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AfipWsfeProvider {

    protected $afip;
    protected int $pos;
    protected int $concept;

    public function __construct() {
        $mode = config('einvoice.mode', 'fake');
        $production = $mode === 'production';

        $certPath = (string) config('einvoice.cert_path');
        $keyPath  = (string) config('einvoice.key_path');

        if (!is_readable($certPath) || !is_readable($keyPath)) {
            throw new \RuntimeException('AFIP: cert/key no legibles (permisos/rutas).');
        }

        $certPem = (string) file_get_contents($certPath);
        $keyPem  = (string) file_get_contents($keyPath);

        $options = [
            'CUIT'       => (int) config('einvoice.cuit'),
            'production' => $production,
            'cert'       => $certPem,
            'key'        => $keyPem,
            'passphrase' => config('einvoice.key_pass'),
        ];

        if ($production) {
            $token = (string) config('einvoice.access_token');
            if ($token === '') {
                throw new \RuntimeException('AFIP: falta EINVOICE_ACCESS_TOKEN para producción.');
            }
            $options['access_token'] = $token;
        }

        $this->afip = new \Afip($options);
        $this->pos     = (int) config('einvoice.default_pos', 1);
        $this->concept = (int) config('einvoice.default_concept', 2);
    }


    public function issue(Invoice $invoice, int $pos, string $voucherAlias): array {
        $voucherType = (int) data_get(config('einvoice.voucher_map'), $voucherAlias, 11); // 11 = FC
        $isTypeC     = ($voucherType === 11);

        [$docType, $docNro] = $this->docFromClient($invoice);

        $fBase = \Illuminate\Support\Carbon::parse($invoice->issued_at ?: now())->startOfDay();
        [$nextNumber, $minDate] = $this->nextNumberAndMinDate($pos, $voucherType);

        $total = round((float) $invoice->total_amount, 2);
        if ($isTypeC) {
            $neto = $total;
            $iva  = 0.00;
        } else {
            $ali  = (float) config('einvoice.default_vat_aliquot', 21);
            $neto = round($total / (1 + $ali / 100), 2);
            $iva  = round($total - $neto, 2);
        }
        if ($minDate && $fBase->lt($minDate)) {
            $fBase = $minDate;
        }
        $fCbte = $fBase->format('Ymd');
        $concept = (int) ($invoice->concept ?: config('einvoice.default_concept', 2));

        $data = [
            'CantReg'    => 1,
            'PtoVta'     => (int) $pos,
            'CbteTipo'   => (int) $voucherType,

            'Concepto'   => $concept,
            'DocTipo'    => $docType,
            'DocNro'     => $docNro,

            'CbteDesde'  => $nextNumber,
            'CbteHasta'  => $nextNumber,
            'CbteFch'    => $fCbte,

            'ImpTotal'   => (float) $total,
            'ImpTotConc' => 0.00,
            'ImpNeto'    => (float) $neto,
            'ImpOpEx'    => 0.00,
            'ImpIVA'     => (float) $iva,
            'ImpTrib'    => 0.00,

            'MonId'      => 'PES',
            'MonCotiz'   => 1.00,
        ];

        if ($concept !== 1) {
            $fDesde = optional($invoice->period_from)->format('Ymd') ?: $fCbte;
            $fHasta = optional($invoice->period_to)->format('Ymd')   ?: $fCbte;
            $fVto   = optional($invoice->due_at)->format('Ymd')      ?: $fCbte;

            $data['FchServDesde'] = $fDesde;
            $data['FchServHasta'] = $fHasta;
            $data['FchVtoPago']   = $fVto;
        }

        if (! $isTypeC) {
            $data['Iva'] = [[
                'Id'      => 5,
                'BaseImp' => (float) $neto,
                'Importe' => (float) $iva,
            ]];
        }

        $trace = (string) Str::uuid();

        $this->logAfip('wsfe.create_voucher.request', [
            'trace'      => $trace,
            'invoice_id' => $invoice->id,
            'voucher'    => $voucherAlias,
            'pos'        => $pos,
            'doc_tipo'   => $data['DocTipo'] ?? null,
            'doc_nro'    => $this->maskDoc((string)($data['DocNro'] ?? '')),
            'request'    => $data,
        ]);

        try {
            $res = $this->afip->ElectronicBilling->CreateVoucher($data);
        } catch (\Throwable $e) {
            $this->logAfip('wsfe.create_voucher.error', [
                'trace'      => $trace,
                'invoice_id' => $invoice->id,
                'voucher'    => $voucherAlias,
                'pos'        => $pos,
                'message'    => $e->getMessage(),
                'code'       => $e->getCode(),
            ]);
            throw $e;
        }

        $this->logAfip('wsfe.create_voucher.response', [
            'trace'      => $trace,
            'invoice_id' => $invoice->id,
            'voucher'    => $voucherAlias,
            'pos'        => $pos,
            'response'   => $res,
        ]);


        $detail = data_get($res, 'FeDetResp.0')
            ?? data_get($res, 'FeDetResp.FECAEDetResponse.0')
            ?? $res;

        $cae    = data_get($detail, 'CAE');
        $caeVto = data_get($detail, 'CAEFchVto');

        $dueAt = null;
        if (!empty($caeVto)) {
            $raw = trim((string) $caeVto);
            try {
                $dueAt = \Illuminate\Support\Carbon::createFromFormat('Ymd', $raw)->endOfDay();
            } catch (\Throwable $e1) {
                try {
                    $dueAt = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $raw)->endOfDay();
                } catch (\Throwable $e2) {
                    try {
                        $dueAt = \Illuminate\Support\Carbon::parse($raw)->endOfDay();
                    } catch (\Throwable $e3) {
                        \Log::warning('No se pudo parsear CAEFchVto', ['CAEFchVto' => $raw]);
                        $dueAt = null;
                    }
                }
            }
        }

        return [
            'number'     => sprintf('%04d-%08d', $pos, $nextNumber),
            'cae'        => $cae,
            'cae_due_at' => $dueAt,
            'meta'       => [
                'provider' => 'wsfe',
                'request'  => $data,
                'response' => $res,
            ],
        ];
    }

    private function docFromClient(Invoice $inv): array {
        $cuit = null;
        if ($inv->location && $inv->location->billingData) {
            $cuit = preg_replace('/\D+/', '', (string)($inv->location->billingData->cuit ?? ''));
        }
        if (!$cuit) {
            $cuit = preg_replace('/\D+/', '', (string)($inv->client?->cuit ?? $inv->client?->tax_id ?? ''));
        }
        if ($cuit && strlen($cuit) === 11) {
            return [80, (int) $cuit];
        }
        return [99, 0];
    }

    public function issueCreditNote(\App\Models\Invoice $invoice, int $pos, string $voucherAlias, float $amount): array {
    $voucherType = (int) data_get(config('einvoice.voucher_map'), $voucherAlias, 13); // 13 = NC C
    $isTypeC     = ($voucherType === 13);

    [$docType, $docNro] = $this->docFromClient($invoice);

    $fBase = \Illuminate\Support\Carbon::parse($invoice->issued_at ?: now())->startOfDay();
    [$nextNumber, $minDate] = $this->nextNumberAndMinDate($pos, $voucherType);

    if ($minDate && $fBase->lt($minDate)) {
        $fBase = $minDate;
    }
    $fCbte = $fBase->format('Ymd');

    $total = round((float) $amount, 2);
    if ($total <= 0) {
        throw new \InvalidArgumentException('El importe de la nota de crédito debe ser > 0.');
    }

    if ($isTypeC) {
        $neto = $total;
        $iva  = 0.00;
    } else {
        $ali  = (float) config('einvoice.default_vat_aliquot', 21);
        $neto = round($total / (1 + $ali / 100), 2);
        $iva  = round($total - $neto, 2);
    }

    $concept = (int) ($invoice->concept ?: config('einvoice.default_concept', 2));
    $origType = (int) data_get(config('einvoice.voucher_map'), $invoice->afip_voucher_type, 11); // default FC
    $origNumber = (int) preg_replace('/^\d{4}-(\d{8})$/', '$1', (string) $invoice->number);

    $data = [
        'CantReg'    => 1,
        'PtoVta'     => (int) $pos,
        'CbteTipo'   => (int) $voucherType,
        'Concepto'   => $concept,
        'DocTipo'    => $docType,
        'DocNro'     => $docNro,
        'CbteDesde'  => $nextNumber,
        'CbteHasta'  => $nextNumber,
        'CbteFch'    => $fCbte,
        'ImpTotal'   => (float) $total,
        'ImpTotConc' => 0.00,
        'ImpNeto'    => (float) $neto,
        'ImpOpEx'    => 0.00,
        'ImpIVA'     => (float) $iva,
        'ImpTrib'    => 0.00,
        'MonId'      => 'PES',
        'MonCotiz'   => 1.00,
        'CbtesAsoc'  => [[
            'Tipo'   => $origType,
            'PtoVta' => (int) ($invoice->afip_pos ?? $pos),
            'Nro'    => $origNumber,
        ]],
    ];

    if ($concept !== 1) {
        $data['FchServDesde'] = optional($invoice->period_from)->format('Ymd') ?: $fCbte;
        $data['FchServHasta'] = optional($invoice->period_to)->format('Ymd')   ?: $fCbte;
        $data['FchVtoPago']   = optional($invoice->due_at)->format('Ymd')      ?: $fCbte;
    }

    if (!$isTypeC) {
        $data['Iva'] = [[ 'Id' => 5, 'BaseImp' => (float) $neto, 'Importe' => (float) $iva ]];
    }

    $trace = (string) Str::uuid();

    $this->logAfip('wsfe.create_credit_note.request', [
        'trace'      => $trace,
        'invoice_id' => $invoice->id,
        'voucher'    => $voucherAlias,
        'pos'        => $pos,
        'amount'     => $amount,
        'request'    => $data,
    ]);

    try {
        $res = $this->afip->ElectronicBilling->CreateVoucher($data);
    } catch (\Throwable $e) {
        $this->logAfip('wsfe.create_credit_note.error', [
            'trace'      => $trace,
            'invoice_id' => $invoice->id,
            'voucher'    => $voucherAlias,
            'pos'        => $pos,
            'message'    => $e->getMessage(),
            'code'       => $e->getCode(),
        ]);
        throw $e;
    }

    $this->logAfip('wsfe.create_credit_note.response', [
        'trace'      => $trace,
        'invoice_id' => $invoice->id,
        'voucher'    => $voucherAlias,
        'pos'        => $pos,
        'response'   => $res,
    ]);


    $detail = data_get($res, 'FeDetResp.0')
        ?? data_get($res, 'FeDetResp.FECAEDetResponse.0')
        ?? $res;

    $cae    = data_get($detail, 'CAE');
    $caeVto = data_get($detail, 'CAEFchVto');

    $dueAt = null;
    if (!empty($caeVto)) {
        try { $dueAt = \Illuminate\Support\Carbon::createFromFormat('Ymd', $caeVto)->endOfDay(); }
        catch (\Throwable) { try { $dueAt = \Illuminate\Support\Carbon::parse($caeVto)->endOfDay(); } catch (\Throwable) {} }
    }

    return [
        'number'     => sprintf('%04d-%08d', $pos, $nextNumber),
        'cae'        => $cae,
        'cae_due_at' => $dueAt,
        'meta'       => [
            'provider' => 'wsfe',
            'request'  => $data,
            'response' => $res,
            'credited_amount' => (float) $total,
        ],
    ];
}
private function logAfip(string $event, array $payload): void
{
    \Log::channel('afip')->info($event, $payload);
}

private function maskDoc(?string $doc): ?string
{
    if (!$doc) return null;
    $only = preg_replace('/\D+/', '', $doc);
    $len  = strlen($only);
    if ($len <= 4) return str_repeat('*', max(0, $len));
    return str_repeat('*', $len - 4) . substr($only, -4);
}

private function maskCae(?string $cae): ?string
{
    if (!$cae) return null;
    $len = strlen($cae);
    if ($len <= 4) return str_repeat('*', max(0, $len));
    return substr($cae, 0, 2) . str_repeat('*', $len - 4) . substr($cae, -2);
}

private function nextNumberAndMinDate(int $pos, int $cbteTipo): array
{
    $last = (int) $this->afip->ElectronicBilling->GetLastVoucher($pos, $cbteTipo);
    $minDate = null;

    if ($last > 0) {
        $info = $this->afip->ElectronicBilling->GetVoucherInfo($last, $pos, $cbteTipo);
        $raw = data_get($info, 'CbteFch'); // 'Ymd'

        if ($raw) {
            try { $minDate = \Illuminate\Support\Carbon::createFromFormat('Ymd', (string)$raw)->startOfDay(); }
            catch (\Throwable) { $minDate = null; }
        }
    }

    return [$last + 1, $minDate];
}
}
