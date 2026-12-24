<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Tests\Fixtures;

use Zarbinco\AccessCenter\Concerns\HasPermissionDetails;
use Zarbinco\AccessCenter\Contracts\DescribesPermission;

enum PostPermission: string implements DescribesPermission
{
    use HasPermissionDetails;

    case View = 'posts.view';
    case Publish = 'posts.publish';
    case Delete = 'posts.delete';

    public function label(): string
    {
        return match ($this) {
            self::View => 'See posts',
            self::Publish => 'Publish posts',
            self::Delete => 'Delete posts',
        };
    }

    public function description(): ?string
    {
        return $this === self::Publish ? 'Make a post visible to everyone.' : null;
    }

    public function requires(): array
    {
        return $this === self::View ? [] : [self::View, ['posts.update', 'posts.create']];
    }

    public function sensitive(): bool
    {
        return $this === self::Delete;
    }
}
