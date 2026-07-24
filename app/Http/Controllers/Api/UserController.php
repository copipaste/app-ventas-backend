<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ResetPasswordRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        return UserResource::collection(User::orderBy('name')->get());
    }

    public function store(StoreUserRequest $request)
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
        ]);

        return response()->json(new UserResource($user), 201);
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $data = $request->validated();

        if ($request->user()->id === $user->id && $data['role'] !== $user->role->value) {
            abort(422, 'No puedes cambiar tu propio rol.');
        }

        $user->update($data);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'user.updated',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return new UserResource($user);
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            abort(422, 'No puedes eliminar tu propia cuenta.');
        }

        if ($user->isAdmin()) {
            abort(422, 'No se puede eliminar a un administrador.');
        }

        $user->tokens()->delete();
        $user->delete();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'user.deleted',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->noContent();
    }

    public function toggleActive(Request $request, User $user)
    {
        $user->forceFill(['is_active' => ! $user->is_active])->save();

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $user->is_active ? 'user.activated' : 'user.deactivated',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return new UserResource($user);
    }

    public function resetPassword(ResetPasswordRequest $request, User $user)
    {
        $user->forceFill(['password' => Hash::make($request->validated()['new_password'])])->save();

        $user->tokens()->delete();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'user.password_reset',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json(['message' => 'Contraseña reestablecida. Se cerraron todas las sesiones de este usuario.']);
    }
}
