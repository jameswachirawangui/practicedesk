<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFirm;
use Illuminate\Database\Eloquent\Model;

class AiDraft extends Model
{
    use BelongsToFirm;

    protected $fillable = ['user_id', 'tokens'];

    public static function thisMonth(): int
    {
        return static::where('created_at', '>=', now()->startOfMonth())->count();
    }
}
