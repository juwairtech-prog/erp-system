<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ItemNumber extends Model
{
    public $timestamps = false;
    protected $fillable = ['number', 'number_key', 'brand'];
}
