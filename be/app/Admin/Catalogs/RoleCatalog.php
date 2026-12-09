<?php

namespace App\Admin\Catalogs;

use App\Enums\StaffRole;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Role;
use App\Security\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Staff roles. The seven roles are built in (App\Enums\StaffRole) and what each can do is fixed in
 * App\Security\Permissions, so roles cannot be added or deleted and their codes never change. The portal can
 * rename a role, edit its description and switch it off (an inactive role grants nothing); admin stays active.
 * People get a role on the Staff accounts page.
 *
 * @extends Catalog<Role>
 */
class RoleCatalog extends Catalog
{
    protected function model(): string
    {
        return Role::class;
    }

    public function query(): Builder
    {
        return Role::query()->withCount('users')->orderBy('id');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'code' => $record->code,
            'access' => ($role = StaffRole::tryFrom($record->code)) ? Permissions::describe($role) : 'Nothing (not a built-in role)',
            'level' => $record->access_level,
            'scope' => $record->permission_scope,
            'assigned' => (string) $record->users_count,
            'status' => self::activeLabel($record->is_active),
            'builtIn' => self::isBuiltIn($record) ? 'Yes' : 'No',
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'level' => ['required', 'in:Full access,Admin portal,Manager,Supervisor,Staff'],
            'scope' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'in:Active,Inactive', ...($record?->code === StaffRole::Admin->value ? [Rule::in(['Active'])] : [])],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'access_level' => $data['level'],
            'permission_scope' => $data['scope'],
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
    }

    public function save(array $data, ?Model $record = null): Model
    {
        if ($record === null) {
            throw new FrontOfficeRuleException('Staff roles are built in. Give people a role on the Staff accounts page.');
        }

        return parent::save($data, $record);
    }

    public function deletionBlocker(Model $record): ?string
    {
        if (self::isBuiltIn($record)) {
            return "{$record->name} is a built-in role that controls permissions. Set it inactive instead.";
        }

        return $record->users_count > 0 ? "{$record->users_count} staff still hold {$record->name}. Move them to another role first." : null;
    }

    private static function isBuiltIn(Role $role): bool
    {
        return StaffRole::tryFrom($role->code) !== null;
    }
}
