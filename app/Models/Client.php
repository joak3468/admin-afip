<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name','emails','whatsapp','status',
    ];


    protected $casts = [
        'emails' => 'array',
    ];

    public function locations() { return $this->hasMany(Location::class); }
    public function paymentCuit() { return $this->hasMany(ClientPaymentCuit::class); }
    public function services()  { return $this->hasMany(Service::class); }
    public function invoices()  { return $this->hasMany(Invoice::class); }
    public function payments()  { return $this->hasMany(Payment::class); }
}