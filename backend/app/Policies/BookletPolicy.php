<?php

declare(strict_types=1);

namespace App\Policies;

final class BookletPolicy extends ResourcePolicy
{
    protected function resource(): string
    {
        return 'booklets';
    }
}
