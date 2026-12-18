<?php

namespace App\Models;

use Database\Factories\SpaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'capacity', 'opening_time', 'closing_time', 'is_active'])]
class Space extends Model
{
    /** @use HasFactory<SpaceFactory> */
    use HasFactory;

    /**
     * Stored as timestamptz: keep the UTC offset and microseconds when writing.
     * See specs/001-reserva-facil-mvp/evidence/phase3.md.
     */
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Opening time as local "H:i" text (the column is a local time of day).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function openingTime(): Attribute
    {
        return Attribute::make(get: fn (?string $value) => $value === null ? null : substr($value, 0, 5));
    }

    /**
     * Closing time as local "H:i" text (the column is a local time of day).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function closingTime(): Attribute
    {
        return Attribute::make(get: fn (?string $value) => $value === null ? null : substr($value, 0, 5));
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
