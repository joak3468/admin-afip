<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class EInvoiceService
{
    public function issue(Invoice $invoice, int $pos, string $voucher): array
    {
        $mode = config('einvoice.mode', 'fake');

        if ($mode === 'fake') {
            return $this->fakeIssue($invoice, $pos, $voucher);
        }

        // sandbox y production -> WSFE real
        return app(\App\Services\AfipWsfeProvider::class)->issue($invoice, $pos, $voucher);
    }

    protected function fakeIssue(Invoice $invoice, int $pos, string $voucher): array {
        $last = Invoice::query()
            ->where('afip_pos', $pos)
            ->where('afip_voucher_type', $voucher)
            ->whereNotNull('number')
            ->orderByDesc('id')
            ->value('number');

        $seq = 0;
        if ($last && preg_match('/^\d{4}-(\d{8})$/', $last, $m)) {
            $seq = (int) $m[1];
        }
        $nextSeq = $seq + 1;

        $numberFormatted = sprintf('%04d-%08d', $pos, $nextSeq);
        $cae = strtoupper(Str::random(14));
        $due = Carbon::now()->addDays(10)->startOfDay();

        return [
            'number'     => $numberFormatted,
            'cae'        => $cae,
            'cae_due_at' => $due,
            'meta'       => ['provider' => 'fake', 'voucher' => $voucher, 'pos' => $pos],
        ];
    }

    public function issueCreditNote(\App\Models\Invoice $invoice, int $pos, string $voucher = 'NCC', float $amount): array {
        $mode = config('einvoice.mode', 'fake');
        if ($mode === 'fake') {
            $res = $this->fakeIssue($invoice, $pos, $voucher);
            $res['meta']['credited_amount'] = $amount;
            return $res;
        }

        return app(\App\Services\AfipWsfeProvider::class)->issueCreditNote($invoice, $pos, $voucher, $amount);
    }

}
