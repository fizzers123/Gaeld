<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Contacts\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * Slim contact list for the SPA's customer picker (org-scoped by the
 * Contact model's global scope).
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
                ->map(fn (Contact $contact) => [
                    'id' => $contact->id,
                    'name' => $contact->name,
                    'has_email' => filled($contact->email),
                ]),
        ]);
    }
}
