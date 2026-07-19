<?php

namespace Plugins\RidingLessons\Models;

use App\Domains\Organizations\Models\Organization;
use App\Domains\Users\Models\User;
use App\Support\Traits\BelongsToOrganization;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Google Calendar OAuth connection, one per organization.
 *
 * @property int $id
 * @property string $organization_id
 * @property int $user_id
 * @property string $access_token
 * @property string $refresh_token
 * @property Carbon $token_expires_at
 * @property string|null $google_email
 * @property string|null $calendar_id
 * @property string|null $sync_token
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 * @property-read User $user
 */
class GoogleConnection extends Model
{
    use BelongsToOrganization;

    protected $table = 'rl_google_connections';

    protected $fillable = [
        'organization_id',
        'user_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'google_email',
        'calendar_id',
        'sync_token',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tokenNeedsRefresh(): bool
    {
        return $this->token_expires_at->subMinutes(5)->isPast();
    }
}
