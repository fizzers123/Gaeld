<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Organizations\Services\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Plugins\RidingLessons\Models\GoogleConnection;
use Plugins\RidingLessons\Services\Google\GoogleAuthService;
use Plugins\RidingLessons\Services\Google\GoogleSyncService;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Kick off the OAuth flow. Runs inside the full org middleware stack, so
     * the org context is trustworthy here — it travels to the callback in an
     * encrypted state parameter.
     */
    public function connect(Request $request, CurrentOrganization $currentOrg, GoogleAuthService $auth): RedirectResponse
    {
        if (! $auth->isConfigured()) {
            return redirect('/lessons/app')->with('error', 'Google ist nicht konfiguriert.');
        }

        $state = Crypt::encrypt([
            'organization_id' => $currentOrg->id(),
            'user_id' => $request->user()->id,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away($auth->authUrl($state, $this->redirectUri()));
    }

    /**
     * OAuth callback — deliberately OUTSIDE the org middleware (Google
     * redirects here without our org session context); auth-only.
     */
    public function callback(Request $request, GoogleAuthService $auth, GoogleSyncService $sync): RedirectResponse
    {
        try {
            $state = Crypt::decrypt((string) $request->query('state'));
        } catch (Throwable) {
            return redirect('/lessons/app?google=error');
        }

        if (($state['expires'] ?? 0) < now()->timestamp
            || ($state['user_id'] ?? null) !== $request->user()->id) {
            return redirect('/lessons/app?google=error');
        }

        if ($request->query('error') || ! $request->query('code')) {
            return redirect('/lessons/app?google=denied');
        }

        try {
            $tokens = $auth->exchangeCode((string) $request->query('code'), $this->redirectUri());
        } catch (Throwable) {
            return redirect('/lessons/app?google=error');
        }

        $connection = GoogleConnection::withoutGlobalScope('organization')->updateOrCreate(
            ['organization_id' => $state['organization_id']],
            [
                'user_id' => $state['user_id'],
                'access_token' => $tokens['access_token'],
                // Google omits the refresh token on re-consent of an existing
                // grant; keep the previous one in that case.
                ...($tokens['refresh_token'] !== '' ? ['refresh_token' => $tokens['refresh_token']] : []),
                'token_expires_at' => now()->addSeconds($tokens['expires_in']),
                'google_email' => $tokens['email'],
            ],
        );

        try {
            $sync->ensureCalendar($connection);
        } catch (Throwable) {
            // Calendar creation can be retried by the next pull; don't fail the connect.
        }

        return redirect('/lessons/app?google=connected');
    }

    public function status(CurrentOrganization $currentOrg, GoogleAuthService $auth): JsonResponse
    {
        $connection = GoogleConnection::withoutGlobalScope('organization')
            ->where('organization_id', $currentOrg->id())
            ->first();

        return response()->json([
            'configured' => $auth->isConfigured(),
            'connected' => $connection !== null,
            'google_email' => $connection?->google_email,
            'calendar_id' => $connection?->calendar_id,
            'last_synced_at' => $connection?->last_synced_at?->toIso8601String(),
        ]);
    }

    public function disconnect(CurrentOrganization $currentOrg): JsonResponse
    {
        GoogleConnection::withoutGlobalScope('organization')
            ->where('organization_id', $currentOrg->id())
            ->delete();

        return response()->json(['connected' => false]);
    }

    private function redirectUri(): string
    {
        return url('/lessons/google/callback');
    }
}
