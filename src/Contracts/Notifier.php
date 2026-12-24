<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Contracts;

use Livewire\Component;

/**
 * Shows the page's success and error messages, for example as toasts.
 * Set config('access-center.notifier') to the class name.
 */
interface Notifier
{
    /**
     * @param  'success'|'error'|'warning'|'info'  $type
     */
    public function notify(Component $page, string $type, string $message): void;
}
