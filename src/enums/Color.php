<?php

namespace boundstate\eventful\enums;

enum Color: string
{
    // Each color is legible behind white text (contrast of at least 3:1) and
    // not too close to the control panel's red (#dc2626). They're ordered so
    // that each one is as distinct as possible from the ones before it, so
    // that calendars with only a few sources get distinct colors.
    case PEACOCK = '#0099e1';
    case BASIL = '#007f48';
    case GRAPE = '#922aa5';
    case COCOA = '#7b564b';
    case BEETROOT = '#b31f57';
    case BLUEBERRY = '#3c52b0';
    case AMETHYST = '#a069ab';
    case EUCALYPTUS = '#009487';
    case COBALT = '#3084ef';
    case LAVENDAR = '#7585c7';
    case GRAPHITE = '#616161';
    case CHERRY_BLOSSOM = '#e12661';

    /** @deprecated */
    case BANANA = '#fcbe41';
    /** @deprecated */
    case CITRON = '#e7c351';
    /** @deprecated */
    case AVOCADO = '#bfc948';
    /** @deprecated */
    case MANGO = '#f8922c';
    /** @deprecated */
    case WISTERIA = '#b39cd7';
    /** @deprecated */
    case PISTACHIO = '#75b14d';
    /** @deprecated */
    case SAGE = '#00b47b';
    /** @deprecated */
    case FLAMINGO = '#ee7c75';
    /** @deprecated */
    case BIRCH = '#a79a8e';
    /** @deprecated */
    case PUMPKIN = '#f86d25';
    /** @deprecated */
    case TOMATO = '#de141a';
    /** @deprecated */
    case TANGERINE = '#fe542f';

    /**
     * Returns the color for the given index.
     */
    public static function at(int $index): string
    {
        $values = self::values();

        return $values[$index % count($values)];
    }

    /**
     * Returns the colors that are assigned to event sources by default.
     */
    private static function values(): array
    {
        $cases = array_filter(Color::cases(), fn (Color $color): bool => ! $color->isDeprecated());

        return array_column($cases, 'value');
    }

    private function isDeprecated(): bool
    {
        return match ($this) {
            self::BANANA,
            self::CITRON,
            self::AVOCADO,
            self::MANGO,
            self::WISTERIA,
            self::PISTACHIO,
            self::SAGE,
            self::FLAMINGO,
            self::BIRCH,
            self::PUMPKIN,
            self::TOMATO,
            self::TANGERINE => true,
            default => false,
        };
    }
}
