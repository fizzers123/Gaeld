<?php

namespace Tests\Feature\Plugins\RidingLessons;

use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Models\Invoice;
use Plugins\RidingLessons\Enums\LessonStatus;

class LessonReviewFlowTest extends RidingLessonsTestCase
{
    public function test_today_lists_only_lessons_awaiting_review(): void
    {
        $past = $this->makeLesson();
        $future = $this->makeLesson([
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'status' => LessonStatus::Planned,
        ]);
        $reviewed = $this->makeLesson(['status' => LessonStatus::Confirmed]);

        $response = $this->actAsOrg()->getJson('/lessons/api/today');

        $response->assertOk();
        $uuids = collect($response->json('lessons'))->pluck('uuid');
        $this->assertTrue($uuids->contains($past->uuid));
        $this->assertFalse($uuids->contains($future->uuid));
        $this->assertFalse($uuids->contains($reviewed->uuid));
    }

    public function test_confirming_a_lesson_drafts_an_invoice_with_correct_line(): void
    {
        $type = $this->makeLessonType(['price' => '95.00']);
        $lesson = $this->makeLesson(['lesson_type_id' => $type->id, 'price' => '95.00']);

        // Queue runs sync in tests, so the draft job executes inline.
        $response = $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm");

        $response->assertOk();
        $response->assertJsonPath('lesson.status', 'confirmed');

        $lesson->refresh();
        $this->assertEquals(LessonStatus::Confirmed, $lesson->status);
        $this->assertNotNull($lesson->invoice_id);

        $invoice = Invoice::withoutGlobalScopes()->find($lesson->invoice_id);
        $this->assertEquals(InvoiceStatus::Draft, $invoice->status);
        $this->assertEquals($this->customer->id, (int) $invoice->customer_id);
        $this->assertEquals('95.00', (string) $invoice->total);

        $line = $invoice->lines->first();
        $this->assertStringContainsString('Einzellektion', $line->description);
        $this->assertStringContainsString(
            $lesson->starts_at->timezone(config('riding-lessons.timezone'))->format('d.m.Y'),
            $line->description,
        );
        $this->assertEquals('95.00', (string) $line->unit_price);
    }

    public function test_confirming_without_contact_creates_no_invoice(): void
    {
        $lesson = $this->makeLesson(['contact_id' => null]);

        $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm")->assertOk();

        $lesson->refresh();
        $this->assertEquals(LessonStatus::Confirmed, $lesson->status);
        $this->assertNull($lesson->invoice_id);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
    }

    public function test_cancelling_creates_no_invoice(): void
    {
        $lesson = $this->makeLesson();

        $response = $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/cancel");

        $response->assertOk();
        $response->assertJsonPath('lesson.status', 'cancelled');
        $this->assertNull($lesson->refresh()->invoice_id);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
    }

    public function test_no_show_is_recorded(): void
    {
        $lesson = $this->makeLesson();

        $this->actAsOrg()
            ->postJson("/lessons/api/lessons/{$lesson->uuid}/cancel", ['no_show' => true])
            ->assertJsonPath('lesson.status', 'no_show');

        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
    }

    public function test_confirming_twice_is_rejected(): void
    {
        $lesson = $this->makeLesson();

        $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm")->assertOk();
        $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm")->assertStatus(422);
    }

    public function test_finalize_before_draft_exists_returns_409(): void
    {
        // Confirmed but the (queued) draft job has not produced an invoice yet.
        $lesson = $this->makeLesson(['status' => LessonStatus::Confirmed]);

        $this->actAsOrg()
            ->postJson("/lessons/api/lessons/{$lesson->uuid}/finalize-invoice", ['send' => false])
            ->assertStatus(409);
    }

    public function test_finalize_marks_invoice_sent(): void
    {
        $lesson = $this->makeLesson();
        $this->actAsOrg()->postJson("/lessons/api/lessons/{$lesson->uuid}/confirm")->assertOk();

        $response = $this->actAsOrg()
            ->postJson("/lessons/api/lessons/{$lesson->uuid}/finalize-invoice", ['send' => false]);

        $response->assertOk();
        $response->assertJsonPath('lesson.invoice.status', 'sent');
    }

    public function test_cross_org_lesson_is_not_found(): void
    {
        $foreignOrg = \App\Domains\Organizations\Models\Organization::factory()->create();
        $foreignLesson = $this->makeLesson(['organization_id' => $foreignOrg->id]);

        $this->actAsOrg()
            ->postJson("/lessons/api/lessons/{$foreignLesson->uuid}/confirm")
            ->assertNotFound();
    }
}
