<?php

namespace boundstate\eventful\gql\types;

use boundstate\eventful\models\Occurrence as OccurrenceModel;
use Craft;
use craft\gql\base\ObjectType;
use craft\gql\base\SingularTypeInterface;
use craft\gql\GqlEntityRegistry;
use craft\gql\types\DateTime as DateTimeType;
use DateTime;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;

/**
 * The GraphQL type for an occurrence of an event date.
 */
class EventDateOccurrence extends ObjectType implements SingularTypeInterface
{
    public static function getName(): string
    {
        return 'EventfulEventDateOccurrence';
    }

    public static function getType(): self
    {
        return GqlEntityRegistry::getOrCreate(self::getName(), fn (): self => new self([
            'name' => self::getName(),
            'description' => 'An occurrence of an event.',
            'fields' => fn (): array => Craft::$app->getGql()->prepareFieldDefinitions(
                self::fieldDefinitions(),
                self::getName(),
            ),
        ]));
    }

    protected static function fieldDefinitions(): array
    {
        return [
            'start' => [
                'name' => 'start',
                'type' => DateTimeType::getType(),
                'description' => 'When the occurrence starts, in the event’s time zone.',
            ],
            'end' => [
                'name' => 'end',
                'type' => DateTimeType::getType(),
                'description' => 'When the occurrence ends, in the event’s time zone.',
            ],
            'allDay' => [
                'name' => 'allDay',
                'type' => Type::nonNull(Type::boolean()),
                'description' => 'Whether the event lasts all day.',
            ],
            'recurrenceId' => [
                'name' => 'recurrenceId',
                'type' => Type::nonNull(Type::id()),
                'description' => 'Identifies the occurrence among the event’s occurrences, such as in URLs.',
            ],
        ];
    }

    protected function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $resolveInfo): mixed
    {
        /** @var OccurrenceModel $source */
        return match ($resolveInfo->fieldName) {
            // Craft's type only formats `DateTime` objects, not immutable ones
            'start' => DateTime::createFromInterface($source->getStart()),
            'end' => DateTime::createFromInterface($source->getEnd()),
            'allDay' => $source->allDay,
            'recurrenceId' => $source->getRecurrenceId()->format(DATE_ATOM),
            default => parent::resolve($source, $arguments, $context, $resolveInfo),
        };
    }
}
