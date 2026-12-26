<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recorded_on', 'mileage'])]
class MileageRecord extends Model
{
    protected function casts(): array
    {
        return [
            'recorded_on' => 'date',
            'mileage' => 'integer',
        ];
    }
}
