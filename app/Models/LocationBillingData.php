<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LocationBillingData extends Model
{
    use HasFactory;

    protected $fillable = [
        'location_id',
        'cuit',
        'razon_social',
        'iva_condition',
        'has_billing_data',
    ];

    protected $casts = [
        'has_billing_data' => 'boolean',
    ];

    public function location()
    {
        return $this->belongsTo(Location::class);
    }
}
