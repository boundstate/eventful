<?php

namespace boundstate\eventful\gql\types;

use boundstate\eventful\models\Occurrence as OccurrenceModel;
use Craft;
use craft\gql\GqlEntityRegistry;
use craft\gql\interfaces\Element as ElementInterface;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;

/**
 * The GraphQL type for an occurrence with its event's element and date.
 */
class Occurrence extends EventDateOccurrence
{
    public static function getName(): string
    {
        return 'EventfulOccurrence';
    }

    public static function getType(): self
    {
        return GqlEntityRegistry::getOrCreate(self::getName(), fn (): self => new self([
            'name' => self::getName(),
            'description' => 'An occurrence of an event, with its element.',
            'fields' => fn (): array => Craft::$app->getGql()->prepareFieldDefinitions(
                self::fieldDefinitions(),
                self::getName(),
            ),
        ]));
    }

    protected static function fieldDefinitions(): array
    {
        return [
            ...parent::fieldDefinitions(),
            'element' => [
                'name' => 'element',
                'type' => Type::nonNull(ElementInterface::getType()),
                'description' => 'The event’s element, such as an entry.',
            ],
            'eventDate' => [
                'name' => 'eventDate',
                'type' => Type::nonNull(EventDate::getType()),
                'description' => 'The event’s date, which has its repeat settings.',
            ],
        ];
    }

    protected function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $resolveInfo): mixed
    {
        /** @var OccurrenceModel $source */
        return match ($resolveInfo->fieldName) {
            'element' => $source->element,
            'eventDate' => $source->eventDate,
            default => parent::resolve($source, $arguments, $context, $resolveInfo),
        };
    }
}
