<?php

namespace boundstate\eventful\gql\resolvers;

use boundstate\eventful\db\OccurrenceQuery;
use boundstate\eventful\Eventful;
use boundstate\eventful\gql\OccurrenceArguments;
use boundstate\eventful\models\EntryEventType;
use boundstate\eventful\models\EventSource;
use boundstate\eventful\models\Occurrence;
use boundstate\eventful\models\ProductEventType;
use Craft;
use craft\elements\db\ElementQuery;
use craft\elements\db\EntryQuery;
use craft\elements\User;
use craft\helpers\Gql as GqlHelper;
use craft\helpers\StringHelper;
use DateTime;
use GraphQL\Error\UserError;

/**
 * Resolves the occurrences of the events that the active GraphQL schema can query.
 */
abstract class Occurrences
{
    /**
     * The longest range that can be queried, in years, since every occurrence in it is generated
     * (even if there's a limit, so they can be sorted).
     */
    public const MAX_RANGE_YEARS = 2;

    /**
     * Returns the keys of the event sources that the active schema can query.
     *
     * @return string[]
     */
    public static function allowedSourceKeys(): array
    {
        return array_keys(array_filter(
            Eventful::getInstance()->events->getSources(),
            fn (EventSource $source): bool => $source->type->canQueryWithGql(),
        ));
    }

    /**
     * @return Occurrence[]
     */
    public static function resolve(mixed $source, array $arguments): array
    {
        $limit = OccurrenceArguments::limit($arguments);
        $maxResults = Craft::$app->getConfig()->getGeneral()->maxGraphqlResults;
        if ($maxResults > 0) {
            $limit = min($limit, $maxResults);
        }

        $offset = $arguments['offset'] ?? 0;
        if ($offset < 0) {
            throw new UserError('`offset` can’t be negative.');
        }

        return array_slice(self::occurrences($arguments), $offset, $limit);
    }

    public static function resolveCount(mixed $source, array $arguments): int
    {
        return count(self::occurrences($arguments));
    }

    /**
     * Applies the arguments, other than those that choose the events, to an occurrence query.
     */
    public static function applyArguments(OccurrenceQuery $query, array $arguments): void
    {
        $from = OccurrenceArguments::from($arguments) ?? new DateTime;
        $to = OccurrenceArguments::to($arguments);
        $onePerEvent = $arguments['onePerEvent'] ?? false;

        if (! $onePerEvent) {
            if (! $to instanceof DateTime) {
                throw new UserError('`to` is required unless `onePerEvent` is true.');
            }
            // the extra day is for when `to` is a date, which includes that whole day
            if ($to > (clone $from)->modify(sprintf('+%d years +1 day', self::MAX_RANGE_YEARS))) {
                throw new UserError(sprintf('`to` can’t be more than %d years after `from`.', self::MAX_RANGE_YEARS));
            }
        }

        $query
            ->from($from)
            ->to($to)
            ->includeInProgress($arguments['includeInProgress'] ?? true)
            ->onePerEvent($onePerEvent);
    }

