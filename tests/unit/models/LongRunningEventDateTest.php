<?php

use boundstate\eventful\models\EventDate;
use boundstate\eventful\transformers\ArrayTransformer;
use Recurr\Recurrence;
use Recurr\Transformer\Constraint\AfterConstraint;
use Recurr\Transformer\Constraint\BeforeConstraint;
use Recurr\Transformer\Constraint\BetweenConstraint;

/*
|--------------------------------------------------------------------------
| Long-running events
|--------------------------------------------------------------------------
|
| Recurr generates at most 732 recurrences by default (ArrayTransformer::DEFAULT_LIMIT), and
| bugs where one way of getting occurrences silently stopped there kept turning up, one method
| at a time. So check every one of them, for events with thousands of occurrences that end in
| each way, against a reference worked out with plain date arithmetic.
|
*/

/**
 * Returns an event that started 10 years ago and repeats every other day, with exclusions and
 * inclusions, and the starts of all its occurrences (up to 30 years from now), worked out without Recurr.
 *
 * @return array{EventDate, list<DateTimeImmutable>, DateTimeImmutable} the event, its starts, and now
 */
function longRunningEvent(string $ends): array
{
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

    // occurrences start about 12 hours from now's time of day, so which one is next
    // doesn't depend on exactly when the test runs
    $start = $now->modify('-10 years +12 hours');
    $start = $start->setTime((int) $start->format('G'), 0);

    [$count, $until] = match ($ends) {
        'forever' => [null, null],
        // ends about 17 years from now
        'count' => [5000, null],
        // ended about 2 years ago
        'count, ended' => [1500, null],
        'until' => [null, $now->modify('+15 years')],
        'until, ended' => [null, $now->modify('-1 year')],
    };

    $last = $until?->setTime(23, 59, 59) ?? $now->modify('+30 years');
    $ruleStarts = [];
    for ($date = $start; ($count === null || count($ruleStarts) < $count) && $date <= $last; $date = $date->modify('+2 days')) {
        $ruleStarts[] = $date;
    }

    $next = array_values(array_filter($ruleStarts, fn (DateTimeImmutable $d): bool => $d > $now))[0] ?? null;

    // the first, one long before now, the next, and the last if the event ends
    $exclusions = [$ruleStarts[0], $ruleStarts[1000], $next];
    if ($count !== null || $until !== null) {
        $exclusions[] = end($ruleStarts);
    }
    $exclusions = array_filter($exclusions);

    // days the rule skips: right after the start, one long before now, and the day before the next
    $inclusions = array_filter([
        $start->modify('+1 day'),
        $ruleStarts[1000]->modify('+1 day'),
        $next?->modify('-1 day'),
    ]);

    $starts = array_merge(
        array_filter($ruleStarts, fn (DateTimeImmutable $d): bool => ! in_array($d, $exclusions)),
        $inclusions,
    );
    sort($starts);

    $eventDate = new EventDate([
        'start' => $start->format('Y-m-d H:i:s'),
        'end' => $start->modify('+2 hours')->format('Y-m-d H:i:s'),
        'timezone' => 'UTC',
        'repeat' => true,
        'freq' => EventDate::FREQ_DAILY,
        'interval' => 2,
        'ends' => match (true) {
            $count !== null => EventDate::ENDS_COUNT,
            $until !== null => EventDate::ENDS_UNTIL,
            default => null,
        },
        'count' => $count,
        'until' => $until?->format('Y-m-d'),
        'allowNeverEnding' => true,
        'exDates' => array_map(fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $exclusions),
        'inDates' => array_map(fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $inclusions),
    ]);

    return [$eventDate, array_values($starts), $now];
}

/**
 * @param  iterable<Recurrence|DateTimeInterface>  $dates
 * @return list<string>
 */
function formatStarts(iterable $dates): array
{
    $formatted = [];
    foreach ($dates as $date) {
        $date = $date instanceof Recurrence ? $date->getStart() : $date;
        $formatted[] = $date->format('Y-m-d H:i');
    }

    return $formatted;
}

/**
 * @param  list<DateTimeImmutable>  $starts
 * @return list<DateTimeImmutable>
 */
function startsBetween(array $starts, DateTimeInterface $from, DateTimeInterface $to): array
{
    return array_values(array_filter($starts, fn (DateTimeImmutable $d): bool => $d >= $from && $d <= $to));
}

