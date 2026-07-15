<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Organizations\Services\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Plugins\RidingLessons\Models\LessonType;

class LessonTypeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'lesson_types' => LessonType::active()->orderBy('name')->get()
                ->map(fn (LessonType $type) => $this->payload($type)),
        ]);
    }

    public function store(Request $request, CurrentOrganization $currentOrg): JsonResponse
    {
        $type = LessonType::create($this->validatePayload($request, $currentOrg));

        return response()->json(['lesson_type' => $this->payload($type)], 201);
    }

    public function update(Request $request, CurrentOrganization $currentOrg, LessonType $lessonType): JsonResponse
    {
        $lessonType->update($this->validatePayload($request, $currentOrg, updating: true));

        return response()->json(['lesson_type' => $this->payload($lessonType)]);
    }

    public function destroy(LessonType $lessonType): JsonResponse
    {
        // Types stay attached to historical lessons; deactivate instead of deleting.
        $lessonType->update(['is_active' => false]);

        return response()->json(['deactivated' => true]);
    }

    /** @return array<string, mixed> */
    private function payload(LessonType $type): array
    {
        return [
            'uuid' => $type->uuid,
            'name' => $type->name,
            'duration_minutes' => $type->duration_minutes,
            'price' => $type->price,
            'currency' => $type->currency,
            'vat_rate_id' => $type->vat_rate_id,
            'is_active' => $type->is_active,
        ];
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request, CurrentOrganization $currentOrg, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:255'],
            'duration_minutes' => [$required, 'integer', 'min:5', 'max:480'],
            'price' => [$required, 'numeric', 'min:0', 'max:99999'],
            'vat_rate_id' => [
                'nullable',
                Rule::exists('vat_rates', 'id')->where('organization_id', $currentOrg->id()),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
