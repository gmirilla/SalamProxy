<?php

namespace App\Filament\Resources\NaicomSubmissions\Pages;

use App\Filament\Resources\NaicomSubmissions\NaicomSubmissionResource;
use Filament\Resources\Pages\ListRecords;

class ListNaicomSubmissions extends ListRecords
{
    protected static string $resource = NaicomSubmissionResource::class;
}
