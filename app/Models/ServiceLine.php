<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;

class ServiceLine extends Model
{
    use BelongsToFirm;

    protected $fillable = ['name', 'phases'];

    protected $casts = ['phases' => 'array'];
}
