<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;

#[Fillable([
    'service_number', 'rank', 'last_name', 'first_name', 'middle_name', 'suffix',
    'unit', 'district', 'station', 'designation', 'blood_type',
    'emergency_contact_name', 'emergency_contact_phone', 'status', 'consent_at', 'schedule_id',
])]
class Personnel extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'personnel';

    /** Suggestions only; the rank field accepts any text. */
    const RANKS = [
        'ADM', 'VADM', 'RADM', 'COMMO', 'CAPT', 'CDR', 'LCDR', 'LT', 'LTJG', 'ENS',
        'MCPO', 'SCPO', 'CPO', 'PO1', 'PO2', 'PO3', 'SN1', 'SN2', 'ASN', 'CIVILIAN',
    ];

    const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

    /** Columns accepted by the CSV import, in template order. */
    const IMPORT_COLUMNS = [
        'service_number', 'rank', 'last_name', 'first_name', 'middle_name', 'suffix',
        'unit', 'district', 'station', 'designation', 'blood_type',
        'emergency_contact_name', 'emergency_contact_phone',
    ];

    protected function casts(): array
    {
        return ['consent_at' => 'datetime'];
    }

    /** Shared by the form and the CSV import. */
    public static function rules(?self $personnel = null): array
    {
        return [
            'service_number' => ['required', 'string', 'max:30', Rule::unique('personnel')->ignore($personnel?->id)],
            'rank' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'unit' => ['required', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:150'],
            'station' => ['nullable', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:150'],
            'blood_type' => ['nullable', Rule::in(self::BLOOD_TYPES)],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'schedule_id' => ['nullable', 'integer', 'exists:schedules,id'],
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(Card::class)->latest('id');
    }

    /** Only one card per person may be active. */
    public function activeCard(): HasOne
    {
        return $this->hasOne(Card::class)->where('status', 'active');
    }

    /** Latest good (not spoiled) print that is not yet registered to a card: the card about to be tapped. */
    public function unregisteredPrint(): ?CardPrint
    {
        return $this->prints()->whereNull('spoiled_at')->whereDoesntHave('card')->first();
    }

    public function prints(): HasMany
    {
        return $this->hasMany(CardPrint::class)->latest('id');
    }

    public static function units(): array
    {
        return self::query()->distinct()->orderBy('unit')->pluck('unit')->all();
    }

    /** e.g. "Juan D. Dela Cruz Jr." */
    public function fullName(): string
    {
        $middle = $this->middle_name ? mb_substr($this->middle_name, 0, 1).'. ' : '';

        return trim("{$this->first_name} {$middle}{$this->last_name} {$this->suffix}");
    }
}
