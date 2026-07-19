<?php

namespace Tests\Feature\Plugins\RidingLessons;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Models\Account;
use App\Domains\Contacts\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Plugins\RidingLessons\Enums\LessonStatus;
use Plugins\RidingLessons\Models\Lesson;
use Plugins\RidingLessons\Models\LessonType;
use Plugins\RidingLessons\RidingLessonsServiceProvider;
use Tests\TestCase;
use Tests\Traits\WithAuthenticatedOrganization;

// The Plugins\RidingLessons PSR-4 mapping and the plugin-local vendor
// autoload normally come from the core plugin loader, which phpunit.xml
// turns off (PLUGINS_ENABLED=false). Register both at file-load time so
// test files can extend plugin classes at declaration time.
(function (): void {
    $pluginDir = dirname(__DIR__, 4).'/plugins/riding-lessons';

    // The plugin's composer loader registers itself FIRST (prepend), which
    // would make Application::inferBasePath() point at the plugin dir — pin
    // the real base path before requiring it.
    $_ENV['APP_BASE_PATH'] ??= dirname(__DIR__, 4);

    $vendor = $pluginDir.'/vendor/autoload.php';
    if (file_exists($vendor)) {
        require_once $vendor;
    }

    $src = $pluginDir.'/src/';
    spl_autoload_register(function (string $class) use ($src): void {
        $prefix = 'Plugins\\RidingLessons\\';
        if (str_starts_with($class, $prefix)) {
            $file = $src.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
    });
})();

/**
 * phpunit.xml disables plugin auto-discovery (PLUGINS_ENABLED=false), so this
 * base class registers the riding-lessons provider directly and runs its
 * migrations inside the test transaction (Postgres DDL rolls back cleanly).
 */
abstract class RidingLessonsTestCase extends TestCase
{
    use RefreshDatabase, WithAuthenticatedOrganization;

    protected Contact $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(RidingLessonsServiceProvider::class);
        $this->artisan('migrate', ['--path' => 'plugins/riding-lessons/migrations'])->run();

        $this->setUpOrganization();

        // Ledger accounts required by the core invoicing actions.
        Account::create(['organization_id' => $this->org->id, 'code' => '1100', 'name' => 'Accounts Receivable', 'type' => AccountType::Asset->value]);
        Account::create(['organization_id' => $this->org->id, 'code' => '3000', 'name' => 'Revenue', 'type' => AccountType::Revenue->value]);
        Account::create(['organization_id' => $this->org->id, 'code' => '1020', 'name' => 'Bank', 'type' => AccountType::Asset->value]);
        Account::create(['organization_id' => $this->org->id, 'code' => '2200', 'name' => 'VAT Output', 'type' => AccountType::Liability->value]);
        Account::create(['organization_id' => $this->org->id, 'code' => '3900', 'name' => 'Rounding', 'type' => AccountType::Revenue->value]);

        $this->customer = Contact::create([
            'organization_id' => $this->org->id,
            'name' => 'Anna Muster',
            'email' => 'anna@example.ch',
        ]);
    }

    protected function makeLessonType(array $attributes = []): LessonType
    {
        return LessonType::create(array_merge([
            'name' => 'Einzellektion',
            'duration_minutes' => 60,
            'price' => '80.00',
            'currency' => 'CHF',
            'is_active' => true,
        ], $attributes));
    }

    protected function makeLesson(array $attributes = []): Lesson
    {
        return Lesson::create(array_merge([
            'contact_id' => $this->customer->id,
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHours(2),
            'price' => '80.00',
            'currency' => 'CHF',
            'status' => LessonStatus::AwaitingReview,
        ], $attributes));
    }
}
