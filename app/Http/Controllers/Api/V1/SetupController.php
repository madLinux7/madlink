<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\SetupRequest;
use App\Http\Resources\UserResource;
use App\Models\Page;
use App\Models\User;
use App\Rules\AvailablePageSlug;
use App\Theming\DesignConfigDefaults;
use App\Theming\ThemeRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SetupController extends Controller
{
    public function status(): JsonResponse
    {
        return response()->json([
            'data' => ['needs_setup' => User::count() === 0],
            'message' => 'Success',
            'errors' => null,
        ]);
    }

    public function complete(SetupRequest $request): JsonResponse
    {
        if (User::query()->exists()) {
            return $this->alreadyCompleted();
        }

        $data = $request->validated();
        $theme = app(ThemeRegistry::class)->requireAvailable('aviditas');

        try {
            // No read may precede the insert here: SQLite fails a read-then-write transaction with a lock
            // error while a parallel setup holds the write lock, but lets a write-first one wait for it.
            $user = DB::transaction(function () use ($data, $theme): User {
                /** @var User $user */
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'], // cast to hashed via model
                    'role' => AccountRole::Superadmin,
                    'is_active' => true,
                ]);

                // Generate a unique slug from the name
                $baseSlug = Str::slug($data['name']);
                $slug = $baseSlug === '' || AvailablePageSlug::isReserved($baseSlug) ? 'my-page' : $baseSlug;

                Page::create([
                    'owner_user_id' => $user->id,
                    'slug' => $slug,
                    'title' => $data['name'],
                    'is_published' => false,
                    'theme' => $theme->slug,
                    'theme_config' => DesignConfigDefaults::standard($theme),
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // A parallel setup won the single-superadmin index; this request's rows are rolled back.
            return $this->alreadyCompleted();
        }

        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $request->session()->put([
            'authentication_version' => $user->authentication_version,
            'authentication.last_activity_at' => now()->getTimestamp(),
        ]);

        return response()->json([
            'data' => ['user' => new UserResource($user)],
            'message' => 'Setup complete.',
            'errors' => null,
        ], 201);
    }

    private function alreadyCompleted(): JsonResponse
    {
        return response()->json([
            'data' => null,
            'message' => 'Setup already completed.',
            'errors' => null,
        ], 409);
    }
}
