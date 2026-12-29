<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ItemVehicle extends Model
{
    public $timestamps = false;
    protected $fillable = ['make', 'model', 'year_from', 'year_to'];
}
