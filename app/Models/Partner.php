<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    protected $fillable = [
        'code', 'name', 'tax_number', 'is_customer', 'is_vendor', 'city', 'is_active',
    ];

    protected $casts = [
        'is_customer' => 'boolean',
        'is_vendor' => 'boolean',
        'is_active' => 'boolean',
    ];
}
