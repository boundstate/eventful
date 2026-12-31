<?php

use boundstate\eventful\fields\EventDate;
use GraphQL\GraphQL;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;

/**
 * Returns the arguments a mutation receives, or the error message.
 */
function saveEventDate(string $arguments, ?array $variables = null): array|string
{
    $argument = (new EventDate(['handle' => 'eventDate']))->getContentGqlMutationArgumentType();
    $schema = new Schema([
        'query' => new ObjectType(['name' => 'Query', 'fields' => ['ping' => Type::string()]]),
        'mutation' => new ObjectType(['name' => 'Mutation', 'fields' => ['save' => [
            'type' => Type::string(),
            'args' => [
                'eventDate' => $argument,
                // as in a Matrix field
                'nested' => new InputObjectType(['name' => 'Nested', 'fields' => ['eventDate' => $argument]]),
            ],
            'resolve' => fn (mixed $source, array $arguments): string => json_encode($arguments),
        ]]]),
    ]);

    $query = $variables === null
        ? "mutation { save($arguments) }"
        : "mutation (\$date: EventfulEventDateInput) { save($arguments) }";
    $result = GraphQL::executeQuery($schema, $query, variableValues: $variables)->toArray();

    return isset($result['errors']) ? $result['errors'][0]['message'] : json_decode($result['data']['save'], true);
}

it('rejects dates, instead of clearing the field', function (string $arguments, ?array $variables = null) {
    expect(saveEventDate($arguments, $variables))->toContain('Event dates can’t be saved with GraphQL yet, only cleared with `null`.');
})->with([
    'string' => ['eventDate: "2026-08-01T10:00:00Z"'],
    'empty string' => ['eventDate: ""'],
    'object' => ['eventDate: { start: "2026-08-01" }'],
    'nested' => ['nested: { eventDate: "2026-08-01" }'],
    'variable' => ['eventDate: $date', ['date' => '2026-08-01']],
    'object variable' => ['eventDate: $date', ['date' => ['start' => '2026-08-01']]],
]);

it('can clear the field', function (string $arguments, ?array $variables = null) {
    expect(saveEventDate($arguments, $variables))->toBe(['eventDate' => null]);
})->with([
    'null' => ['eventDate: null'],
    'variable' => ['eventDate: $date', ['date' => null]],
]);
