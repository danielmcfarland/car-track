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
    /** Fuels with their own chart colour (DVLA name => CSS class), in stacking order. Anything else is "Other". */
    public const FUEL_GROUPS = [
        'PETROL' => 'petrol',
        'DIESEL' => 'diesel',
        'HYBRID ELECTRIC' => 'hybrid',
        'ELECTRICITY' => 'electric',
        'OTHER' => 'other',
    ];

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

    public function fuelGroup(): string
    {
        $fuel = strtoupper($this->fuel_type ?? '');

        return isset(self::FUEL_GROUPS[$fuel]) ? $fuel : 'OTHER';
    }

    /** Engine size as usually quoted: litres to one decimal place. */
    public function engineSize(): string
    {
        return $this->engine_capacity
            ? number_format(max(0.1, $this->engine_capacity / 1000), 1).' L'
            : 'Not recorded';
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
