<?php

namespace Plugins\RidingLessons\Models;

use App\Domains\Organizations\Models\Organization;
use App\Support\Traits\BelongsToOrganization;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Duolingo-style review streak, one row per organization.
 *
 * @property int $id
 * @property string $organization_id
 * @property int $current_streak
 * @property int $longest_streak
 * @property string|null $last_review_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 */
class ReviewStreak extends Model
{
    use BelongsToOrganization;

    protected $table = 'rl_review_streaks';

    protected $fillable = [
        'organization_id',
        'current_streak',
        'longest_streak',
        'last_review_date',
    ];

    protected function casts(): array
    {
        return [
            'current_streak' => 'integer',
            'longest_streak' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
