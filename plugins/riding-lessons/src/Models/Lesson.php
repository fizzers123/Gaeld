<?php

namespace Plugins\RidingLessons\Models;

use App\Domains\Contacts\Models\Contact;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Organizations\Models\Organization;
use App\Support\Traits\BelongsToOrganization;
use App\Support\Traits\HasPublicUuid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Plugins\RidingLessons\Enums\LessonStatus;

/**
 * A single planned or held riding lesson for one customer.
 *
 * Confirming a lesson (after it happened) drafts an invoice via the core
 * Invoicing domain; the invoice_id links back to it.
 *
 * @property int $id
 * @property string $uuid
 * @property string $organization_id
 * @property int|null $contact_id
 * @property int|null $lesson_type_id
 * @property string|null $title
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $location
 * @property string $price
 * @property string $currency
 * @property LessonStatus $status
 * @property string|null $invoice_id
 * @property string|null $google_event_id
 * @property string|null $google_etag
 * @property Carbon|null $google_synced_at
 * @property Carbon|null $reviewed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 * @property-read Contact|null $contact
 * @property-read LessonType|null $lessonType
 * @property-read Invoice|null $invoice
 */
class Lesson extends Model
{
    use BelongsToOrganization, HasPublicUuid, SoftDeletes;

    protected $table = 'rl_lessons';

    protected $fillable = [
        'uuid',
        'organization_id',
        'contact_id',
        'lesson_type_id',
        'title',
        'starts_at',
        'ends_at',
        'location',
        'price',
        'currency',
        'status',
        'invoice_id',
        'google_event_id',
        'google_etag',
        'google_synced_at',
        'reviewed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'google_synced_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'price' => 'decimal:2',
            'status' => LessonStatus::class,
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<LessonType, $this> */
    public function lessonType(): BelongsTo
    {
        return $this->belongsTo(LessonType::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Lessons whose review decision is still open and whose time has passed.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query
            ->whereIn('status', LessonStatus::reviewable())
            ->where('ends_at', '<=', now());
    }

    public function isReviewable(): bool
    {
        return in_array($this->status, LessonStatus::reviewable(), true);
    }

    public function displayName(): string
    {
        return $this->title
            ?? $this->lessonType?->name
            ?? 'Reitstunde';
    }
}
