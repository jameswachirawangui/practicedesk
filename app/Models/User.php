<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Not limited to a firm automatically, because signing in happens before the firm is known. Use inFirm(). */
class User extends Authenticatable
{
    protected $fillable = ['grade_id', 'manager_id', 'name', 'email', 'password', 'role', 'weekly_hours', 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'active' => 'boolean', 'weekly_hours' => 'float'];

    protected static function booted(): void
    {
        static::creating(fn (User $u) => $u->firm_id ??= Tenant::id());
    }

    public function scopeInFirm(Builder $q): void
    {
        $q->where($this->qualifyColumn('firm_id'), Tenant::id() ?? 0);
    }

    /** People from another firm are "not found" when named in a web address. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->where('firm_id', Tenant::id() ?? 0);
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function lineManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function isPartner(): bool
    {
        return $this->role === 'partner';
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function leads(): bool
    {
        return $this->isPartner() || $this->isManager();
    }

    public function initials(): string
    {
        $w = preg_split('/\s+/u', trim($this->name));

        return mb_strtoupper(mb_substr($w[0], 0, 1).(count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
    }
}
