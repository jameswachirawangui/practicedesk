<?php

namespace App\Support;

/** Works out readable colours from the one colour a firm chooses. */
class Brand
{
    /** @return array{accent:string,on:string,text:string,soft:string,dark_text:string,dark_soft:string} */
    public static function colors(string $hex): array
    {
        $hex = preg_match('/^#[0-9a-f]{6}$/i', $hex) ? $hex : config('practicedesk.default_color');

        return [
            'accent' => $hex,
            // White if it reads well on the firm's colour, then ink, then black. One of them always does.
            'on' => collect(['#FFFFFF', '#12232A'])->first(fn ($c) => self::contrast($hex, $c) >= 4.5, '#000000'),
            'text' => self::until($hex, '#000000', '#FFFFFF'),
            'soft' => self::mix($hex, '#FFFFFF', 0.91),
            'dark_text' => self::until($hex, '#FFFFFF', '#16262C'),
            'dark_soft' => self::mix($hex, '#16262C', 0.75),
        ];
    }

    /** Move a colour towards another in small steps until it is readable on the background. */
    private static function until(string $hex, string $towards, string $background): string
    {
        for ($i = 0; $i <= 20; $i++) {
            $c = self::mix($hex, $towards, $i / 20);
            if (self::contrast($c, $background) >= 4.6) {
                return $c;
            }
        }

        return $towards;
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $c = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private static function mix(string $a, string $b, float $share): string
    {
        [$x, $y] = [self::rgb($a), self::rgb($b)];

        return sprintf('#%02X%02X%02X', ...array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $share), [0, 1, 2]));
    }
}
