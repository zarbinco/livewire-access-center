<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Contracts;

use Zarbinco\AccessCenter\Data\Finding;
use Zarbinco\AccessCenter\Data\Snapshot;

/**
 * A check of your own, shown with the built-in findings of the page, such
 * as "every driver needs a verified ID". It runs on the saved state when
 * the page opens and after changes are applied.
 */
interface FindingCheck
{
    /**
     * @return iterable<Finding>
     */
    public function findings(Snapshot $snapshot): iterable;
}
