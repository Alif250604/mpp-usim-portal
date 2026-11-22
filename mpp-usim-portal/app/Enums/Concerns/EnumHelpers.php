<?php

namespace App\Enums\Concerns;

/**
 * Shared helpers for the portal's backed enums. Stored values are snake_case;
 * the interface shows readable labels such as "Revision requested" (sentence case since 22 Nov 2026).
 */
trait EnumHelpers
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public static function labelFor(?string $value): string
    {
        return $value === null ? '—' : (self::tryFrom($value)?->label() ?? $value);
    }
}
