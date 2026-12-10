<?php

namespace boundstate\eventful\models;

use craft\base\ElementInterface;
use DateTimeInterface;
use Recurr\Recurrence;

/**
 * An occurrence of an `EventDate`, which knows whether the event is all day.
 *
 * Occurrences returned by an `OccurrenceQuery` also know their event's element and date.
 */
class Occurrence extends Recurrence
{
    public function __construct(
        ?DateTimeInterface $start = null,
        ?DateTimeInterface $end = null,
        int $index = 0,
        public readonly bool $allDay = false,
        /** The event's element, when returned by an `OccurrenceQuery` */
        public readonly ?ElementInterface $element = null,
        /** The event's date, when returned by an `OccurrenceQuery` */
        public readonly ?EventDate $eventDate = null,
    ) {
        parent::__construct($start, $end, $index);
    }

    /**
     * Returns when the occurrence was scheduled to start by the event's repeat rule,
     * which identifies the occurrence (like iCalendar's `RECURRENCE-ID`).
     *
     * This is currently always the start, but could differ if an occurrence can be rescheduled in future,
     * so use it rather than the start to identify an occurrence (e.g. in URLs).
     */
    public function getRecurrenceId(): DateTimeInterface
    {
        return $this->start;
    }
}
