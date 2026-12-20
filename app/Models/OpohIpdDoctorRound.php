<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpohIpdDoctorRound extends Model
{
    protected $table = 'opoh_ipd_doctor_rounds';

    protected $fillable = [
        'hospcode',
        'round_date',
        'spclty_code',
        'doctor_id',
        'licenseno',
        'specialty_name',
        'round_total',
        'order_sheet_total',
        'soap_total',
    ];

    protected $casts = [
        'round_date'        => 'date',
        'round_total'       => 'integer',
        'order_sheet_total' => 'integer',
        'soap_total'        => 'integer',
    ];
}
