<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditNote extends Model
{
    protected $fillable = [
        'invoice_id','number','pos','voucher_alias','amount','cae','cae_due_at','meta',
    ];

    protected $casts = [
        'amount'     => 'decimal:2',
        'cae_due_at' => 'datetime',
        'meta'       => 'array',
    ];

    public function invoice() { return $this->belongsTo(\App\Models\Invoice::class); }
}
