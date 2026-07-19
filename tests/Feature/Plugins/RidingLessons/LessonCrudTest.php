<?php

namespace Tests\Feature\Plugins\RidingLessons;

use App\Domains\Contacts\Models\Contact;
use App\Domains\Organizations\Models\Organization;
use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Models\Lesson;

class LessonCrudTest extends RidingLessonsTestCase
{
    public function test_store_creates_planned_lesson_with_price_from_type(): void
    {
        $type = $this->makeLessonType(['price' => '120.00', 'duration_minutes' => 45]);

        $response = $this->actAsOrg()->postJson('/lessons/api/lessons', [
            'contact_id' => $this->customer->id,
            'lesson_type_uuid' => $type->uuid,
            'starts_at' => now()->addDay()->toIso8601String(),
        ]);

        $response->assertCreated();
        $response->assertJsonPath('lesson.status', 'planned');
        $response->assertJsonPath('lesson.contact.name', 'Anna Muster');

        $lesson = Lesson::where('uuid', $response->json('lesson.uuid'))->firstOrFail();
        $this->assertEquals('120.00', (string) $lesson->price);
        // ends_at derived from the type's duration.
        $this->assertEquals(45, $lesson->starts_at->diffInMinutes($lesson->ends_at));
        $this->assertEquals($this->org->id, $lesson->organization_id);
    }

    public function test_store_rejects_contact_from_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignContact = Contact::create([
            'organization_id' => $foreignOrg->id,
            'name' => 'Fremde Kundin',
        ]);

        $this->actAsOrg()
            ->postJson('/lessons/api/lessons', [
                'contact_id' => $foreignContact->id,
                'starts_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['contact_id']);
    }

    public function test_reviewed_lesson_cannot_be_edited(): void
    {
        $lesson = $this->makeLesson(['status' => LessonStatus::Confirmed]);

        $this->actAsOrg()
            ->patchJson("/lessons/api/lessons/{$lesson->uuid}", ['price' => '50.00'])
            ->assertStatus(422);

        $this->assertEquals('80.00', (string) $lesson->refresh()->price);
    }

    public function test_planned_lesson_can_be_edited(): void
    {
        $lesson = $this->makeLesson([
            'status' => LessonStatus::Planned,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
        ]);

        $this->actAsOrg()
            ->patchJson("/lessons/api/lessons/{$lesson->uuid}", ['price' => '50.00', 'location' => 'Halle 2'])
            ->assertOk()
            ->assertJsonPath('lesson.location', 'Halle 2');

        $this->assertEquals('50.00', (string) $lesson->refresh()->price);
    }

    public function test_invoiced_lesson_cannot_be_deleted(): void
    {
        $lesson = $this->makeLesson();
        $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm")->assertOk();
        $this->assertNotNull($lesson->refresh()->invoice_id);

        $this->actAsOrg()
            ->deleteJson("/lessons/api/lessons/{$lesson->uuid}")
            ->assertStatus(422);

        $this->assertNull($lesson->refresh()->deleted_at);
    }

    public function test_uninvoiced_lesson_can_be_deleted(): void
    {
        $lesson = $this->makeLesson(['status' => LessonStatus::Planned]);

        $this->actAsOrg()
            ->deleteJson("/lessons/api/lessons/{$lesson->uuid}")
            ->assertOk();

        $this->assertSoftDeleted('rl_lessons', ['id' => $lesson->id]);
    }

    public function test_cross_org_lesson_edit_is_not_found(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignLesson = $this->makeLesson(['organization_id' => $foreignOrg->id]);

        $this->actAsOrg()
            ->patchJson("/lessons/api/lessons/{$foreignLesson->uuid}", ['price' => '1.00'])
            ->assertNotFound();
    }

    public function test_contact_quick_add_creates_org_scoped_contact(): void
    {
        $response = $this->actAsOrg()->postJson('/lessons/api/contacts', [
            'name' => 'Neue Reitschülerin',
            'phone' => '079 123 45 67',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('contact.name', 'Neue Reitschülerin');

        $contact = Contact::findOrFail($response->json('contact.id'));
        $this->assertEquals($this->org->id, $contact->organization_id);
        $this->assertEquals('079 123 45 67', $contact->phone);

        // Immediately usable as a lesson's customer.
        $this->actAsOrg()
            ->postJson('/lessons/api/lessons', [
                'contact_id' => $contact->id,
                'starts_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();
    }

    public function test_contact_quick_add_requires_name_and_phone(): void
    {
        $this->actAsOrg()
            ->postJson('/lessons/api/contacts', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone']);
    }

    public function test_lesson_type_destroy_deactivates_instead_of_deleting(): void
    {
        $type = $this->makeLessonType();

        $this->actAsOrg()
            ->deleteJson("/lessons/api/lesson-types/{$type->uuid}")
            ->assertOk();

        $this->assertFalse($type->refresh()->is_active);
        $this->assertDatabaseHas('rl_lesson_types', ['id' => $type->id]);

        // Deactivated types disappear from the picker.
        $uuids = collect($this->actAsOrg()->getJson('/lessons/api/lesson-types')->json('lesson_types'))
            ->pluck('uuid');
        $this->assertFalse($uuids->contains($type->uuid));
    }
}
