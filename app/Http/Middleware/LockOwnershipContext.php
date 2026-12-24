<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Page;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class LockOwnershipContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $actor = $request->user();
        $ids = [$actor->id, $actor->accountOwnerId()];
        $bindings = [];
        foreach (['page', 'account', 'employee'] as $key) {
            $model = $request->route($key);
            if ($model instanceof Page || $model instanceof User) {
                $bindings[$key] = $model;
                $ids[] = $model instanceof Page ? $model->owner_user_id : $model->accountOwnerId();
                if ($model instanceof User) {
                    $ids[] = $model->id;
                }
            }
        }
        $destinationKeys = $request->is('api/v1/page-assignments/*', 'api/v1/accounts/*/membership')
            ? ['owner_user_id']
            : ($request->is('api/v1/accounts', 'api/v1/invitations') ? ['account_owner_id'] : []);
        foreach ($destinationKeys as $key) {
            if (! \is_string($request->input($key))) {
                continue;
            }

            $ids[] = $request->input($key);
        }

        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);

        return $this->withLocks($ids, function () use ($request, $next, $actor, $bindings): Response {
            $fresh = User::query()->findOrFail($actor->id);
            abort_unless($fresh->hasActiveAccount() && $fresh->authentication_version === $actor->authentication_version, 401);
            abort_unless(
                $fresh->accountOwnerId() === $actor->accountOwnerId(),
                409,
                'Account membership changed. Reload before saving.',
            );
            $fresh->withAccessToken($actor->currentAccessToken());
            $request->setUserResolver(fn (): User => $fresh);
            Auth::setUser($fresh);

            foreach ($bindings as $key => $model) {
                $current = $model instanceof Page
                    ? Page::withoutGlobalScopes()->findOrFail($model->id)
                    : User::query()->findOrFail($model->id);
                $before = $model instanceof Page ? $model->owner_user_id : $model->accountOwnerId();
                $after = $current instanceof Page ? $current->owner_user_id : $current->accountOwnerId();
                abort_unless($before === $after, 409, 'Ownership changed. Reload before saving.');
                $request->route()->setParameter($key, $current);
            }

            return $next($request);
        });
    }

    /** @param list<string> $ids @param Closure(): Response $operation */
    private function withLocks(array $ids, Closure $operation): Response
    {
        if ($ids === []) {
            return $operation();
        }
        // Request serialization must not keep database transactions open during remote I/O
        // or defer the media lifecycle's after-commit cleanup until after response shaping.
        $driver = config('cache.stores.'.config('cache.default').'.driver');
        $store = \in_array($driver, ['array', 'null', 'octane', 'failover'], true) ? 'file' : config('cache.default');
        $id = array_shift($ids);
        // Octane kills a request at its wall-clock limit without running finally, so a
        // longer TTL only prolongs the lockout a killed request leaves behind.
        $limit = (int) config('octane.max_execution_time');
        try {
            return Cache::store($store)
                ->lock('ownership-request:'.$id, $limit > 0 ? $limit * 2 : 300)
                ->block(10, fn (): Response => $this->withLocks($ids, $operation));
        } catch (LockTimeoutException) {
            abort(409, 'Account is busy. Reload and try again.');
        }
    }
}
