<?php

use boundstate\eventful\db\OccurrenceQuery;
use boundstate\eventful\models\EventDate;
use boundstate\eventful\models\Occurrence;
use craft\base\ElementInterface;
use craft\db\Paginator;
use craft\elements\db\ElementQuery;
use craft\elements\db\ElementQueryInterface;
use yii\base\InvalidConfigException;
use yii\base\NotSupportedException;

/**
 * Returns an occurrence query over the given events, without a database.
 *
 * @param  array<string, EventDate>|list<array<string, EventDate>>  $events  event dates by element title,
 *                                                                           or a list of them per element query
 */
function occurrenceQuery(array $events, array $config = []): OccurrenceQuery
{
    $test = test();
    $eventsByQuery = array_is_list($events) ? $events : [$events];

    $query = new class($config) extends OccurrenceQuery
    {
        /** @var array<array<array{ElementInterface, EventDate}>> events by element query */
        public array $events = [];

        public int $findCount = 0;

        protected function findEvents(ElementQueryInterface $elementQuery, string $handle, DateTime $from, ?DateTime $to): array
        {
            $this->findCount++;

            return $this->events[spl_object_id($elementQuery)];
        }
    };

    $id = 1;
    foreach ($eventsByQuery as $queryEvents) {
        $elementQuery = $test->createStub(ElementQueryInterface::class);
        $query->elementQueries[] = [$elementQuery, 'eventDate'];
        $query->events[spl_object_id($elementQuery)] = [];

        foreach ($queryEvents as $title => $date) {
            $element = $test->createStub(ElementInterface::class);
            $element->method('__toString')->willReturn($title);
            $element->method('getId')->willReturn($id++);
            $query->events[spl_object_id($elementQuery)][] = [$element, $date];
        }
    }

    return $query;
}

function describeOccurrences(array $occurrences): array
{
    return array_map(
        fn (Occurrence $o): string => "$o->element {$o->getStart()->format('Y-m-d H:i')}",
        $occurrences,
    );
}

/**
 * Tuesdays 7-9PM UTC, forever, starting Tuesday, January 6, 2026.
 */
function trivia(): EventDate
{
    return new EventDate([
        'start' => '2026-01-06 19:00:00',
        'end' => '2026-01-06 21:00:00',
        'timezone' => 'UTC',
        'repeat' => true,
        'freq' => EventDate::FREQ_WEEKLY,
        'byDay' => ['TU'],
        'allowNeverEnding' => true,
    ]);
}

function oneOff(string $start, string $duration = '+1 hour'): EventDate
{
    return new EventDate([
        'start' => $start,
        'end' => (new DateTime($start))->modify($duration)->format('Y-m-d H:i:s'),
        'timezone' => 'UTC',
    ]);
}

$range = ['from' => '2026-03-01 00:00:00', 'to' => '2026-03-31 23:59:59'];

it('returns occurrences of all events in range, sorted by start', function () use ($range): void {
    $query = occurrenceQuery([
        'Trivia' => trivia(),
        'Concert' => oneOff('2026-03-12 20:00:00'),
        'Past' => oneOff('2026-02-12 20:00:00'),
    ], $range);

    expect(describeOccurrences($query->all()))->toBe([
        'Trivia 2026-03-03 19:00',
        'Trivia 2026-03-10 19:00',
        'Concert 2026-03-12 20:00',
        'Trivia 2026-03-17 19:00',
        'Trivia 2026-03-24 19:00',
        'Trivia 2026-03-31 19:00',
    ]);
});

it('sorts occurrences from several element queries together', function () use ($range): void {
    $query = occurrenceQuery([
        ['Trivia' => trivia()],
        ['Workshop' => oneOff('2026-03-12 20:00:00'), 'Class' => oneOff('2026-03-03 18:00:00')],
    ], $range)->limit(3);

    expect(describeOccurrences($query->all()))->toBe([
        'Class 2026-03-03 18:00',
        'Trivia 2026-03-03 19:00',
        'Trivia 2026-03-10 19:00',
    ]);
});

