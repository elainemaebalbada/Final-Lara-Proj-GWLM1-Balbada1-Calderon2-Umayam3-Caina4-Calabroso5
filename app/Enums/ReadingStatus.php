<?php

namespace App\Enums;

enum ReadingStatus: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case FLAGGED = 'FLAGGED';
    case BILLED = 'BILLED';
    case VOIDED = 'VOIDED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Submitted',
            self::FLAGGED => 'Flagged',
            self::BILLED => 'Billed',
            self::VOIDED => 'Voided',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isEditable(): bool
    {
        return $this === self::DRAFT;
    }

    public function isBillable(): bool
    {
        return $this === self::SUBMITTED;
    }

    public function isFinal(): bool
    {
        return in_array($this, [
            self::BILLED,
            self::VOIDED,
        ], true);
    }
}
