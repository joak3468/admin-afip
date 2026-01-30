<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Arr;

class AfipLogs extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-queue-list';
    protected static ?string $navigationGroup = 'Monitoreo';
    protected static ?int $navigationSort = 10;
    protected static string $view = 'filament.pages.afip-logs';
    protected static ?string $title = 'Logs AFIP';

    public ?string $file = null;
    public ?string $event = null;
    public ?string $level = null;
    public ?string $trace = null;
    public ?int    $invoiceId = null;
    public string  $search = '';
    public int     $limit = 300;

    public function mount(): void
    {
        $files = $this->logFiles();
        $this->file = $this->file ?: (count($files) ? array_key_first($files) : null);
    }

    public function updated(): void
    {
    }

    public function logFiles(): array
    {
        $out = [];
        foreach (glob(storage_path('logs/afip*.log')) as $path) {
            $fname = basename($path);
            $label = str_replace(['afip-', '.log'], '', $fname);
            $out[$fname] = $label;
        }
        krsort($out);
        return $out;
    }

    public function eventsInFile(): array
    {
        $entries = $this->readEntries($this->file, 1000);
        $uniq = collect($entries)->pluck('message')->unique()->values()->all();
        return array_combine($uniq, $uniq);
    }

    public function entries(): array
    {
        return $this->readEntries($this->file, $this->limit, [
            'event'     => $this->event,
            'level'     => $this->level,
            'trace'     => $this->trace,
            'invoiceId' => $this->invoiceId,
            'search'    => $this->search,
        ]);
    }

    protected function readEntries(?string $file, int $limit, array $filters = []): array
    {
        if (!$file) return [];
        $path = storage_path('logs/'.$file);
        if (!is_file($path)) return [];

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        if (!$lines) return [];

        $slice = array_slice($lines, -1 * max(1, $limit));
        $rows  = [];

        foreach ($slice as $line) {
            $row = json_decode($line, true);
            if (!is_array($row)) continue;
            $message = (string) Arr::get($row, 'message', '');
            $context = (array) Arr::get($row, 'context', []);
            $level   = strtoupper((string) (Arr::get($row, 'level_name') ?? Arr::get($row, 'level')));
            $date    = (string) Arr::get($row, 'datetime', '');
            if (!empty($filters['event']) && $filters['event'] !== $message) continue;
            if (!empty($filters['level']) && strtoupper($filters['level']) !== $level) continue;
            if (!empty($filters['trace']) && ($context['trace'] ?? null) !== $filters['trace']) continue;
            if (!empty($filters['invoiceId']) && (int)($context['invoice_id'] ?? 0) !== (int)$filters['invoiceId']) continue;
            if (!empty($filters['search'])) {
                $needle = mb_strtolower($filters['search']);
                $hay = mb_strtolower(json_encode($row, JSON_UNESCAPED_UNICODE));
                if (mb_strpos($hay, $needle) === false) continue;
            }
            $rows[] = [
                'date'       => $date,
                'level'      => $level,
                'message'    => $message,
                'trace'      => $context['trace'] ?? null,
                'invoice_id' => $context['invoice_id'] ?? null,
                'pos'        => $context['pos'] ?? ($context['request']['PtoVta'] ?? null),
                'voucher'    => $context['voucher'] ?? ($context['request']['CbteTipo'] ?? null),
                'summary'    => $this->summarize($message, $context),
                'raw'        => $row,
            ];
        }

        return $rows;
    }

    protected function summarize(string $message, array $ctx): string
    {
        if (str_ends_with($message, '.error')) {
            $m = trim((string) ($ctx['message'] ?? 'Error'));
            $c = (string) ($ctx['code'] ?? '');
            return $c ? "[$c] $m" : $m;
        }

        if (str_ends_with($message, '.request')) {
            $req = $ctx['request'] ?? [];
            $tipo = $req['CbteTipo'] ?? '?';
            $pto  = $req['PtoVta'] ?? '?';
            $nro  = $req['CbteDesde'] ?? '?';
            return "Req T:$tipo Pto:$pto Nro:$nro";
        }

        if (str_ends_with($message, '.response')) {
            return 'OK';
        }

        if ($message === 'wsfe.last_voucher_hint') {
            $next = $ctx['next'] ?? '?'; $min = $ctx['min_cbtefch'] ?? null;
            return "Próximo:$next" . ($min ? " / MinFch:$min" : '');
        }

        return '';
    }


    public static function canAccess(): bool {
        return auth()->user()?->can('afip.logs.view') ?? false;
    }
    public static function shouldRegisterNavigation(): bool {
        return static::canAccess();
    }
}
