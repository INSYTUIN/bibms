<?php

namespace App;

use Illuminate\Support\Str;

final class RegistryId
{
    public const HOUSEHOLD_PATTERN = '/^(?:HH-)?(?!0+$)([0-9]{1,4})$/iD';

    public static function purokName(string $name): string
    {
        $name = Str::squish($name);
        if (preg_match('/^(?:purok[ -]*)?0*([0-9]+)$/iD', $name, $matches)) {
            return 'Purok '.$matches[1];
        }

        return $name;
    }

    public static function household(string $number): ?string
    {
        if (! preg_match(self::HOUSEHOLD_PATTERN, trim($number), $matches)) {
            return null;
        }

        return sprintf('HH-%04d', $matches[1]);
    }

    public static function purok(int $id): string
    {
        return sprintf('PRK-%04d', $id);
    }

    public static function resident(int $id): string
    {
        return sprintf('RES-%06d', $id);
    }

    public static function parse(string $value, string $prefix): ?int
    {
        if (! preg_match('/^'.$prefix.'-0*([1-9][0-9]{0,18})$/iD', $value, $matches)) {
            return null;
        }

        return filter_var($matches[1], FILTER_VALIDATE_INT) ?: null;
    }
}
