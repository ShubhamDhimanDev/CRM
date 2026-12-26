<?php

namespace App\Modules\Platform\Access;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

/**
 * spatie's registrar with a fast lookup of one permission by its name
 * (DES-0003, TASK-0142). Spatie has such an index too, but only for its own
 * model class; with ours it compares every permission on every check, and a
 * page checks the rights of every row.
 *
 * It keeps no answers about users: the index only says where a name is in the
 * list spatie has loaded, and is made again whenever spatie loads that list
 * anew. Everything it does not know is left to spatie.
 */
class IndexedPermissionRegistrar extends PermissionRegistrar
{
    /**
     * The loaded list the index belongs to.
     *
     * @var Collection<int, Model>|null
     */
    private ?Collection $indexed = null;

    /**
     * @var array<string, array<string, Model>> Guard name => permission name => permission
     */
    private array $byName = [];

    /**
     * @param  array<string, mixed>  $params
     * @return Collection<int, Model>
     */
    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        $permission = $onlyOne ? $this->indexedPermission($params) : null;

        return $permission === null ? parent::getPermissions($params, $onlyOne) : new Collection([$permission]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function indexedPermission(array $params): ?Model
    {
        $name = $params['name'] ?? null;
        $guardName = $params['guard_name'] ?? null;

        // The list is not loaded yet or was cleared: spatie loads it.
        if (count($params) !== 2 || ! is_string($name) || ! is_string($guardName) || ! $this->permissions instanceof Collection) {
            return null;
        }

        if ($this->indexed !== $this->permissions) {
            $this->index($this->permissions);
        }

        $permission = $this->byName[$guardName][$name] ?? null;

        // The models are shared, so one could have been renamed in the meantime.
        return $permission !== null && $permission->getAttribute('name') === $name && $permission->getAttribute('guard_name') === $guardName
            ? $permission
            : null;
    }

    /**
     * @param  Collection<int, Model>  $permissions
     */
    private function index(Collection $permissions): void
    {
        $this->indexed = $permissions;
        $this->byName = [];

        foreach ($permissions as $permission) {
            $name = $permission->getAttribute('name');
            $guardName = $permission->getAttribute('guard_name');

            if (is_string($name) && is_string($guardName)) {
                $this->byName[$guardName][$name] ??= $permission;
            }
        }
    }
}
