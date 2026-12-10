<?php

declare(strict_types=1);

namespace App\Ai\Tool;

/**
 * Shared JSON-Schema envelope for MCP tool arguments.
 */
final class Schemas
{
    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $required
     *
     * @return array<string, mixed>
     */
    public static function object(array $properties, array $required = []): array
    {
        $schema = [
            'type' => 'object',
            'properties' => $properties,
        ];

        if ([] !== $required) {
            $schema['required'] = $required;
        }

        $schema['additionalProperties'] = false;

        return $schema;
    }
}
