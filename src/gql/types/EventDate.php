<?php

namespace boundstate\eventful\gql\types;

use boundstate\eventful\gql\OccurrenceArguments;
use boundstate\eventful\gql\resolvers\Occurrences as OccurrencesResolver;
use boundstate\eventful\helpers\DateHelper;
use boundstate\eventful\models\EventDate as EventDateModel;
use boundstate\eventful\models\Occurrence as OccurrenceModel;
use boundstate\eventful\transformers\ArrayTransformer;
use Craft;
use craft\gql\base\ObjectType;
use craft\gql\base\SingularTypeInterface;
use craft\gql\GqlEntityRegistry;
use craft\gql\types\DateTime as DateTimeType;
use DateTime;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use WeakMap;

/**
 * The GraphQL type for the value of an Event Date field.
 */
class EventDate extends ObjectType implements SingularTypeInterface
{
    /**
     * @var ?WeakMap<EventDateModel, array<string, OccurrenceModel[]>> Occurrences by event and arguments
     */
    private ?WeakMap $_occurrences = null;

    public static function getName(): string
    {
        return 'EventfulEventDate';
    }

    public static function getType(): self
    {
        return GqlEntityRegistry::getOrCreate(self::getName(), fn (): self => new self([
            'name' => self::getName(),
            'description' => 'When an event starts and ends, and how it repeats.',
            'fields' => fn (): array => Craft::$app->getGql()->prepareFieldDefinitions(
                self::fieldDefinitions(),
                self::getName(),
            ),
        ]));
    }

    private static function fieldDefinitions(): array
    {
        $includeInProgress = [
            'name' => 'includeInProgress',
            'type' => Type::boolean(),
            'defaultValue' => false,
        ];

        $fields = [
            'start' => [
                'type' => DateTimeType::getType(),
                'description' => 'When the event (or its first occurrence, if it repeats) starts, in its time zone.',
            ],
            'end' => [
                'type' => DateTimeType::getType(),
                'description' => 'When the event (or its first occurrence, if it repeats) ends, in its time zone.',
            ],
            'timezone' => [
                'type' => Type::string(),
                'description' => 'The event’s time zone, such as `America/Toronto`. All day events are in the system time zone.',
            ],
            'allDay' => [
                'type' => Type::nonNull(Type::boolean()),
                'description' => 'Whether the event lasts all day.',
            ],
            'repeat' => [
                'type' => Type::nonNull(Type::boolean()),
                'description' => 'Whether the event repeats. If not, the other repeat settings are null.',
            ],
            'freq' => [
                'type' => Type::string(),
                'description' => 'How often the event repeats: `DAILY`, `WEEKLY`, `MONTHLY` or `YEARLY`.',
            ],
            'interval' => [
                'type' => Type::int(),
                'description' => 'The number of days, weeks, months or years between repeats.',
            ],
            'byDay' => [
                'type' => Type::listOf(Type::nonNull(Type::string())),
                'description' => 'The weekdays a weekly event repeats on, such as `["MO", "WE"]`, or the nth weekday a monthly event repeats on, such as `["2TU"]` or `["-1FR"]`.',
            ],
            'byMonthDay' => [
                'type' => Type::listOf(Type::nonNull(Type::int())),
                'description' => 'The day of the month a monthly event repeats on, such as `[15]`.',
            ],
            'ends' => [
                'type' => Type::string(),
                'description' => 'How the repeating event ends: `count` or `until`, or null if it repeats forever.',
            ],
            'count' => [
                'type' => Type::int(),
                'description' => 'The number of times the event occurs, if `ends` is `count`.',
            ],
            'until' => [
                'type' => DateTimeType::getType(),
                'description' => 'The end of the last day the event can occur on, if `ends` is `until`.',
            ],
            'inDates' => [
                'type' => Type::listOf(Type::nonNull(Type::string())),
                'description' => 'Extra days the event occurs on, such as `["2026-12-24"]`.',
            ],
            'exDates' => [
                'type' => Type::listOf(Type::nonNull(Type::string())),
                'description' => 'Days the event doesn’t occur on, such as `["2026-12-25"]`.',
            ],
            'repeatDescription' => [
                'type' => Type::string(),
                'description' => 'A description of how the event repeats, in the site’s language.',
            ],
            'nextOccurrence' => [
                'type' => EventDateOccurrence::getType(),
                'description' => 'The next occurrence of the event, or null if there are no more.',
                'args' => [
                    'includeInProgress' => [
                        ...$includeInProgress,
                        'description' => 'Whether an occurrence that has started but not ended counts as the next one.',
                    ],
                ],
            ],
            'occurrences' => [
                'type' => Type::listOf(Type::nonNull(EventDateOccurrence::getType())),
                'description' => sprintf('The occurrences of the event, up to %d of them.', ArrayTransformer::DEFAULT_LIMIT),
                'args' => [
                    'from' => [
                        'name' => 'from',
                        'type' => Type::string(),
                        'description' => sprintf(
                            'Only return occurrences starting at or after this date, up to %d years from now. Defaults to the first occurrence. Accepts `now`, a date (`YYYY-MM-DD`), or an ISO 8601 date and time, which is in the system time zone unless it has a UTC offset.',
                            OccurrenceArguments::MAX_YEARS_AHEAD,
                        ),
                    ],
                    'to' => [
                        'name' => 'to',
                        'type' => Type::string(),
                        'description' => 'Only return occurrences starting at or before this date (or on that day, if it has no time). Accepts the same formats as `from`.',
                    ],
                    'includeInProgress' => [
                        ...$includeInProgress,
                        'description' => 'Whether to also return occurrences that started before `from` but end after it.',
                    ],
                    'limit' => [
                        'name' => 'limit',
                        'type' => Type::int(),
                        'description' => sprintf('The most occurrences to return, up to %d.', ArrayTransformer::DEFAULT_LIMIT),
                    ],
                ],
            ],
        ];

        foreach ($fields as $name => $field) {
            $fields[$name] = ['name' => $name, ...$field];
        }

        return $fields;
    }