it('sorts occurrences starting at the same time by element ID', function () use ($range): void {
    $query = occurrenceQuery([
        'B' => oneOff('2026-03-12 20:00:00'),
        'A' => oneOff('2026-03-12 20:00:00'),
        'C' => oneOff('2026-03-12 20:00:00'),
    ], $range)->orderBy(['start' => SORT_DESC]);

    expect(describeOccurrences($query->all()))->toBe([
        'B 2026-03-12 20:00',
        'A 2026-03-12 20:00',
        'C 2026-03-12 20:00',
    ]);
});

it('includes the element, its event date and a recurrence ID', function () use ($range): void {
    $date = trivia();
    $occurrence = occurrenceQuery(['Trivia' => $date], $range)->one();

    expect($occurrence)->toBeInstanceOf(Occurrence::class)
        ->and((string) $occurrence->element)->toBe('Trivia')
        ->and($occurrence->eventDate)->toBe($date)
        ->and($occurrence->getEnd()->format('Y-m-d H:i'))->toBe('2026-03-03 21:00')
        ->and($occurrence->getRecurrenceId())->toEqual($occurrence->getStart());
});

it('includes occurrences in progress by default', function (): void {
    $events = [
        'Conference' => oneOff('2026-02-27 09:00:00', '+5 days'),
        'Trivia' => trivia(),
    ];
    $range = ['from' => '2026-03-03 20:00:00', 'to' => '2026-03-10 23:59:59'];

    expect(describeOccurrences(occurrenceQuery($events, $range)->all()))->toBe([
        'Conference 2026-02-27 09:00',
        'Trivia 2026-03-03 19:00',
        'Trivia 2026-03-10 19:00',
    ])
        ->and(describeOccurrences(occurrenceQuery($events, $range)->includeInProgress(false)->all()))->toBe([
            'Trivia 2026-03-10 19:00',
        ]);
});

it('sorts by start descending', function () use ($range): void {
    $query = occurrenceQuery([
        'Trivia' => trivia(),
        'Concert' => oneOff('2026-03-12 20:00:00'),
    ], $range)->orderBy(['start' => SORT_DESC])->limit(2);

    expect(describeOccurrences($query->all()))->toBe([
        'Trivia 2026-03-31 19:00',
        'Trivia 2026-03-24 19:00',
    ]);
});

it('applies limit and offset, and counts all occurrences', function () use ($range): void {
    $query = occurrenceQuery(['Trivia' => trivia()], $range)->offset(1)->limit(2);

    expect(describeOccurrences($query->all()))->toBe([
        'Trivia 2026-03-10 19:00',
        'Trivia 2026-03-17 19:00',
    ])
        ->and($query->count())->toBe(5)
        ->and($query->exists())->toBeTrue();
});

it('finds occurrences of long-running events', function (): void {
    $query = occurrenceQuery(['Trivia' => trivia()], [
        'from' => '2046-03-01 00:00:00',
        'to' => '2046-03-07 23:59:59',
    ]);

    expect(describeOccurrences($query->all()))->toBe(['Trivia 2046-03-06 19:00']);
});

it('requires a `to` date', function (): void {
    occurrenceQuery(['Trivia' => trivia()])->count();
})->throws(InvalidConfigException::class, 'require a `to` date');

it('returns occurrences far ahead when `to` is far ahead', function (): void {
    $occurrences = occurrenceQuery(['Trivia' => trivia()], ['to' => '+100 years'])->all();

    expect(end($occurrences)->getStart())->toBeGreaterThan(new DateTime('+99 years'));
});

it('works with the paginator', function () use ($range): void {
    $query = occurrenceQuery(['Trivia' => trivia()], $range);

    $paginator = new Paginator($query, ['pageSize' => 2, 'currentPage' => 3]);

    expect($paginator->getTotalPages())->toBe(3)
        ->and(describeOccurrences($paginator->getPageResults()))->toBe(['Trivia 2026-03-31 19:00'])
        ->and($query->findCount)->toBe(1);
});

it('returns consecutive pages', function () use ($range): void {
    $events = ['Trivia' => trivia(), 'Concert' => oneOff('2026-03-12 20:00:00')];
    $all = describeOccurrences(occurrenceQuery($events, $range)->all());

    $pages = [];
    foreach ([0, 2, 4] as $offset) {
        $pages = [...$pages, ...describeOccurrences(occurrenceQuery($events, $range)->offset($offset)->limit(2)->all())];
    }

    expect($pages)->toBe($all);
});