    /**
     * Limits a source's query to the elements the active schema can query, whatever the source's custom query params are
     * (e.g. to also show disabled events on the control panel calendar).
     *
     * Returns false if it can't query any of them.
     *
     * @param  int[]  $siteIds
     *
     * @phpstan-ignore missingType.generics
     */
    public static function restrictToSchema(ElementQuery $query, EventSource $source, array $siteIds): bool
    {
        // these are conditions rather than params, so they only narrow what the source's params match
        $query->andWhere(['elements_sites.siteId' => $siteIds]);

        // the schema was only checked for the source's own section or product type
        if ($source->type instanceof EntryEventType) {
            $query->andWhere(['entries.sectionId' => $source->type->section->id]);
        } elseif ($source->type instanceof ProductEventType) {
            $query->andWhere(['commerce_products.typeId' => $source->type->productType->id]);
        }

        // an authenticated user may not be able to view every entry or draft in the section
        if ($query instanceof EntryQuery && GqlHelper::getSchemaUser() instanceof User) {
            $query->editable();
        }

        if (! GqlHelper::canQueryDrafts()) {
            $query->andWhere(['elements.draftId' => null]);
        }

        if (! GqlHelper::canQueryRevisions()) {
            $query->andWhere(['elements.revisionId' => null]);
        }

        if (! GqlHelper::canQueryInactiveElements()) {
            $query->andWhere(['elements.archived' => false, 'elements.dateDeleted' => null]);

            // the statuses that elements have by default are the active ones (e.g. live)
            $activeStatuses = (array) $source->type->find()->status;
            $statuses = is_string($query->status) ? StringHelper::split($query->status) : $query->status ?? [];
            $statuses = array_map(strtolower(...), $statuses);
            if (in_array('enabled', $statuses, true)) {
                // the active statuses are all enabled
                $statuses = [...$statuses, ...$activeStatuses];
            }
            $query->status = array_values(match (true) {
                $statuses === [] => $activeStatuses,
                reset($statuses) === 'not' => array_diff($activeStatuses, $statuses),
                default => array_intersect($activeStatuses, $statuses),
            });

            // an empty status param would return every status
            return $query->status !== [];
        }

        return true;
    }

    /**
     * Returns every occurrence in the range, sorted.
     *
     * @return Occurrence[]
     */
    private static function occurrences(array $arguments): array
    {
        $query = new OccurrenceQuery;
        self::applyArguments($query, $arguments);

        $events = Eventful::getInstance()->events;
        $sourceKeys = self::sourceKeys($arguments);
        $siteIds = self::siteIds($arguments);

        // without any source keys, every source would be queried
        if ($sourceKeys === [] || $siteIds === []) {
            return [];
        }

        foreach ($events->getEventQueries(sourceKeys: $sourceKeys, user: GqlHelper::getSchemaUser()) as $key => $elementQuery) {
            $source = $events->findSourceByKey($key);
            if (isset($arguments['site'])) {
                $elementQuery->siteId($siteIds);
            }
            if (self::restrictToSchema($elementQuery, $source, $siteIds)) {
                $query->elementQueries[] = [$elementQuery, $source->type->dateFieldHandle];
            }
        }

        $occurrences = $query->all();

        if (! isset($arguments['from']) || OccurrenceArguments::isNow($arguments, 'from')) {
            self::expireCache($occurrences, $query->includeInProgress);
        }

        return $occurrences;
    }

    /**
     * Expires Craft's cached result once the first of the occurrences is over, or has started if those in progress
     * aren't included, since the results of a query from now change without an event being saved.
     *
     * @param  Occurrence[]  $occurrences
     */
    public static function expireCache(array $occurrences, bool $includeInProgress): void
    {
        $dates = array_map(
            fn (Occurrence $occurrence) => $includeInProgress ? $occurrence->getEnd() : $occurrence->getStart(),
            $occurrences,
        );

        if ($dates !== []) {
            Craft::$app->getElements()->setCacheExpiryDate(DateTime::createFromInterface(min($dates)));
        }
    }

    /**
     * @return string[]
     */
    private static function sourceKeys(array $arguments): array
    {
        $allowed = self::allowedSourceKeys();
        $keys = $arguments['sources'] ?? $allowed;

        foreach ($keys as $key) {
            // don't reveal whether the source exists
            if (! in_array($key, $allowed, true)) {
                throw new UserError("Unknown event source `$key`, or the schema can’t query it.");
            }
        }

        return $keys;
    }

    /**
     * Returns the IDs of the requested sites that the schema can query.
     * Without a `site` argument, that's all of them, since the queries are for the current site by default.
     *
     * @return int[]
     */
    private static function siteIds(array $arguments): array
    {
        $handles = $arguments['site'] ?? ['*'];
        $ids = [];
        foreach (GqlHelper::getAllowedSites() as $site) {
            $ids[$site->handle] = $site->id;
        }

        foreach ($handles as $handle) {
            if ($handle !== '*' && ! isset($ids[$handle])) {
                throw new UserError("Unknown site `$handle`, or the schema can’t query it.");
            }
        }

        return array_values(in_array('*', $handles, true) ? $ids : array_intersect_key($ids, array_flip($handles)));
    }
}
