<?php

namespace boundstate\eventful\db;

use boundstate\eventful\fields\EventDate as EventDateField;
use boundstate\eventful\models\EventDate;
use boundstate\eventful\models\Occurrence;
use craft\base\ElementInterface;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\DateTimeHelper;
use DateTime;
use yii\base\BaseObject;
use yii\base\InvalidConfigException;
use yii\base\NotSupportedException;
use yii\db\QueryInterface;
use yii\db\QueryTrait;

/**
 * Queries the occurrences of the events matched by one or more element queries, in a date range.
 *
 * Occurrences are sorted by start, and can be paginated (e.g. with `{% paginate %}`).
 * Filter the events with the element query, since occurrences can't be filtered with `where()`.
 *
 * ```twig
 * {% set occurrences = craft.entries()
 *     .section('events')
 *     .findOccurrences()
 *     .to('+3 months') %}
 * ```
 *
 * Or to list only the next occurrence of each event (e.g. a few upcoming events on a home page):
 *
 * ```twig
 * {% set occurrences = craft.entries()
 *     .section('events')
 *     .findOccurrences({onePerEvent: true})
 *     .limit(3) %}
 * ```
 */
class OccurrenceQuery extends BaseObject implements QueryInterface
{
    use QueryTrait;

    /**
     * Occurrences in progress at or starting after this date are returned (see {@link $includeInProgress})
     */
    public mixed $from = 'now';

    /**
     * Occurrences starting at or before this date are returned.
     * Required, since events can repeat forever, unless {@link $onePerEvent} is set and the occurrences
     * are sorted in ascending order.
     */
    public mixed $to = null;

    /**
     * Whether to include occurrences that started before `from` but are still in progress.
     * Otherwise, only occurrences starting at or after `from` are returned.
     */
    public bool $includeInProgress = true;

    /**
     * The handle of the event date field, if the elements have more than one
     */
    public ?string $field = null;

    /**
     * Whether to return only one occurrence of each event: the first in the range in the query's order.
     * So the next occurrence of each event when sorted by ascending start (the default),
     * or the latest when sorted in descending order.
     */
    public bool $onePerEvent = false;

    /**
     * The queries for the events, and the handles of their event date fields (`null` to use {@link $field},
     * or find the field).
     *
     * @var array<array{ElementQueryInterface, ?string}>
     *
     * @internal
     */
    public array $elementQueries = [];

    /** @var Occurrence[]|null */
    private ?array $_occurrences = null;

    private ?array $_occurrencesKey = null;

    public function from(mixed $value): static
    {
        $this->from = $value;

        return $this;
    }

    public function to(mixed $value): static
    {
        $this->to = $value;

        return $this;
    }

    public function includeInProgress(bool $value = true): static
    {
        $this->includeInProgress = $value;

        return $this;
    }

    public function field(?string $value): static
    {
        $this->field = $value;

        return $this;
    }

    public function onePerEvent(bool $value = true): static
    {
        $this->onePerEvent = $value;

        return $this;
    }

    /**
     * @return Occurrence[]
     */
    public function all($db = null): array
    {
        if ($this->emulateExecution) {
            return [];
        }

        return array_slice(
            $this->sort($this->getOccurrences()),
            $this->offset ?: 0,
            $this->limit ?: null,
        );
    }

    // QueryInterface documents query results as arrays, but returns occurrences here
    // @phpstan-ignore method.childReturnType
    public function one($db = null): ?Occurrence
    {
        return (clone $this)->limit(1)->all()[0] ?? null;
    }

    /**
     * Returns the number of occurrences, ignoring `limit` and `offset`.
     * With {@link $onePerEvent}, that's the number of events with an occurrence in the range.
     */
    public function count($q = '*', $db = null): int
    {
        if ($this->emulateExecution) {
            return 0;
        }

        return count($this->getOccurrences());
    }

    public function exists($db = null): bool
    {
        return $this->count() > 0;
    }

    public function where($condition): never
    {
        throw new NotSupportedException('Occurrence queries can’t be filtered with where(). Filter the element query instead.');
    }

    public function andWhere($condition): never
    {
        $this->where($condition);
    }

    public function orWhere($condition): never
    {
        $this->where($condition);
    }

    public function indexBy($column): never
    {
        throw new NotSupportedException('Occurrence queries don’t support indexBy().');
    }

    /**
     * Returns the events of an element query with occurrences that may be in the range, and their dates.
     *
     * @return array<array{ElementInterface, EventDate}>
     *
     * @internal
     */
    protected function findEvents(ElementQueryInterface $elementQuery, string $handle, DateTime $from, ?DateTime $to): array
    {
        $query = clone $elementQuery;

        // Only fetch elements with occurrences in range. Any other criteria for
        // the field is kept, unless it can't be combined with the range.
        $criteria = $query->{$handle};
        if (isset($criteria['inRange'])) {
            throw new InvalidConfigException("Occurrence queries set the `inRange` criteria for `$handle`. Use `from` and `to` instead.");
        }
        if ($criteria === null || is_array($criteria)) {
            $query->{$handle}([...$criteria ?? [], 'inRange' => [$from, $to]]);
        }

        $events = [];
        foreach ($query->all() as $element) {
            $date = $element->getFieldValue($handle);
            if ($date instanceof EventDate) {
                $events[] = [$element, $date];
            }
        }

        return $events;
    }

