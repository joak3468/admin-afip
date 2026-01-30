<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasFactory;

    public const STATUS_FACTURADA = 'facturada';
    public const STATUS_ENVIADA   = 'enviada';
    public const STATUS_COBRADA   = 'cobrada';
    public const STATUS_ANULADA = 'anulada';

    protected $fillable = [
        'client_id','location_id','number','issued_at','status','total_amount','notes','pdf_path',
        'afip_pos','afip_voucher_type','afip_cae','afip_cae_due_at','afip_meta',
        'period_from','period_to','due_at','concept', 'cert_path'
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'period_from' => 'date',
        'period_to'   => 'date',
        'due_at'      => 'date',
        'total_amount' => 'decimal:2',
        'afip_cae_due_at' => 'datetime',
        'afip_meta'       => 'array',
    ];

    public function client()  { return $this->belongsTo(Client::class); }
    public function location(){ return $this->belongsTo(Location::class); }
    public function items()   { return $this->hasMany(InvoiceItem::class); }
    public function services(){ return $this->belongsToMany(Service::class, 'invoice_service'); }
    public function allocations(){ return $this->hasMany(PaymentAllocation::class); }
}