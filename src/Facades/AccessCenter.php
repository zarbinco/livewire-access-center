<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Facades;

use Illuminate\Support\Facades\Facade;
use Zarbinco\AccessCenter\Contracts\PeopleDirectory;
use Zarbinco\AccessCenter\Contracts\PermissionCatalog;
use Zarbinco\AccessCenter\Contracts\RoleDetailsStore;
use Zarbinco\AccessCenter\Support\Features;
use Zarbinco\AccessCenter\Support\Icons;

/**
 * @method static Features features()
 * @method static Icons icons()
 * @method static \Zarbinco\AccessCenter\AccessCenter catalog(PermissionCatalog|string $catalog)
 * @method static \Zarbinco\AccessCenter\AccessCenter people(PeopleDirectory|string $directory)
 * @method static \Zarbinco\AccessCenter\AccessCenter roleDetails(RoleDetailsStore|string $store)
 * @method static \Zarbinco\AccessCenter\Data\Snapshot snapshot(\Illuminate\Contracts\Auth\Authenticatable|null $viewer = null)
 * @method static \Zarbinco\AccessCenter\Changes\ChangeSet changes()
 * @method static \Zarbinco\AccessCenter\Data\ChangeResult apply(array<array-key, mixed>|\Zarbinco\AccessCenter\Changes\ChangeSet $changes, \Illuminate\Contracts\Auth\Authenticatable|null $actor = null)
 * @method static int signOutEverywhere(\Illuminate\Database\Eloquent\Model|int|string $person, \Illuminate\Contracts\Auth\Authenticatable|null $actor = null)
 * @method static PermissionCatalog permissionCatalog()
 * @method static list<array{key: string, label: string}> permissionGroups()
 * @method static PeopleDirectory peopleDirectory()
 * @method static RoleDetailsStore roleDetailsStore()
 * @method static string|null labelColumn(string $table)
 * @method static string guard()
 * @method static string ability(string $action = 'manage')
 * @method static list<string>|null abilityList(string $action)
 * @method static list<string> superRoles()
 * @method static list<string> protectedRoles()
 * @method static bool isSuperRole(string $role)
 * @method static bool isProtectedRole(string $role)
 * @method static bool holdsSuperRole(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static string|null font()
 * @method static string|null path()
 * @method static bool isRtl(string|null $locale = null)
 * @method static string formatNumber(int $number)
 *
 * @see \Zarbinco\AccessCenter\AccessCenter
 */
final class AccessCenter extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Zarbinco\AccessCenter\AccessCenter::class;
    }
}
