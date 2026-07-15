<?php

namespace Plugins\RidingLessons\Jobs;

use App\Domains\Invoicing\Actions\CreateInvoiceAction;
use App\Domains\Invoicing\DTOs\CreateInvoiceData;
use App\Domains\Invoicing\Services\InvoiceNumberGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Drafts an invoice for a confirmed lesson via the core Invoicing domain.
 *
 * Runs in queue context where the organization global scope is a no-op,
 * so the organization_id is carried explicitly from the lesson.
 */
class CreateLessonInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private int $lessonId) {}

    public function handle(CreateInvoiceAction $createInvoice, InvoiceNumberGenerator $numberGenerator): void
    {
        $lesson = Lesson::withoutGlobalScope('organization')
            ->with('lessonType')
            ->findOrFail($this->lessonId);

        if ($lesson->invoice_id !== null) {
            Log::info("Riding lessons: lesson {$lesson->uuid} already has an invoice, skipping.");

            return;
        }

        if (! $lesson->contact_id) {
            Log::warning("Riding lessons: lesson {$lesson->uuid} has no contact, cannot invoice.");

            return;
        }

        $timezone = config('riding-lessons.timezone');
        $dueDays = (int) config('riding-lessons.invoice_due_days');

        $payload = [
            'organization_id' => $lesson->organization_id,
            'customer_id' => (string) $lesson->contact_id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays($dueDays)->toDateString(),
            'currency' => $lesson->currency,
            'lines' => [[
                'description' => sprintf(
                    '%s – %s',
                    $lesson->displayName(),
                    $lesson->starts_at->timezone($timezone)->format('d.m.Y H:i'),
                ),
                'quantity' => '1',
                'unit_price' => (string) $lesson->price,
                'vat_rate_id' => $lesson->lessonType?->vat_rate_id,
            ]],
        ];

        // Auto-generate the invoice number, retrying up to 3 times on a unique
        // constraint race, mirroring InvoiceController::store.
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $payload['number'] = $numberGenerator->next($lesson->organization_id, null, now()->year);

            try {
                $invoice = $createInvoice->execute(CreateInvoiceData::fromArray($payload));
                break;
            } catch (QueryException $e) {
                $sqlState = $e->errorInfo[0] ?? (string) $e->getCode();
                $isNumberConflict = $sqlState === '23505'
                    && str_contains($e->getMessage(), 'invoices_organization_id_number_unique');

                if (! $isNumberConflict || $attempt === 3) {
                    throw $e;
                }
            }
        }

        // Quiet update: the Google sync observer (Phase 4) must not re-fire
        // for bookkeeping-only changes.
        $lesson->invoice_id = $invoice->id;
        $lesson->saveQuietly();
    }
}
