<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Notifiers;

use Livewire\Component;
use Zarbinco\AccessCenter\Contracts\Notifier;

/**
 * The package's own toast. It sends the browser event
 * "access-center-notify" with { type, message }, which the page shows and
 * your own script may listen to as well.
 */
final class ToastNotifier implements Notifier
{
    public function notify(Component $page, string $type, string $message): void
    {
        $page->dispatch('access-center-notify', type: $type, message: $message);
    }
}