it('finds events again when the range changes', function () use ($range): void {
    $query = occurrenceQuery(['Trivia' => trivia()], $range);
    $query->count();
    $query->to('2026-03-15');

    expect($query->count())->toBe(2)
        ->and($query->findCount)->toBe(2);
});

describe('onePerEvent', function () use ($range): void {
    $events = fn (): array => [
        'Trivia' => trivia(),
        'Concert' => oneOff('2026-03-12 20:00:00'),
        'Past' => oneOff('2026-02-12 20:00:00'),
    ];

    it('returns the next occurrence of each event', function () use ($events, $range): void {
        $query = occurrenceQuery($events(), $range)->onePerEvent();

        expect(describeOccurrences($query->all()))->toBe([
            'Trivia 2026-03-03 19:00',
            'Concert 2026-03-12 20:00',
        ])
            ->and($query->count())->toBe(2);
    });

    it('returns the latest occurrence of each event when sorted in descending order', function () use ($events, $range): void {
        $query = occurrenceQuery($events(), $range)->onePerEvent()->orderBy(['start' => SORT_DESC]);

        expect(describeOccurrences($query->all()))->toBe([
            'Trivia 2026-03-31 19:00',
            'Concert 2026-03-12 20:00',
        ]);
    });

    it('returns an occurrence in progress as the next', function (bool $includeInProgress, array $expected): void {
        $query = occurrenceQuery([
            'Conference' => oneOff('2026-02-27 09:00:00', '+5 days'),
            'Trivia' => trivia(),
        ], ['from' => '2026-03-03 20:00:00', 'to' => '2026-03-10 23:59:59'])
            ->onePerEvent()
            ->includeInProgress($includeInProgress);

        expect(describeOccurrences($query->all()))->toBe($expected);
    })->with([
        'including in progress' => [true, ['Conference 2026-02-27 09:00', 'Trivia 2026-03-03 19:00']],
        'excluding in progress' => [false, ['Trivia 2026-03-10 19:00']],
    ]);

    it('does not require a `to` date', function (): void {
        $query = occurrenceQuery([
            'Trivia' => trivia(),
            'Concert' => oneOff('2046-03-12 20:00:00'),
        ], ['from' => '2046-03-01 00:00:00'])->onePerEvent();

        expect(describeOccurrences($query->all()))->toBe([
            'Trivia 2046-03-06 19:00',
            'Concert 2046-03-12 20:00',
        ]);
    });

    it('requires a `to` date when sorted in descending order', function (): void {
        occurrenceQuery(['Trivia' => trivia()])->onePerEvent()->orderBy(['start' => SORT_DESC])->count();
    })->throws(InvalidConfigException::class, 'require a `to` date');

    it('finds the occurrences again when the order changes', function () use ($events, $range): void {
        $query = occurrenceQuery($events(), $range)->onePerEvent();
        $query->all();
        $query->orderBy(['start' => SORT_DESC]);

        expect(describeOccurrences($query->all()))->toBe([
            'Trivia 2026-03-31 19:00',
            'Concert 2026-03-12 20:00',
        ]);
    });
});

it('cannot be filtered with where()', function () use ($range): void {
    occurrenceQuery([], $range)->where(['id' => 1]);
})->throws(NotSupportedException::class);

it('can only be ordered by start or end', function () use ($range): void {
    occurrenceQuery([], $range)->orderBy('title')->all();
})->throws(NotSupportedException::class);

it('cannot be combined with an `inRange` criteria for the field', function () use ($range): void {
    $elementQuery = test()->createStub(ElementQuery::class);
    $elementQuery->method('__get')->willReturnMap([['eventDate', ['inRange' => ['2025-01-01', '2025-12-31']]]]);

    (new OccurrenceQuery(['elementQueries' => [[$elementQuery, 'eventDate']], ...$range]))->all();
})->throws(InvalidConfigException::class, 'Use `from` and `to` instead');
