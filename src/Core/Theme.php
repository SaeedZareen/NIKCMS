<?php
declare(strict_types=1);
namespace NikCms\Core;

final class Theme
{
    /** @var list<string> */
    public const ALL = ['vega', 'nova', 'maia', 'lyra', 'mira', 'luma', 'sera', 'rhea'];
    public const DEFAULT = 'mira';

    public static function valid(string $theme): bool
    {
        return in_array($theme, self::ALL, true);
    }
}
