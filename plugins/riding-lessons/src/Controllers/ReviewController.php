<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Invoicing\Actions\FinalizeInvoiceAction;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Exceptions\InvalidInvoiceStateException;
use App\Domains\Invoicing\Services\InvoiceMailerService;
use App\Domains\Organizations\Services\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Plugins\RidingLessons\Actions\CancelLessonAction;
use Plugins\RidingLessons\Actions\ConfirmLessonAction;
use Plugins\RidingLessons\Controllers\Concerns\PresentsLessons;
use Plugins\RidingLessons\Exceptions\InvalidLessonStateException;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Services\StreakService;

/**
 * Endpoints backing the daily swipe review.
 */
class ReviewController extends Controller
{
    use PresentsLessons;

    public function today(CurrentOrganization $currentOrg, StreakService $streaks): JsonResponse
    {
        $lessons = Lesson::query()
            ->awaitingReview()
            ->with(['contact', 'lessonType', 'invoice'])
            ->orderBy('starts_at')
            ->get();

        return response()->json([
            'lessons' => $lessons->map(fn (Lesson $lesson) => $this->lessonPayload($lesson)),
            'streak' => $streaks->current($currentOrg->id()),
        ]);
    }

    public function confirmLesson(Lesson $lesson, ConfirmLessonAction $action): JsonResponse
    {
        try {
            $action->execute($lesson);
        } catch (InvalidLessonStateException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'lesson' => $this->lessonPayload($lesson->fresh(['contact', 'lessonType', 'invoice'])),
        ]);
    }

    public function cancelLesson(Request $request, Lesson $lesson, CancelLessonAction $action): JsonResponse
    {
        $validated = $request->validate(['no_show' => ['sometimes', 'boolean']]);

        try {
            $action->execute($lesson, (bool) ($validated['no_show'] ?? false));
        } catch (InvalidLessonStateException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'lesson' => $this->lessonPayload($lesson->fresh(['contact', 'lessonType', 'invoice'])),
        ]);
    }

    /**
     * One-tap "finalize & send" for the drafted lesson invoice.
     */
    public function finalizeInvoice(
        Request $request,
        Lesson $lesson,
        FinalizeInvoiceAction $finalize,
        InvoiceMailerService $mailer,
    ): JsonResponse {
        $invoice = $lesson->invoice;

        if (! $invoice) {
            // The draft is created by a queued job right after confirmation.
            return response()->json([
                'message' => 'Invoice is still being created — try again in a moment.',
            ], 409);
        }

        $send = $request->boolean('send', true);

        try {
            if ($invoice->status === InvoiceStatus::Draft) {
                $invoice = $finalize->execute($invoice);
            }

            if ($send) {
                $invoice = $mailer->sendInvoice($invoice);
            }
        } catch (InvalidInvoiceStateException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'lesson' => $this->lessonPayload($lesson->fresh(['contact', 'lessonType', 'invoice'])),
        ]);
    }
}
