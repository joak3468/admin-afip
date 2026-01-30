<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = ['client_id','paid_at','method','amount','notes'];

    protected $casts = [
        'paid_at' => 'date',
        'amount'  => 'decimal:2',
    ];

    public function client()      { return $this->belongsTo(Client::class); }
    public function allocations() { return $this->hasMany(PaymentAllocation::class); }
    public function services() {
        return $this->belongsToMany(Service::class, 'payment_service')->withPivot('amount')->withTimestamps();
    }

}