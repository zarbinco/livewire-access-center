<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Zarbinco\AccessCenter\Data\AppliedChange;

/**
 * Fired once after a change set is saved, with everything it did. Listen to
 * it to keep an audit log.
 */
final readonly class AccessChanged
{
    use Dispatchable;

    /**
     * @param  list<AppliedChange>  $changes
     */
    public function __construct(
        public Authenticatable $actor,
        public string $guard,
        public array $changes,
    ) {}
}
