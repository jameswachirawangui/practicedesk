<?php

namespace App\Support;

use App\Models\Firm;

/** The firm whose data this request may see. Set from the signed-in user, never from the request. */
class Tenant
{
    private static ?Firm $firm = null;

    public static function set(?Firm $firm): void
    {
        self::$firm = $firm;
    }

    public static function firm(): ?Firm
    {
        return self::$firm;
    }

    public static function id(): ?int
    {
        return self::$firm?->id;
    }

    /** Run a piece of work as one firm, then go back. */
    public static function as(Firm $firm, callable $work): mixed
    {
        $before = self::$firm;
        self::$firm = $firm;
        try {
            return $work();
        } finally {
            self::$firm = $before;
        }
    }
}
