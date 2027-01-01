<?php

namespace App\Ai;

use Illuminate\Support\Collection;

/**
 * Swaps client names for codes before text leaves the app, and back afterwards.
 * People write "Twiga" for "Twiga Foods Ltd", so the first word counts too when only one client has it.
 * It can only hide names it recognises: a misspelt name is sent as typed.
 */
class NameMask
{
    /** @var array<string, string> lower-case name => code, longest first */
    private array $codes = [];

    /** @var array<string, string> code => the client's full name */
    private array $names = [];

    /** @param Collection<int, string> $clients client id => name */
    public function __construct(Collection $clients)
    {
        $first = fn (string $name) => mb_strtolower(preg_split('/\s+/u', trim($name))[0]);
        $counts = $clients->map($first)->countBy();
        $n = 0;
        foreach ($clients as $name) {
            $code = 'CLIENT-'.(++$n);
            $this->names[$code] = $name;
            $this->codes[mb_strtolower($name)] = $code;
            $word = $first($name);
            if (mb_strlen($word) >= 3 && $counts[$word] === 1) {
                $this->codes[$word] = $code;
            }
        }
        uksort($this->codes, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    }

    public function hide(string $text): string
    {
        foreach ($this->codes as $name => $code) {
            $text = preg_replace('/(?<![\pL\pN])'.preg_quote($name, '/').'(?![\pL\pN])/iu', $code, $text) ?? $text;
        }

        return $text;
    }

    public function restore(string $text): string
    {
        return preg_replace_callback('/CLIENT-\d+/', fn ($m) => $this->names[$m[0]] ?? $m[0], $text) ?? $text;
    }
}
