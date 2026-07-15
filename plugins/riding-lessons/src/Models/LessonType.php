<?php

namespace Plugins\RidingLessons\Models;

use App\Domains\Accounting\Models\VatRate;
use App\Domains\Organizations\Models\Organization;
use App\Support\Traits\BelongsToOrganization;
use App\Support\Traits\HasPublicUuid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bookable lesson offering (e.g. "Privatstunde 60min") with its default
 * duration and price, copied onto each Lesson at planning time.
 *
 * @property int $id
 * @property string $uuid
 * @property string $organization_id
 * @property string $name
 * @property int $duration_minutes
 * @property string $price
 * @property string $currency
 * @property int|null $vat_rate_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 * @property-read VatRate|null $vatRate
 */
class LessonType extends Model
{
    use BelongsToOrganization, HasPublicUuid;

    protected $table = 'rl_lesson_types';

    protected $fillable = [
        'uuid',
        'organization_id',
        'name',
        'duration_minutes',
        'price',
        'currency',
        'vat_rate_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<VatRate, $this> */
    public function vatRate(): BelongsTo
    {
        return $this->belongsTo(VatRate::class);
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
