<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after "Sign out everywhere" ended a person's sessions.
 */
final readonly class SessionsEnded
{
    use Dispatchable;

    public function __construct(
        public Authenticatable $actor,
        public Model $person,
        public int $sessions,
    ) {}
}
