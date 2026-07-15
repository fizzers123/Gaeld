<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Organizations\Services\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Plugins\RidingLessons\Controllers\Concerns\PresentsLessons;
use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Events\LessonScheduled;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Models\LessonType;

class LessonController extends Controller
{
    use PresentsLessons;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $lessons = Lesson::query()
            ->with(['contact', 'lessonType', 'invoice'])
            ->when($validated['from'] ?? null, fn ($q, $from) => $q->where('starts_at', '>=', $from))
            ->when($validated['to'] ?? null, fn ($q, $to) => $q->where('starts_at', '<', $to))
            ->orderBy('starts_at')
            ->limit(500)
            ->get();

        return response()->json([
            'lessons' => $lessons->map(fn (Lesson $lesson) => $this->lessonPayload($lesson)),
        ]);
    }

    public function store(Request $request, CurrentOrganization $currentOrg): JsonResponse
    {
        $validated = $this->validatePayload($request, $currentOrg);

        $lessonType = isset($validated['lesson_type_uuid'])
            ? LessonType::where('uuid', $validated['lesson_type_uuid'])->firstOrFail()
            : null;

        $startsAt = \Carbon\Carbon::parse($validated['starts_at']);
        $endsAt = isset($validated['ends_at'])
            ? \Carbon\Carbon::parse($validated['ends_at'])
            : $startsAt->copy()->addMinutes($lessonType?->duration_minutes ?? 60);

        $lesson = Lesson::create([
            'contact_id' => $validated['contact_id'] ?? null,
            'lesson_type_id' => $lessonType?->id,
            'title' => $validated['title'] ?? null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'location' => $validated['location'] ?? null,
            'price' => $validated['price'] ?? $lessonType?->price ?? 0,
            'currency' => $lessonType?->currency ?? 'CHF',
            'status' => LessonStatus::Planned,
            'notes' => $validated['notes'] ?? null,
        ]);

        LessonScheduled::dispatch($lesson);

        return response()->json(
            ['lesson' => $this->lessonPayload($lesson->load(['contact', 'lessonType']))],
            201,
        );
    }

    public function update(Request $request, CurrentOrganization $currentOrg, Lesson $lesson): JsonResponse
    {
        if ($lesson->status->isFinal()) {
            return response()->json([
                'message' => 'Reviewed lessons can no longer be edited.',
            ], 422);
        }

        $validated = $this->validatePayload($request, $currentOrg, updating: true);

        if (isset($validated['lesson_type_uuid'])) {
            $validated['lesson_type_id'] = LessonType::where('uuid', $validated['lesson_type_uuid'])
                ->firstOrFail()->id;
        }
        unset($validated['lesson_type_uuid']);

        $lesson->update($validated);

        return response()->json([
            'lesson' => $this->lessonPayload($lesson->fresh(['contact', 'lessonType', 'invoice'])),
        ]);
    }

    public function destroy(Lesson $lesson): JsonResponse
    {
        if ($lesson->invoice_id !== null) {
            return response()->json([
                'message' => 'Invoiced lessons cannot be deleted.',
            ], 422);
        }

        $lesson->delete();

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request, CurrentOrganization $currentOrg, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'contact_id' => [
                'nullable',
                Rule::exists('contacts', 'id')->where('organization_id', $currentOrg->id()),
            ],
            'lesson_type_uuid' => [
                'nullable',
                Rule::exists('rl_lesson_types', 'uuid')->where('organization_id', $currentOrg->id()),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'starts_at' => [$required, 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
