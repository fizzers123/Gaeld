<?php

namespace Plugins\RidingLessons\Contracts;

use App\Domains\Invoicing\Models\Invoice;
use Plugins\RidingLessons\Models\Lesson;

/**
 * Contract for customer-facing messaging (e.g. WhatsApp). Nothing is bound
 * by default; a future plugin can `requires: ["riding-lessons"]`, implement
 * this interface and listen to LessonScheduled / LessonConfirmed.
 */
interface LessonMessenger
{
    public function sendLessonProposal(Lesson $lesson): void;

    public function sendInvoiceLink(Lesson $lesson, Invoice $invoice): void;
}
