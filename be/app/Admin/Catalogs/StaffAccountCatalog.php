<?php

namespace App\Admin\Catalogs;

use App\Enums\StaffRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Staff sign-in accounts, each with one role picked from the User roles list (admin or any staff role).
 * Passwords are never shown; leaving the password blank when editing keeps the current one.
 * Accounts are switched off rather than deleted, so the payments, check-ins and audits they did keep their name.
 *
 * @extends Catalog<User>
 */
class StaffAccountCatalog extends Catalog
{
    protected function model(): string
    {
        return User::class;
    }

    public function query(): Builder
    {
        return User::query()->with('roles')->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'email' => $record->email,
            'role' => $record->roles->pluck('name')->join(', '),
            'status' => self::activeLabel((bool) $record->is_active),
            'created' => $record->created_at?->toDateString(),
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($record?->id)],
            'role' => ['required', 'string', Rule::exists('user_roles', 'name')->where('is_active', true)],
            'password' => [$record === null ? 'required' : 'nullable', 'string', 'min:8', 'confirmed'],
            'status' => ['nullable', 'in:Active,Inactive'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
        if (filled($data['password'] ?? null)) {
            $attributes['password'] = $data['password']; // hashed by the User model's cast
        }

        return $attributes;
    }

    public function save(array $data, ?Model $record = null): Model
    {
        $role = Role::query()->where('name', $data['role'])->where('is_active', true)->firstOrFail();
        if ($record !== null) {
            $this->keepAnActiveAdmin($record, $role, ($data['status'] ?? 'Active') === 'Active');
        }

        return DB::transaction(function () use ($data, $record, $role) {
            $user = parent::save($data, $record);
            $user->roles()->sync([$role->id]);

            // A switched-off account, or one whose password was changed, is signed out on every device.
            if (! $user->is_active || ($record !== null && filled($data['password'] ?? null))) {
                $user->tokens()->delete();
            }

            return $this->find($user->id);
        });
    }

    public function deletionBlocker(Model $record): ?string
    {
        return 'Staff accounts are kept so their work stays on record. Set the account to Inactive instead.';
    }

    /** Someone must always be able to open the admin portal. */
    private function keepAnActiveAdmin(User $user, Role $role, bool $active): void
    {
        $staysAdmin = $role->code === StaffRole::Admin->value;
        if (! $user->hasRole(StaffRole::Admin) || ($staysAdmin && $active)) {
            return;
        }

        $anotherAdmin = User::query()->whereKeyNot($user->id)->where('is_active', true)
            ->whereHas('roles', fn ($roles) => $roles->where('code', StaffRole::Admin->value)->where('is_active', true))
            ->exists();
        if (! $anotherAdmin) {
            throw ValidationException::withMessages([
                $staysAdmin ? 'status' : 'role' => 'This is the only active admin account. Add another admin before changing it.',
            ]);
        }
    }
}
