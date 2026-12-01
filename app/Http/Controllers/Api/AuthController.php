<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        if (!$request->hasSession()) {
            return $this->sessionMissingResponse();
        }

        $data = $request->validated();

        $value = User::normalizeUsername($data['login']);

        $credentials = [
            'username' => $value,
            'password' => $data['password'],
        ];

        $remember = (bool) ($data['remember'] ?? false);

        if ($value === null || !Auth::guard('web')->validate($credentials)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 422);
        }

        // Only a correct password reveals that the account is still waiting.
        $user = User::where('username', $value)->first();
        if ($user?->isPendingApproval()) {
            return response()->json([
                'message' => 'Your account is waiting for approval. You can sign in once an administrator approves it.',
            ], 403);
        }

        // Deactivated accounts must not authenticate, even with a correct
        // password. Keep the response generic so it does not confirm status.
        if (!$user || $user->is_active === false) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 422);
        }

        Auth::guard('web')->login($user, $remember);

        $request->session()->regenerate();
        $request->session()->forget('active_role_id');

        return response()->json([
            'message' => 'Logged in.',
            'user' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'username' => $request->user()->username,
                'email' => $request->user()->email,
            ],
        ]);
    }

    /**
     * "Log in as Guest": passwordless sign-in to the configured guest
     * account, which must be a viewer-only (read-only) account. The account
     * is created on first use, so a fresh database needs no seeding.
     */
    public function guest(Request $request): JsonResponse
    {
        if (!$request->hasSession()) {
            return $this->sessionMissingResponse();
        }

        $guest = User::where('email', config('auth.guest_email'))->first() ?? $this->createGuestAccount();

        // An existing account that was deactivated or given more roles is
        // refused as is, never repaired here.
        if (!$guest->is_active || !$guest->isViewerOnly()) {
            return response()->json([
                'message' => 'Document tracking is not available right now.',
            ], 503);
        }

        Auth::guard('web')->login($guest);

        $request->session()->regenerate();
        $request->session()->forget('active_role_id');

        return response()->json([
            'message' => 'Logged in as guest.',
            'user' => [
                'id' => $guest->id,
                'name' => $guest->name,
                'username' => $guest->username,
                'email' => $guest->email,
            ],
        ]);
    }

    /**
     * A stateless request reaching a session-auth endpoint means the browser
     * host is missing from SANCTUM_STATEFUL_DOMAINS (or SESSION_DOMAIN points
     * at a different host). Return a clear error instead of the framework's
     * raw "Session store not set on request" exception.
     */
    private function sessionMissingResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Session is not available. Open the app through the configured URL and check SANCTUM_STATEFUL_DOMAINS.',
        ], 419);
    }

    private function createGuestAccount(): User
    {
        $viewerRole = Role::firstOrCreate(
            ['code' => 'viewer'],
            ['name' => 'Viewer', 'description' => 'Read-only access.']
        );

        // Guests sign in without a password, so this one is random and never shown.
        $guest = User::firstOrCreate(
            ['email' => config('auth.guest_email')],
            [
                'name' => 'Guest Viewer',
                'password' => Hash::make(Str::random(40)),
                'is_active' => true,
                'approved_at' => now(),
            ]
        );

        if ($guest->wasRecentlyCreated) {
            $guest->roles()->attach($viewerRole->id);
        }

        return $guest->load('roles');
    }

    public function me(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['user' => null], 200);
        }

        $user->load(['roles', 'office']);
        $roles = $user->roles->sortBy('pivot.created_at')->map(fn ($r) => [
            'id' => $r->id,
            'code' => $r->code,
            'name' => $r->name,
        ])->values();
        $selectedId = $request->hasSession() ? $request->session()->get('active_role_id') : null;
        $active = $roles->firstWhere('id', $selectedId);
        if (!$active) {
            $active = $roles->first();
            if ($request->hasSession()) $request->session()->forget('active_role_id');
        }

            return response()->json([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'office' => Office::mini($user->office),
                    'roles' => $active ? [$active] : [],
                    'available_roles' => $roles,
                    'active_role_id' => $active['id'] ?? null,
                ],
            ]);
    }

    public function switchRole(Request $request): JsonResponse
    {
        if (!$request->hasSession()) {
            return $this->sessionMissingResponse();
        }

        $data = $request->validate(['role_id' => ['required', 'integer']]);
        $roles = $request->user()->roles()->pluck('roles.id');
        if ($roles->count() < 2 || !$roles->contains((int) $data['role_id'])) {
            return response()->json(['message' => 'That role is not available for this account.'], 422);
        }

        $request->session()->put('active_role_id', (int) $data['role_id']);

        return $this->me($request);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logged out.',
        ]);
    }
}
