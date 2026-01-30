<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    use HasFactory;

    protected $fillable = ['service_id','mode','pdf_path','html_template_id','issued_at'];

    protected $casts = [ 'issued_at' => 'datetime' ];

    public function service() { return $this->belongsTo(Service::class); }
}