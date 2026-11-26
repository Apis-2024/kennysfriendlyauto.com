<?php

declare(strict_types=1);

namespace App\Support;

final class PublicBrand
{
    public static function name(string $name): string
    {
        $name = trim($name);

        // Keep older environment branding from exposing the retired display name.
        // The registered name, when required, belongs in site.legal_name instead.
        return preg_match('/^Selective Wheels(?: LLC)?$/i', $name) === 1 ? "Kenny's Friendly Services" : $name;
    }
}