    /**
     * @return Occurrence[] in the order of the events
     */
    private function getOccurrences(): array
    {
        // the order only decides which occurrences are returned when there's one per event
        $latestPerEvent = $this->onePerEvent && $this->isDescending();

        // compare the unparsed values, so relative dates like `now` don't change between calls
        $key = [$this->from, $this->to, $this->includeInProgress, $this->field, $this->onePerEvent, $latestPerEvent];
        if ($this->_occurrences !== null && $this->_occurrencesKey == $key) {
            return $this->_occurrences;
        }

        $from = DateTimeHelper::toDateTime($this->from);
        if (! $from) {
            throw new InvalidConfigException('Occurrence queries require a valid `from` date.');
        }

        // the next occurrence of an event can be found without an end, but not its latest
        if ($this->to === null && (! $this->onePerEvent || $latestPerEvent)) {
            throw new InvalidConfigException($this->onePerEvent
                ? 'Occurrence queries sorted in descending order require a `to` date, since events can repeat forever.'
                : 'Occurrence queries require a `to` date (unless `onePerEvent` is set), since events can repeat forever.');
        }
        $to = null;
        if ($this->to !== null) {
            $to = DateTimeHelper::toDateTime($this->to);
            if (! $to) {
                throw new InvalidConfigException('Occurrence queries require a valid `to` date.');
            }
        }

        $occurrences = [];
        if (! $to instanceof DateTime || $from <= $to) {
            foreach ($this->elementQueries as [$elementQuery, $handle]) {
                $handle ??= $this->field ?? $this->findFieldHandle($elementQuery);

                foreach ($this->findEvents($elementQuery, $handle, $from, $to) as [$element, $date]) {
                    foreach ($this->getEventOccurrences($date, $from, $to, $latestPerEvent) as $occurrence) {
                        $occurrences[] = new Occurrence(
                            $occurrence->getStart(),
                            $occurrence->getEnd(),
                            $occurrence->getIndex(),
                            allDay: $occurrence->allDay,
                            element: $element,
                            eventDate: $date,
                        );
                    }
                }
            }
        }

        $this->_occurrences = $occurrences;
        $this->_occurrencesKey = $key;

        return $occurrences;
    }

    /**
     * Returns the occurrences of an event in the range, or with {@link $onePerEvent}, only the first in the query's order.
     *
     * @return iterable<Occurrence>
     */
    private function getEventOccurrences(EventDate $date, DateTime $from, ?DateTime $to, bool $latest): iterable
    {
        if (! $this->onePerEvent) {
            return $date->getOccurrencesInRange($from, $to, $this->includeInProgress);
        }

        $occurrence = $latest
            // every occurrence in the range is needed to find the latest
            ? ($date->getOccurrencesInRange($from, $to, $this->includeInProgress)->last() ?: null)
            : $date->getFirstOccurrenceInRange($from, $to, $this->includeInProgress);

        return $occurrence ? [$occurrence] : [];
    }

    /**
     * Returns whether the occurrences are sorted in descending order, by the first `orderBy` column.
     * Every occurrence of an event has the same duration, so sorting them by start or end gives the same order.
     */
    private function isDescending(): bool
    {
        $orderBy = $this->orderBy ?: [];

        return reset($orderBy) === SORT_DESC;
    }

    /**
     * Sorts the occurrences by `orderBy` (start by default), then by element ID, so pages are consistent.
     *
     * @param  Occurrence[]  $occurrences
     * @return Occurrence[]
     */
    private function sort(array $occurrences): array
    {
        $orderBy = $this->orderBy ?: ['start' => SORT_ASC];

        foreach (array_keys($orderBy) as $column) {
            if (! in_array($column, ['start', 'end'], true)) {
                throw new NotSupportedException("Occurrence queries can only be ordered by `start` or `end`, not `$column`.");
            }
        }

        usort($occurrences, function (Occurrence $a, Occurrence $b) use ($orderBy): int {
            foreach ($orderBy as $column => $direction) {
                $result = $column === 'start'
                    ? $a->getStart() <=> $b->getStart()
                    : $a->getEnd() <=> $b->getEnd();

                if ($result !== 0) {
                    return $direction === SORT_DESC ? -$result : $result;
                }
            }

            return [$a->element?->getId(), $a->getStart()] <=> [$b->element?->getId(), $b->getStart()];
        });

        return $occurrences;
    }

    private function findFieldHandle(ElementQueryInterface $elementQuery): string
    {
        $handles = [];
        foreach ($elementQuery->getFieldLayouts() as $fieldLayout) {
            foreach ($fieldLayout->getCustomFields() as $field) {
                if ($field instanceof EventDateField) {
                    $handles[$field->handle] = true;
                }
            }
        }

        if (count($handles) !== 1) {
            throw new InvalidConfigException(count($handles) === 0
                ? 'The queried elements have no event date field.'
                : 'The queried elements have multiple event date fields. Specify one with `field`.');
        }

        return array_key_first($handles);
    }
}
