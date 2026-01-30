<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientPaymentCuit extends Model {
    use HasFactory;
    
    protected $table = 'client_payment_cuits';
    protected $fillable = [
        'invoice_id','client_id','location_id','cuit'
    ];

    public function client()      { return $this->belongsTo(Client::class); }
    public function location()      { return $this->belongsTo(Location::class); }
}
