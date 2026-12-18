<?php

declare(strict_types=1);

namespace App\Policies;

/** House booklet template (Settings → Booklet template): owner-level, so only roles with booklet-template.update. */
final class BookletTemplatePolicy extends ResourcePolicy
{
    protected function resource(): string
    {
        return 'booklet-template';
    }
}
