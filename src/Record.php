<?php

namespace Vediana\RepositorySwitcher;

use JsonSerializable;

final readonly class Record implements JsonSerializable
{
    /** @param array<string, mixed> $attributes */
    public function __construct(public int $id, public array $attributes) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id] + $this->attributes;
    }
}
