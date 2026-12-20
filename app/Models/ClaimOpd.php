<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaimOpd extends Model
{
    protected $table = 'claim_opd';

    public $incrementing = false;

    protected $fillable = [
        'hospcode',
        'vstdate',
        'claim_group',
        'visit_total',
        'visit_claim',
        'inc_total',
        'inc_claim',
        'inc_receive',
    ];

    protected $casts = [
        'vstdate'     => 'date:Y-m-d',
        'visit_total' => 'int',
        'visit_claim' => 'int',
        'inc_total'   => 'float',
        'inc_claim'   => 'float',
        'inc_receive' => 'float',
    ];
}
