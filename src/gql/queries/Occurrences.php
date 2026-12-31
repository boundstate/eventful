<?php

namespace boundstate\eventful\gql\queries;

use boundstate\eventful\gql\OccurrenceArguments;
use boundstate\eventful\gql\resolvers\Occurrences as OccurrencesResolver;
use boundstate\eventful\gql\types\Occurrence;
use boundstate\eventful\transformers\ArrayTransformer;
use craft\gql\base\Query;
use craft\helpers\Gql as GqlHelper;
use GraphQL\Type\Definition\Type;

/**
 * The GraphQL queries for the occurrences of every event source that the schema can query.
 */
class Occurrences extends Query
{
    public static function getQueries(bool $checkToken = true): array
    {
        $sourceKeys = OccurrencesResolver::allowedSourceKeys();
        if ($checkToken && $sourceKeys === []) {
            return [];
        }

        $arguments = self::arguments($sourceKeys);

        return [
            'eventfulOccurrences' => [
                'type' => Type::listOf(Type::nonNull(Occurrence::getType())),
                'args' => [
                    ...$arguments,
                    'limit' => [
                        'name' => 'limit',
                        'type' => Type::int(),
                        'description' => sprintf('The most occurrences to return, up to %d.', ArrayTransformer::DEFAULT_LIMIT),
                    ],
                    'offset' => [
                        'name' => 'offset',
                        'type' => Type::int(),
                        'description' => 'The number of occurrences to skip.',
                    ],
                ],
                'resolve' => OccurrencesResolver::resolve(...),
                'description' => 'This query is used to query for occurrences of events, sorted by when they start.',
                'complexity' => GqlHelper::nPlus1Complexity(),
            ],
            'eventfulOccurrenceCount' => [
                'type' => Type::int(),
                'args' => $arguments,
                'resolve' => OccurrencesResolver::resolveCount(...),
                'description' => 'This query is used to return the number of occurrences of events.',
                'complexity' => GqlHelper::singleQueryComplexity(),
            ],
        ];
    }

    /**
     * @param  string[]  $sourceKeys
     */
    private static function arguments(array $sourceKeys): array
    {
        $arguments = [
            'sources' => [
                'type' => Type::listOf(Type::nonNull(Type::string())),
                'description' => sprintf(
                    'The event sources to query. Defaults to all of them: %s.',
                    implode(', ', array_map(fn (string $key): string => "`$key`", $sourceKeys)),
                ),
            ],
            'site' => [
                'type' => Type::listOf(Type::nonNull(Type::string())),
                'description' => 'The handles of the sites to query events in, or `*` for all of them. Defaults to the current (requested) site.',
            ],
            'from' => [
                'type' => Type::string(),
                'description' => sprintf(
                    'Only include occurrences in progress or starting at or after this date, up to %d years from now. Defaults to now. Accepts `now`, a date (`YYYY-MM-DD`), or an ISO 8601 date and time, which is in the system time zone unless it has a UTC offset.',
                    OccurrenceArguments::MAX_YEARS_AHEAD,
                ),
            ],
            'to' => [
                'type' => Type::string(),
                'description' => sprintf(
                    'Only include occurrences starting at or before this date (or on that day, if it has no time), up to %d years after `from`. Required unless `onePerEvent` is true. Accepts the same formats as `from`.',
                    OccurrencesResolver::MAX_RANGE_YEARS,
                ),
            ],
            'includeInProgress' => [
                'type' => Type::boolean(),
                'defaultValue' => true,
                'description' => 'Whether to include occurrences that started before `from` but end after it.',
            ],
            'onePerEvent' => [
                'type' => Type::boolean(),
                'defaultValue' => false,
                'description' => 'Whether to only include the first occurrence of each event.',
            ],
        ];

        foreach ($arguments as $name => $argument) {
            $arguments[$name] = ['name' => $name, ...$argument];
        }

        return $arguments;
    }
}