/**
 * Ranges with more occurrences than the default limit: from the start, around now, and in the future.
 *
 * @return array<string, array{DateTimeImmutable, DateTimeImmutable}>
 */
function longRunningRanges(EventDate $eventDate, DateTimeImmutable $now): array
{
    $start = DateTimeImmutable::createFromMutable($eventDate->start);

    return [
        'from the start' => [$start->modify('-1 day'), $start->modify('+5 years')],
        'around now' => [$now->modify('-3 years'), $now->modify('+3 years')],
        'in the future' => [$now->modify('+4 years'), $now->modify('+10 years')],
    ];
}

dataset('long-running events', ['forever', 'count', 'count, ended', 'until', 'until, ended']);

describe('long-running events', function () {
    it('has more occurrences than the default limit', function (string $ends) {
        [$eventDate, $starts] = longRunningEvent($ends);

        // otherwise the other tests don't check anything
        expect(count($starts))->toBeGreaterThan(ArrayTransformer::DEFAULT_LIMIT * 2);
    })->with('long-running events');

    it('returns the first occurrences, up to the default limit, without a constraint', function (string $ends) {
        [$eventDate, $starts] = longRunningEvent($ends);

        expect(formatStarts($eventDate->getOccurrences()))
            ->toBe(formatStarts(array_slice($starts, 0, ArrayTransformer::DEFAULT_LIMIT)));
    })->with('long-running events');

    it('returns every occurrence in a range', function (string $ends, string $method) {
        [$eventDate, $starts, $now] = longRunningEvent($ends);

        foreach (longRunningRanges($eventDate, $now) as $name => [$from, $to]) {
            $occurrences = $method === 'getOccurrencesInRange'
                ? $eventDate->getOccurrencesInRange($from, $to)
                : $eventDate->getOccurrences(new BetweenConstraint($from, $to, true));

            expect(formatStarts($occurrences))->toBe(formatStarts(startsBetween($starts, $from, $to)), $name);
        }
    })->with('long-running events')->with(['getOccurrencesInRange', 'getOccurrences']);

    it('returns every occurrence before a date', function (string $ends) {
        [$eventDate, $starts, $now] = longRunningEvent($ends);
        $before = $now->modify('+1 year');

        expect(formatStarts($eventDate->getOccurrences(new BeforeConstraint($before))))
            ->toBe(formatStarts(array_filter($starts, fn (DateTimeImmutable $d): bool => $d < $before)));
    })->with('long-running events');

    it('returns the occurrences after a date, up to the default limit', function (string $ends) {
        [$eventDate, $starts, $now] = longRunningEvent($ends);
        $after = array_values(array_filter($starts, fn (DateTimeImmutable $d): bool => $d > $now));

        expect(formatStarts($eventDate->getOccurrences(new AfterConstraint($now))))
            ->toBe(formatStarts(array_slice($after, 0, ArrayTransformer::DEFAULT_LIMIT)));
    })->with('long-running events');

    it('returns the next occurrence', function (string $ends, bool $includeInProgress) {
        [$eventDate, $starts, $now] = longRunningEvent($ends);
        $next = array_values(array_filter($starts, fn (DateTimeImmutable $d): bool => $d > $now))[0] ?? null;

        expect($eventDate->getNextOccurrence($includeInProgress)?->getStart()->format('Y-m-d H:i'))
            ->toBe($next?->format('Y-m-d H:i'));
    })->with('long-running events')->with([false, true]);

    it('returns the first start date', function (string $ends) {
        [$eventDate, $starts] = longRunningEvent($ends);

        expect($eventDate->getFirstStartDate()->format('Y-m-d H:i'))->toBe($starts[0]->format('Y-m-d H:i'));
    })->with('long-running events');

    it('returns the last end date, and whether the event is past', function (string $ends) {
        [$eventDate, $starts, $now] = longRunningEvent($ends);
        $lastEnd = $ends === 'forever' ? null : end($starts)->modify('+2 hours');

        expect($eventDate->getLastEndDate()?->format('Y-m-d H:i'))->toBe($lastEnd?->format('Y-m-d H:i'))
            ->and($eventDate->isPast())->toBe($lastEnd !== null && $lastEnd < $now);
    })->with('long-running events');
});
