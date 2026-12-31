<?php

namespace boundstate\eventful\gql\types;

use craft\gql\base\SingularTypeInterface;
use craft\gql\GqlEntityRegistry;
use GraphQL\Error\UserError;
use GraphQL\Type\Definition\ScalarType;

/**
 * The GraphQL type for saving an Event Date field, which can only be cleared for now.
 *
 * Rejects other values, since the field would read them as empty and clear the date.
 */
class EventDateInput extends ScalarType implements SingularTypeInterface
{
    public static function getName(): string
    {
        return 'EventfulEventDateInput';
    }

    public static function getType(): self
    {
        return GqlEntityRegistry::getOrCreate(self::getName(), fn (): self => new self([
            'name' => self::getName(),
            'description' => 'Event dates can’t be saved with GraphQL yet, only cleared with `null`.',
        ]));
    }

    public function serialize($value): mixed
    {
        return $value;
    }

    public function parseValue($value): never
    {
        // GraphQL doesn't parse `null`
        throw new UserError('Event dates can’t be saved with GraphQL yet, only cleared with `null`.');
    }

    public function parseLiteral($valueNode, ?array $variables = null): never
    {
        $this->parseValue($valueNode);
    }
}
