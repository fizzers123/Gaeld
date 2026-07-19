<?php

namespace Plugins\RidingLessons\Controllers\Concerns;

use Plugins\RidingLessons\Models\Lesson;

trait PresentsLessons
{
    /** @return array<string, mixed> */
    protected function lessonPayload(Lesson $lesson): array
    {
        $timezone = config('riding-lessons.timezone');

        return [
            'uuid' => $lesson->uuid,
            'title' => $lesson->displayName(),
            // Raw title (nullable) — the edit form must not persist the display fallback.
            'raw_title' => $lesson->title,
            'contact' => $lesson->contact ? [
                'id' => $lesson->contact->id,
                'name' => $lesson->contact->name,
                'has_email' => filled($lesson->contact->email),
            ] : null,
            'lesson_type' => $lesson->lessonType ? [
                'uuid' => $lesson->lessonType->uuid,
                'name' => $lesson->lessonType->name,
            ] : null,
            'starts_at' => $lesson->starts_at->timezone($timezone)->toIso8601String(),
            'ends_at' => $lesson->ends_at->timezone($timezone)->toIso8601String(),
            'location' => $lesson->location,
            'price' => $lesson->price,
            'currency' => $lesson->currency,
            'status' => $lesson->status->value,
            'notes' => $lesson->notes,
            'invoice' => $lesson->invoice ? [
                'id' => $lesson->invoice->id,
                'number' => $lesson->invoice->number,
                'status' => $lesson->invoice->status->value,
                'total' => $lesson->invoice->total,
            ] : null,
        ];
    }
}
