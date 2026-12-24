<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Notifiers;

use Livewire\Component;
use Zarbinco\AccessCenter\Contracts\Notifier;

/**
 * MaryUI's toast, for apps that place <x-toast /> in their layout. The
 * package does not need MaryUI for anything else.
 */
final class MaryNotifier implements Notifier
{
    private const array CSS = [
        'success' => 'alert-success',
        'error' => 'alert-error',
        'warning' => 'alert-warning',
        'info' => 'alert-info',
    ];

    public function notify(Component $page, string $type, string $message): void
    {
        $toast = [
            'type' => $type,
            'title' => $message,
            'description' => null,
            'position' => null,
            'icon' => '',
            'css' => self::CSS[$type],
            'timeout' => 3000,
            'noProgress' => false,
            'progressClass' => null,
        ];

        $page->js('window.toast?.('.json_encode(['toast' => $toast], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR).')');
    }
}
