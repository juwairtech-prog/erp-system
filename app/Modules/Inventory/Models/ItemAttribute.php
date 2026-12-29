<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ItemAttribute extends Model
{
    public $timestamps = false;
    protected $fillable = ['name', 'value'];
}
