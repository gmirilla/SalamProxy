<?php

namespace App\Enums;

enum SubmissionStatus: string
{
    case Pending = 'pending';
    case Submitted = 'submitted';
    case Failed = 'failed';
    /** NAICOM took the request but did not say it succeeded. Check before resending. */
    case Unconfirmed = 'unconfirmed';

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Submitted => 'success',
            self::Failed => 'danger',
            self::Unconfirmed => 'info',
        };
    }
}
