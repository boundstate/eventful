<?php

namespace boundstate\eventful\gql;

use boundstate\eventful\helpers\DateHelper;
use boundstate\eventful\transformers\ArrayTransformer;
use craft\helpers\DateTimeHelper;
use DateTime;
use GraphQL\Error\UserError;

/**
 * Parses and validates the GraphQL arguments for querying occurrences.
 *
 * GraphQL APIs can be public, so these limit how many occurrences a query can generate.
 */
abstract class OccurrenceArguments
{
    /**
     * How far ahead occurrences can be queried, in years. Finding an occurrence of an event generates all of those
     * before it, so otherwise a single query for a distant date could take a long time.
     */
    public const MAX_YEARS_AHEAD = 10;

    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    public static function from(array $arguments): ?DateTime
    {
        $from = self::date($arguments, 'from');
        if ($from instanceof DateTime && $from > new DateTime(sprintf('+%d years', self::MAX_YEARS_AHEAD))) {
            throw new UserError(sprintf('`from` can’t be more than %d years from now.', self::MAX_YEARS_AHEAD));
        }

        return $from;
    }

    public static function to(array $arguments): ?DateTime
    {
        $to = self::date($arguments, 'to');

        // a date without a time includes that whole day
        return $to instanceof DateTime && DateHelper::isDateOnlyString(trim($arguments['to']))
            ? DateHelper::endOfDay($to)
            : $to;
    }

    public static function limit(array $arguments): int
    {
        $limit = $arguments['limit'] ?? ArrayTransformer::DEFAULT_LIMIT;
        if ($limit < 1) {
            throw new UserError('`limit` must be at least 1.');
        }

        return min($limit, ArrayTransformer::DEFAULT_LIMIT);
    }

    public static function isNow(array $arguments, string $name): bool
    {
        return isset($arguments[$name]) && strtolower(trim($arguments[$name])) === 'now';
    }

    private static function date(array $arguments, string $name): ?DateTime
    {
        if (! isset($arguments[$name])) {
            return null;
        }

        if (self::isNow($arguments, $name)) {
            return new DateTime;
        }

        $value = trim($arguments[$name]);
        $parsed = date_parse($value);
        // PHP only warns about dates that don't exist, such as February 31
        $valid = preg_match(self::DATE_PATTERN, $value) && ! $parsed['error_count'] && ! $parsed['warning_count'];
        // like Craft's date params, dates without a time zone are in the system time zone
        $date = $valid ? DateTimeHelper::toDateTime($value, true) : false;

        if (! $date) {
            throw new UserError("`$name` must be `now`, a date like `2026-07-31`, or an ISO 8601 date and time like `2026-07-31T10:00:00-04:00`.");
        }

        return $date;
    }
}
