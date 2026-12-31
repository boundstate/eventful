<?php

use boundstate\eventful\fields\EventDate as EventDateField;
use boundstate\eventful\models\EventDate;
use GraphQL\Error\UserError;
use GraphQL\Executor\ExecutionResult;
use GraphQL\GraphQL;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Schema;
use Recurr\RecurrenceCollection;

function executeEventDateQuery(EventDate $date, string $selection): ExecutionResult
{
    $schema = new Schema(['query' => new ObjectType([
        'name' => 'Query',
        'fields' => ['date' => [
            'type' => (new EventDateField)->getContentGqlType(),
            'resolve' => fn (): EventDate => $date,
        ]],
    ])]);

    return GraphQL::executeQuery($schema, "{ date { $selection } }");
}

function queryEventDate(EventDate $date, string $selection): array
{
    $result = executeEventDateQuery($date, $selection)->toArray();
    expect($result)->not->toHaveKey('errors');

    return $result['data']['date'];
}

function gqlEvent(array $config = []): EventDate
{
    return new EventDate([
        'start' => '2026-03-02 15:00:00',
        'end' => '2026-03-02 16:00:00',
        'timezone' => 'America/Toronto',
        ...$config,
    ]);
}

function gqlDailyEvent(array $config = []): EventDate
{
    return gqlEvent(['repeat' => true, 'freq' => EventDate::FREQ_DAILY, 'allowNeverEnding' => true, ...$config]);
}

const REPEAT_SETTINGS = 'repeat freq interval byDay byMonthDay ends count until inDates exDates repeatDescription';

it('returns dates in the event timezone', function () {
    expect(queryEventDate(gqlEvent(), 'start end timezone allDay'))->toBe([
        'start' => '2026-03-02T10:00:00-05:00',
        'end' => '2026-03-02T11:00:00-05:00',
        'timezone' => 'America/Toronto',
        'allDay' => false,
    ]);
});

it('returns the days of an all day event in the system timezone', function () {
    setSystemTimezone('Asia/Tokyo');
    $date = new EventDate(['start' => '2026-03-02', 'end' => '2026-03-03', 'allDay' => true, 'timezone' => 'Asia/Tokyo']);

    expect(queryEventDate($date, 'start end timezone allDay occurrences { start end allDay recurrenceId }'))->toBe([
        'start' => '2026-03-02T00:00:00+09:00',
        'end' => '2026-03-03T23:59:59+09:00',
        'timezone' => 'Asia/Tokyo',
        'allDay' => true,
        'occurrences' => [
            ['start' => '2026-03-02T00:00:00+09:00', 'end' => '2026-03-03T23:59:59+09:00', 'allDay' => true, 'recurrenceId' => '2026-03-02T00:00:00+09:00'],
        ],
    ]);
});

it('has no repeat settings unless the event repeats', function () {
    $result = queryEventDate(gqlEvent(), REPEAT_SETTINGS);

    expect($result['repeat'])->toBeFalse()
        ->and(array_filter($result, fn (mixed $value): bool => $value !== null))->toBe(['repeat' => false]);
});

it('returns only the repeat settings that apply', function (array $config, array $expected) {
    $result = queryEventDate(gqlDailyEvent($config), REPEAT_SETTINGS);
    unset($result['repeatDescription']);

    expect(array_filter($result, fn (mixed $value): bool => $value !== null && $value !== []))
        ->toBe(['repeat' => true, ...$expected]);
})->with([
    'forever' => [[], ['freq' => 'DAILY', 'interval' => 1]],
    'weekly with a count' => [
        ['freq' => 'WEEKLY', 'interval' => 2, 'byDay' => ['MO', 'WE'], 'byMonthDay' => ['2'], 'ends' => 'count', 'count' => 5, 'until' => '2026-05-01'],
        ['freq' => 'WEEKLY', 'interval' => 2, 'byDay' => ['MO', 'WE'], 'ends' => 'count', 'count' => 5],
    ],
    'monthly until a date' => [
        ['freq' => 'MONTHLY', 'byMonthDay' => ['2'], 'ends' => 'until', 'until' => '2026-06-30'],
        ['freq' => 'MONTHLY', 'interval' => 1, 'byMonthDay' => [2], 'ends' => 'until', 'until' => '2026-06-30T23:59:59-04:00'],
    ],
    'monthly on a weekday' => [
        ['freq' => 'MONTHLY', 'byDay' => ['1MO'], 'byMonthDay' => ['2'], 'exDates' => ['2026-04-06']],
        ['freq' => 'MONTHLY', 'interval' => 1, 'byDay' => ['1MO'], 'exDates' => ['2026-04-06']],
    ],
]);

it('returns the repeat description', function () {
    expect(queryEventDate(gqlDailyEvent(), 'repeatDescription'))->toBe(['repeatDescription' => 'Daily']);
});

it('returns the occurrences in a range', function (string $arguments, array $expected) {
    $result = queryEventDate(gqlDailyEvent(), "occurrences($arguments) { start }");

    expect(array_map(fn (array $o): string => substr($o['start'], 0, 10), $result['occurrences']))->toBe($expected);
})->with([
    'limit' => ['limit: 2', ['2026-03-02', '2026-03-03']],
    'from' => ['from: "2026-04-01", limit: 2', ['2026-04-01', '2026-04-02']],
    'to' => ['to: "2026-03-04"', ['2026-03-02', '2026-03-03', '2026-03-04']],
    'from and to' => ['from: "2026-04-01", to: "2026-04-03"', ['2026-04-01', '2026-04-02', '2026-04-03']],
    'to with a time' => ['to: "2026-03-04T00:00:00-05:00"', ['2026-03-02', '2026-03-03']],
    'from, to and limit' => ['from: "2026-04-01", to: "2026-04-10", limit: 1', ['2026-04-01']],
    'not in progress' => ['from: "2026-04-01T10:30:00-04:00", limit: 1', ['2026-04-02']],
    'in progress' => ['from: "2026-04-01T10:30:00-04:00", includeInProgress: true, limit: 1', ['2026-04-01']],
    'ended when the range starts' => ['from: "2026-04-01T11:00:00-04:00", includeInProgress: true, limit: 1', ['2026-04-02']],
    'range before the event' => ['from: "2026-01-01", to: "2026-02-01"', []],
    'reversed range' => ['from: "2026-04-03", to: "2026-04-01"', []],
]);

