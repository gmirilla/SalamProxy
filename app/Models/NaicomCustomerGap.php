<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NaicomCustomerGap extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public const FIELDS = [
        'nin' => 'NIN', 'birthday' => 'Birthday', 'gender' => 'Gender', 'addressState' => 'State',
        'firstName' => 'First name', 'surname' => 'Surname', 'cacRegNo' => 'CAC number', 'sector' => 'Sector',
        'clientPhoneNo' => 'Valid phone', 'clientEmail' => 'Valid email',
    ];

    protected function casts(): array
    {
        return ['next_expiry' => 'date', 'refreshed_at' => 'datetime'];
    }

    /** @return list<string> */
    public function classList(): array
    {
        return array_values(array_filter(explode(',', (string) $this->classes)));
    }

    /** @return list<string> */
    public function missingLabels(): array
    {
        return array_values(array_map(fn ($f) => self::FIELDS[$f] ?? $f, array_filter(explode(',', $this->missing))));
    }
}
