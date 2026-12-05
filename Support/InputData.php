<?php

declare(strict_types=1);

namespace Studeo\Forum\Support;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use ReflectionClass;
use ReflectionProperty;

/**
 * @implements Arrayable<string, mixed>
 */
abstract readonly class InputData implements Arrayable, JsonSerializable
{
    /**
     * Convert the InputData instance to an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $reflection = new ReflectionClass($this);
        $properties = $reflection->getProperties(ReflectionProperty::IS_PUBLIC);
        $array = [];

        foreach ($properties as $property) {
            $value = $property->getValue($this);
            $array[$property->getName()] = $this->serializeValue($value);
        }

        return $array;
    }

    private function serializeValue(mixed $value): mixed
    {
        if ($value instanceof Arrayable) {
            return $this->serializeValue($value->toArray());
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->serializeValue($item), $value);
        }

        return $value;
    }

    /**
     * Serialize the InputData to JSON.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
