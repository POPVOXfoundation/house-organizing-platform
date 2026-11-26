<?php

namespace App\Authority;

/**
 * Every act type the backbone accepts. Anything not listed here cannot be
 * submitted through the API.
 */
class ActRegistry
{
    /** @var array<string, ActType> */
    protected array $types = [];

    /** @param iterable<ActType> $types */
    public function __construct(iterable $types)
    {
        foreach ($types as $type) {
            $this->types[$type->name()] = $type;
        }
    }

    public function get(string $name): ActType
    {
        return $this->types[$name] ?? throw new ActRejected("Unknown act type [{$name}].", 'unknown_act_type');
    }

    public function has(string $name): bool
    {
        return isset($this->types[$name]);
    }

    /** @return array<string, ActType> */
    public function all(): array
    {
        return $this->types;
    }
}
