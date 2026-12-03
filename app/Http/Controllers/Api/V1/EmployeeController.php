<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeePermissionsUpdateRequest;
use App\Http\Requests\EmployeeUpdateRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class EmployeeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountService $accounts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manageEmployees', User::class);

        return $this->success(
            EmployeeResource::collection($request->user()->employees()->with('pageAccesses')->orderBy('name')->get()),
        );
    }

    public function update(EmployeeUpdateRequest $request, User $employee): JsonResponse
    {
        return $this->success(new EmployeeResource($this->accounts->update(
            $request->user(),
            $employee,
            $request->validated(),
            $request,
        )));
    }

    public function permissions(EmployeePermissionsUpdateRequest $request, User $employee): JsonResponse
    {
        return $this->success(new EmployeeResource($this->accounts->updatePermissions(
            $request->user(),
            $employee,
            $request->validated(),
        )));
    }

    public function destroy(Request $request, User $employee): JsonResponse
    {
        Gate::authorize('manageEmployee', $employee);
        $this->accounts->delete($request->user(), $employee);

        return $this->success(null, 'Employee deleted.');
    }
}
