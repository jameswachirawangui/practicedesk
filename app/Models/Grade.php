<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    use BelongsToFirm;

    protected $fillable = ['name', 'charge_rate', 'cost_rate'];
}
