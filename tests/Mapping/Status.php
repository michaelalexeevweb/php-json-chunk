<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

enum Status: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}