    protected function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $resolveInfo): mixed
    {
        /** @var EventDateModel $source */
        $fieldName = $resolveInfo->fieldName;
        $repeats = $source->repeat && $source->freq;

        return match ($fieldName) {
            // copies, so directives can't modify the event
            'start', 'end' => $source->{$fieldName} ? clone $source->{$fieldName} : null,
            'timezone' => $source->allDay ? DateHelper::systemTimezone() : $source->timezone,
            'repeat' => $repeats,
            // these can have values (e.g. the default count) when they don't apply
            'freq', 'interval' => $repeats ? $source->{$fieldName} : null,
            'ends' => $repeats ? ($source->ends ?: null) : null,
            'byDay' => $repeats && ($source->repeatsWeekly() || $source->repeatsMonthly()) && $source->byDay !== []
                ? array_values($source->byDay)
                : null,
            'byMonthDay' => $repeats && $source->repeatsMonthly() && $source->byDay === [] && $source->byMonthDay !== []
                ? array_map(intval(...), array_values($source->byMonthDay))
                : null,
            'count' => $repeats && $source->repeatsForCount() ? $source->count : null,
            'until' => $repeats && $source->repeatsUntil() && $source->until ? clone $source->until : null,
            'inDates', 'exDates' => $repeats ? array_values($source->{$fieldName}) : null,
            'repeatDescription' => $repeats ? $source->getRepeatDescription() : null,
            'nextOccurrence' => $this->resolveNextOccurrence($source, $arguments),
            'occurrences' => $this->resolveOccurrences($source, $arguments),
            default => parent::resolve($source, $arguments, $context, $resolveInfo),
        };
    }

    private function resolveNextOccurrence(EventDateModel $date, array $arguments): ?OccurrenceModel
    {
        $includeInProgress = $arguments['includeInProgress'] ?? false;
        $occurrence = $date->getNextOccurrence($includeInProgress);

        if ($occurrence instanceof OccurrenceModel) {
            // Craft caches the results of queries, so expire them once this is no longer the next occurrence
            Craft::$app->getElements()->setCacheExpiryDate(DateTime::createFromInterface(
                $includeInProgress ? $occurrence->getEnd() : $occurrence->getStart(),
            ));
        }

        return $occurrence;
    }

    /**
     * @return OccurrenceModel[]
     */
    private function resolveOccurrences(EventDateModel $date, array $arguments): array
    {
        // the `eventfulOccurrences` query can return the same event many times
        $this->_occurrences ??= new WeakMap;
        $this->_occurrences[$date] ??= [];
        $key = json_encode($arguments);

        return $this->_occurrences[$date][$key] ??= $this->findOccurrences($date, $arguments);
    }

    /**
     * @return OccurrenceModel[]
     */
    private function findOccurrences(EventDateModel $date, array $arguments): array
    {
        $limit = OccurrenceArguments::limit($arguments);
        $from = OccurrenceArguments::from($arguments) ?? $date->getFirstStartDate();
        $to = OccurrenceArguments::to($arguments);
        if (! $from instanceof DateTime) {
            return [];
        }

        $includeInProgress = $arguments['includeInProgress'] ?? false;
        $occurrences = $date->getOccurrencesInRange($from, $to, $includeInProgress, $limit)->toArray();

        if (OccurrenceArguments::isNow($arguments, 'from')) {
            OccurrencesResolver::expireCache($occurrences, $includeInProgress);
        }

        return $occurrences;
    }
}
