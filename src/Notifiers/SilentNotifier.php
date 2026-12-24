<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Notifiers;

use Livewire\Component;
use Zarbinco\AccessCenter\Contracts\Notifier;

/**
 * Shows nothing: config('access-center.notifier') set to null or 'none'.
 */
final class SilentNotifier implements Notifier
{
    public function notify(Component $page, string $type, string $message): void {}
}
