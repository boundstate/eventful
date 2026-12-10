<?php

namespace boundstate\eventful\behaviors;

use boundstate\eventful\db\OccurrenceQuery;
use Craft;
use craft\elements\db\ElementQueryInterface;
use yii\base\Behavior;

/**
 * Adds a `findOccurrences()` method to element queries.
 *
 * @property ElementQueryInterface $owner
 */
class OccurrencesBehavior extends Behavior
{
    /**
     * Returns a query for the occurrences of the matched events.
     *
     * @param  array{from?: mixed, to?: mixed, includeInProgress?: bool, field?: string}  $config
     */
    public function findOccurrences(array $config = []): OccurrenceQuery
    {
        $query = new OccurrenceQuery(['elementQueries' => [[clone $this->owner, null]]]);
        Craft::configure($query, $config);

        return $query;
    }
}
