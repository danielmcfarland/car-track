<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['registration', 'make', 'model', 'fuel_type', 'engine_capacity', 'first_registered_on'])]
class Vehicle extends Model
{
    protected function casts(): array
    {
        return [
            'engine_capacity' => 'integer',
            'first_registered_on' => 'date',
        ];
    }

    public static function normaliseRegistration(string $registration): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $registration));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MileageRecord, $this> */
    public function mileageRecords(): HasMany
    {
        return $this->hasMany(MileageRecord::class);
    }

    /** @return HasOne<MileageRecord, $this> */
    public function latestMileage(): HasOne
    {
        return $this->hasOne(MileageRecord::class)->ofMany(['recorded_on' => 'max', 'id' => 'max']);
    }
}
