<?php

namespace boundstate\eventful\web\twig\variables;

use boundstate\eventful\db\OccurrenceQuery;
use boundstate\eventful\Eventful as Plugin;
use Craft;

/**
 * `craft.eventful` in templates
 */
class Eventful
{
    /**
     * Returns a query for the occurrences of the events of every source shown on the control panel calendar
     * (or the given `sources`), sorted together.
     *
     * @param  array{sources?: string[], from?: mixed, to?: mixed, includeInProgress?: bool}  $config
     */
    public function occurrences(array $config = []): OccurrenceQuery
    {
        $sourceKeys = $config['sources'] ?? null;
        unset($config['sources']);

        $query = Plugin::getInstance()->events->getOccurrenceQuery($sourceKeys);
        Craft::configure($query, $config);

        return $query;
    }
}
