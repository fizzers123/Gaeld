<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Contacts\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Slim contact list for the SPA's customer picker (org-scoped by the
 * Contact model's global scope), plus quick-add for new customers
 * straight from the lesson form.
 */
class ContactLookupController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'contacts' => Contact::query()
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'email'])
                ->map(fn (Contact $contact) => $this->payload($contact)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        // Subset of ContactValidationRules::store() — the quick-add form asks
        // for name + phone (WhatsApp is the main channel); everything else can
        // be filled in later in the core Contacts UI.
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $contact = Contact::create([
            ...$validated,
            'type' => 'individual',
        ]);

        return response()->json(['contact' => $this->payload($contact)], 201);
    }

    /** @return array<string, mixed> */
    private function payload(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'has_email' => filled($contact->email),
        ];
    }
}