it('reads dates without a timezone in the system timezone', function () {
    setSystemTimezone('America/Toronto');

    expect(queryEventDate(gqlDailyEvent(), 'occurrences(from: "2026-04-01T10:00", limit: 1) { start }'))
        ->toBe(['occurrences' => [['start' => '2026-04-01T10:00:00-04:00']]]);
});

it('only accepts now and ISO 8601 dates', function (string $value, bool $valid) {
    $result = executeEventDateQuery(gqlDailyEvent(), "occurrences(to: \"$value\", limit: 1) { start }");

    expect($result->errors === [])->toBe($valid);
})->with([
    ['now', true],
    ['2028-02-29', true],
    ['2026-04-01T10:00', true],
    ['2026-04-01T10:00:00Z', true],
    ['2026-04-01T10:00:00.000Z', true],
    ['2026-04-01T10:00:00-04:00', true],
    ['2026-02-31', false],
    ['2026-13-01', false],
    ['2026-04-01T25:00', false],
    ['2026-07', false],
    ['7/31/2026', false],
    ['tomorrow', false],
    ['+1 month', false],
    ['1785470400', false],
    ['', false],
]);

it('expires cached occurrences from now when the first one starts', function () {
    $elements = fakeElements();
    $start = new DateTime('+1 hour');
    $date = new EventDate(['start' => $start, 'end' => new DateTime('+2 hours'), 'timezone' => 'UTC']);

    queryEventDate($date, 'occurrences(from: "2026-01-01") { start }');
    expect($elements->expiryDate)->toBeNull();

    queryEventDate($date, 'occurrences(from: "now") { start }');
    expect($elements->expiryDate->getTimestamp())->toBe($start->getTimestamp());
});

it('caps the occurrences', function (string $arguments) {
    expect(queryEventDate(gqlDailyEvent(), "occurrences$arguments { start }")['occurrences'])->toHaveCount(732);
})->with(['', '(limit: 5000)', '(to: "2050-01-01")']);

it('only generates the same occurrences once', function () {
    $date = new class(['start' => '2026-03-02 15:00:00', 'end' => '2026-03-02 16:00:00', 'timezone' => 'UTC']) extends EventDate
    {
        public int $generated = 0;

        public function getOccurrencesInRange(DateTimeInterface $start, ?DateTimeInterface $end, bool $includeInProgress = false, ?int $limit = null): RecurrenceCollection
        {
            $this->generated++;

            return parent::getOccurrencesInRange($start, $end, $includeInProgress, $limit);
        }
    };

    queryEventDate($date, 'a: occurrences { start } b: occurrences { start } c: occurrences(limit: 1) { start }');

    expect($date->generated)->toBe(2);
});

it('rejects invalid arguments', function (string $arguments, string $message) {
    $result = executeEventDateQuery(gqlDailyEvent(), "occurrences($arguments) { start }");

    // Craft reports the original exception, if it's safe to show (see `craft\services\Gql::handleQueryErrors()`)
    $exception = $result->errors[0];
    while ($exception->getPrevious()) {
        $exception = $exception->getPrevious();
    }

    expect($exception)->toBeInstanceOf(UserError::class)
        ->and($exception->getMessage())->toBe($message);
})->with([
    ['limit: 0', '`limit` must be at least 1.'],
    ['from: "nonsense"', '`from` must be `now`, a date like `2026-07-31`, or an ISO 8601 date and time like `2026-07-31T10:00:00-04:00`.'],
    ['to: "nonsense"', '`to` must be `now`, a date like `2026-07-31`, or an ISO 8601 date and time like `2026-07-31T10:00:00-04:00`.'],
    ['from: "9999-01-01"', '`from` can’t be more than 10 years from now.'],
]);

it('returns the next occurrence, and expires cached results when it starts', function () {
    $elements = fakeElements();
    $start = new DateTime('+1 hour');
    $date = new EventDate(['start' => $start, 'end' => new DateTime('+2 hours'), 'timezone' => 'UTC']);

    expect(queryEventDate($date, 'nextOccurrence { start }'))
        ->toBe(['nextOccurrence' => ['start' => $start->format(DATE_ATOM)]])
        ->and($elements->expiryDate->getTimestamp())->toBe($start->getTimestamp());
});

it('returns an occurrence in progress as the next one, and expires cached results when it ends', function () {
    $elements = fakeElements();
    $start = new DateTime('-1 hour');
    $end = new DateTime('+1 hour');
    $date = new EventDate(['start' => $start, 'end' => $end, 'timezone' => 'UTC']);

    expect(queryEventDate($date, 'nextOccurrence { start }'))->toBe(['nextOccurrence' => null])
        ->and($elements->expiryDate)->toBeNull()
        ->and(queryEventDate($date, 'nextOccurrence(includeInProgress: true) { start }'))
        ->toBe(['nextOccurrence' => ['start' => $start->format(DATE_ATOM)]])
        ->and($elements->expiryDate->getTimestamp())->toBe($end->getTimestamp());
});
