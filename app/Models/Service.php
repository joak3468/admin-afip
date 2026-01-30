<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PROGRAMADO = 'programado';
    public const STATUS_VENCIDO    = 'vencido';
    public const STATUS_REALIZADO  = 'realizado';
    public const STATUS_NO_SHOW    = 'no_show';
    public const STATUS_CANCELADO  = 'cancelado';

    protected $fillable = [
        'client_id','location_id','title','description','scheduled_at','duration_minutes',
        'technician_id','status','recurrence_rule','parent_series_id','recurrence_updated_at',
    ];

    protected $casts = [
        'scheduled_at'         => 'datetime',
        'recurrence_updated_at'=> 'datetime',
        'duration_minutes'     => 'integer',
    ];

    public function client()      { return $this->belongsTo(Client::class); }
    public function location()    { return $this->belongsTo(Location::class); }
    public function technician()  { return $this->belongsTo(User::class, 'technician_id'); }
    public function serviceTypes(){ return $this->belongsToMany(ServiceType::class); }
    public function media()       { return $this->hasMany(ServiceMedia::class); }
    public function certificate() { return $this->hasOne(Certificate::class); }
    public function invoices()    { return $this->belongsToMany(Invoice::class, 'invoice_service')->withTimestamps(); }

    public function scopeRealizados($q) { return $q->where('status', self::STATUS_REALIZADO); }
    public function scopeVencidos($q)   { return $q->where('status', self::STATUS_VENCIDO); }
    public function payments() {
        return $this->belongsToMany(Payment::class, 'payment_service')->withPivot('amount')->withTimestamps();
    }
}