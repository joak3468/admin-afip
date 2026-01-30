<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['client_id','address_text','notes','email_preferences'];
    protected $casts = [
        'email_preferences' => 'array',
    ];

    public function client()   { return $this->belongsTo(Client::class); }
    public function services() { return $this->hasMany(Service::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function billingData() { return $this->hasOne(LocationBillingData::class); }

    public function getBillingCuit()
    {
        return $this->billingData?->cuit;
    }

    public function getBillingRazonSocial()
    {
        return $this->billingData?->razon_social;
    }

    public function getBillingIvaCondition()
    {
        return $this->billingData?->iva_condition ?? 'CF';
    }

    public function hasBillingData(): bool
    {
        return $this->billingData?->has_billing_data ?? false;
    }
}