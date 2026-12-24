<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Facades;

use Illuminate\Support\Facades\Facade;
use Zarbinco\AccessCenter\Support\Features;

/**
 * @method static Features features()
 * @method static string guard()
 * @method static string ability(string $action = 'manage')
 * @method static list<string> superRoles()
 * @method static list<string> protectedRoles()
 * @method static bool isSuperRole(string $role)
 * @method static bool isProtectedRole(string $role)
 * @method static bool holdsSuperRole(\Illuminate\Contracts\Auth\Authenticatable $user)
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
