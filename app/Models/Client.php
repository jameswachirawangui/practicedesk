<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use BelongsToFirm;

    protected $fillable = ['code', 'name', 'industry', 'contact_name', 'email', 'phone', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function engagements(): HasMany
    {
        return $this->hasMany(Engagement::class);
    }
}
