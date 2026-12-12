<?php

namespace App\Enums;

enum SubmissionStatus: string
{
    case Pending = 'pending';
    case Submitted = 'submitted';
    case Failed = 'failed';

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Submitted => 'success',
            self::Failed => 'danger',
        };
    }
}
