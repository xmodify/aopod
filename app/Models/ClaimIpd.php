<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaimIpd extends Model
{
    protected $table = 'claim_ipd';

    public $incrementing = false;

    protected $fillable = [
        'hospcode',
        'dchdate',
        'claim_group',
        'an_total',
        'an_claim',
        'adjrw_total',
        'adjrw_claim',
        'inc_total',
        'inc_claim',
        'inc_receive',
    ];

    protected $casts = [
        'dchdate'     => 'date:Y-m-d',
        'an_total'    => 'int',
        'an_claim'    => 'int',
        'adjrw_total' => 'float',
        'adjrw_claim' => 'float',
        'inc_total'   => 'float',
        'inc_claim'   => 'float',
        'inc_receive' => 'float',
    ];
}
