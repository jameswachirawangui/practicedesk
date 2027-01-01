<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** A working week, Monday to Sunday. */
class Week
{
    private function __construct(public readonly CarbonImmutable $start) {}

    public static function of(?string $date): self
    {
        try {
            $d = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : CarbonImmutable::today();
        } catch (\Throwable) {
            $d = CarbonImmutable::today();
        }

        return new self($d->startOfWeek(CarbonImmutable::MONDAY)->startOfDay());
    }

    public static function current(): self
    {
        return self::of(null);
    }

    public function previous(): self
    {
        return new self($this->start->subWeek());
    }

    public function next(): self
    {
        return new self($this->start->addWeek());
    }

    /** @return list<CarbonImmutable> */
    public function days(): array
    {
        return array_map(fn ($i) => $this->start->addDays($i), range(0, 6));
    }

    public function key(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function label(): string
    {
        $end = $this->start->addDays(6);

        return $this->start->format($this->start->month === $end->month ? 'j' : 'j M').' to '.$end->format('j M Y');
    }
}
