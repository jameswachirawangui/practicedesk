<?php

namespace App\Models;

use App\Support\Brand;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

class Firm extends Model
{
    protected $fillable = ['name', 'slug', 'domain', 'color', 'logo_path', 'currency'];

    protected $hidden = ['ai_key'];

    // The key is encrypted with APP_KEY before it is stored.
    protected $casts = ['ai_enabled' => 'boolean', 'ai_hide_clients' => 'boolean', 'ai_monthly_limit' => 'integer', 'ai_key' => 'encrypted'];

    /** Null if there is no key, or if it can't be read because APP_KEY has changed. */
    public function aiKey(): ?string
    {
        try {
            return $this->ai_key ?: null;
        } catch (DecryptException) {
            return null;
        }
    }

    public function aiReady(): bool
    {
        return $this->ai_enabled && $this->aiKey() !== null && ! config('practicedesk.demo');
    }

    public function colors(): array
    {
        return Brand::colors($this->color);
    }

    public function initials(): string
    {
        $words = preg_split('/[^\pL\pN]+/u', $this->name, -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
    }
}
