<?php

namespace App\Enums;

enum Role: string
{
    case Operations = 'operations';
    case Audit = 'audit';
    case Compliance = 'compliance';
    case It = 'it';

    public function label(): string
    {
        return match ($this) {
            self::Operations => 'Operations',
            self::Audit => 'Audit',
            self::Compliance => 'Compliance',
            self::It => 'IT',
        };
    }

    /** Roles allowed to retry failed NAICOM submissions. */
    public static function canRetry(): array
    {
        return [self::Operations, self::It];
    }
}
