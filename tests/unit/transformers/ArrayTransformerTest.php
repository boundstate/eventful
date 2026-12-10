<?php

use boundstate\eventful\transformers\ArrayTransformer;
use Recurr\Recurrence;
use Recurr\Rule;
use Recurr\Transformer\Constraint\AfterConstraint;
use Recurr\Transformer\Constraint\BeforeConstraint;
use Recurr\Transformer\Constraint\BetweenConstraint;
use Recurr\Transformer\ConstraintInterface;
use yii\base\InvalidArgumentException;

function weeklyRule(): Rule
{
    $tz = new DateTimeZone('America/Toronto');

    // Mondays, 10-11AM
    return (new Rule(null, new DateTime('2026-03-02 10:00', $tz), new DateTime('2026-03-02 11:00', $tz)))
        ->setFreq('WEEKLY')
        ->setByDay(['MO'])
        ->setCount(3);
}

/**
 * Daily, 10-11AM (UTC), starting Sunday, March 1, 2026, repeating forever.
 */
function dailyRule(): Rule
{
    $tz = new DateTimeZone('UTC');

    return (new Rule(null, new DateTime('2026-03-01 10:00', $tz), new DateTime('2026-03-01 11:00', $tz)))
        ->setFreq('DAILY');
}

function utc(string $date): DateTime
{
    return new DateTime($date, new DateTimeZone('UTC'));
}

/**
 * @param  iterable<Recurrence>  $recurrences
 */
function recurrenceTimes(iterable $recurrences): array
{
    $times = [];
    foreach ($recurrences as $recurrence) {
        $times[] = $recurrence->getStart()->format('Y-m-d H:i').' – '.$recurrence->getEnd()->format('H:i');
    }

    return $times;
}

it('generates recurrences from the rule', function () {
    expect(recurrenceTimes((new ArrayTransformer)->transform(weeklyRule())))->toBe([
        '2026-03-02 10:00 – 11:00',
        '2026-03-09 10:00 – 11:00',
        '2026-03-16 10:00 – 11:00',
    ]);
});

it('gives inclusions the start and end times of the rule', function () {
    $rule = weeklyRule()->setRDates(['2026-03-11']);

    expect(recurrenceTimes((new ArrayTransformer)->transform($rule)))
        ->toContain('2026-03-11 10:00 – 11:00');
});

it('gives inclusions of overnight events the same duration', function () {
    $tz = new DateTimeZone('America/Toronto');

    // Mondays, 11:30PM-12:30AM
    $rule = (new Rule(null, new DateTime('2026-03-02 23:30', $tz), new DateTime('2026-03-03 00:30', $tz)))
        ->setFreq('WEEKLY')
        ->setByDay(['MO'])
        ->setCount(1)
        ->setRDates(['2026-03-11']);

    $recurrences = (new ArrayTransformer)->transform($rule);

    expect($recurrences->last()->getStart()->format('Y-m-d H:i'))->toBe('2026-03-11 23:30')
        ->and($recurrences->last()->getEnd()->format('Y-m-d H:i'))->toBe('2026-03-12 00:30');
});

it('orders inclusions among the recurrences', function () {
    $rule = weeklyRule()->setRDates(['2026-03-11', '2026-02-20']);

    expect(recurrenceTimes((new ArrayTransformer)->transform($rule)))->toBe([
        '2026-02-20 10:00 – 11:00',
        '2026-03-02 10:00 – 11:00',
        '2026-03-09 10:00 – 11:00',
        '2026-03-11 10:00 – 11:00',
        '2026-03-16 10:00 – 11:00',
    ]);
});

it('does not duplicate occurrences for inclusions on the same date', function () {
    // March 9 is already a Monday of the rule, and March 11 is included twice
    $rule = weeklyRule()->setRDates(['2026-03-09', '2026-03-11', '2026-03-11']);

    expect(recurrenceTimes((new ArrayTransformer)->transform($rule)))->toBe([
        '2026-03-02 10:00 – 11:00',
        '2026-03-09 10:00 – 11:00',
        '2026-03-11 10:00 – 11:00',
        '2026-03-16 10:00 – 11:00',
    ]);
});

it('applies constraints to inclusions', function () {
    $rule = weeklyRule()->setRDates(['2026-03-11', '2026-02-20']);
    $constraint = new AfterConstraint(new DateTime('2026-03-05', new DateTimeZone('America/Toronto')));

    expect(recurrenceTimes((new ArrayTransformer)->transform($rule, $constraint)))->toBe([
        '2026-03-09 10:00 – 11:00',
        '2026-03-11 10:00 – 11:00',
        '2026-03-16 10:00 – 11:00',
    ]);
});

it('uses the start time for inclusion end times when the rule has no end date', function () {
    $rule = (new Rule(null, new DateTime('2026-03-02 10:00')))
        ->setFreq('WEEKLY')
        ->setCount(1)
        ->setRDates(['2026-03-04']);

    expect(recurrenceTimes((new ArrayTransformer)->transform($rule)))->toBe([
        '2026-03-02 10:00 – 10:00',
        '2026-03-04 10:00 – 10:00',
    ]);
});

describe('getRecurrences', function () {
    it('returns every occurrence of a rule with a count beyond the default limit', function () {
        $recurrences = ArrayTransformer::getRecurrences(dailyRule()->setCount(1000), null);

        expect($recurrences)->toHaveCount(1000)
            ->and($recurrences->last()->getStart()->format('Y-m-d'))->toBe('2028-11-24');
    });

    it('applies constraints beyond the virtual limit of a rule with a count', function () {
        $recurrences = ArrayTransformer::getRecurrences(
            dailyRule()->setCount(1000),
            ArrayTransformer::DEFAULT_LIMIT,
            new BetweenConstraint(utc('2028-11-23'), utc('2028-12-31')),
        );

        expect(recurrenceTimes($recurrences))->toBe([
            '2028-11-23 10:00 – 11:00',
            '2028-11-24 10:00 – 11:00',
        ]);
    });

    it('counts occurrences that fail the constraint toward the count', function () {
        $recurrences = ArrayTransformer::getRecurrences(
            dailyRule()->setCount(5),
            ArrayTransformer::DEFAULT_LIMIT,
            new AfterConstraint(utc('2026-03-03 12:00')),
        );

        expect(recurrenceTimes($recurrences))->toBe([
            '2026-03-04 10:00 – 11:00',
            '2026-03-05 10:00 – 11:00',
        ]);
    });

    it('returns every occurrence of a rule with an until date beyond the default limit', function () {
        $recurrences = ArrayTransformer::getRecurrences(dailyRule()->setUntil(utc('2028-11-24 23:59')), null);

        expect($recurrences)->toHaveCount(1000)
            ->and($recurrences->last()->getStart()->format('Y-m-d'))->toBe('2028-11-24');
    });

    it('returns up to the default limit', function (Rule $rule) {
        expect(ArrayTransformer::getRecurrences($rule, ArrayTransformer::DEFAULT_LIMIT))->toHaveCount(732);
    })->with([
        'with a count' => fn () => dailyRule()->setCount(1000),
        'with an until date' => fn () => dailyRule()->setUntil(utc('2028-11-24 23:59')),
        'repeating forever' => fn () => dailyRule(),
    ]);

    it('requires a limit for a rule that repeats forever, unless the constraint ends', function (?ConstraintInterface $constraint) {
        ArrayTransformer::getRecurrences(dailyRule(), null, $constraint);
    })->with([
        'without a constraint' => fn () => null,
        'with a constraint that never ends' => fn () => new AfterConstraint(utc('2026-03-03')),
    ])->throws(InvalidArgumentException::class);

    it('returns every occurrence of a rule that repeats forever before a date', function () {
        $recurrences = ArrayTransformer::getRecurrences(dailyRule(), null, new BeforeConstraint(utc('2028-11-24 23:59')));

        expect($recurrences)->toHaveCount(1000)
            ->and($recurrences->last()->getStart()->format('Y-m-d'))->toBe('2028-11-24');
    });

    it('returns every occurrence of a rule that repeats forever in a range', function () {
        $recurrences = ArrayTransformer::getRecurrences(
            dailyRule(),
            null,
            new BetweenConstraint(utc('2026-03-01 00:00'), utc('2028-11-24 23:59'), true),
        );

        expect($recurrences)->toHaveCount(1000)
            ->and($recurrences->last()->getStart()->format('Y-m-d'))->toBe('2028-11-24');
    });

    it('finds occurrences of a rule that repeats forever far beyond the default limit', function () {
        $recurrences = ArrayTransformer::getRecurrences(
            dailyRule(),
            2,
            new AfterConstraint(utc('2046-03-01 12:00')),
        );

        expect(recurrenceTimes($recurrences))->toBe([
            '2046-03-02 10:00 – 11:00',
            '2046-03-03 10:00 – 11:00',
        ]);
    });

    it('returns the limit despite exclusions', function () {
        $rule = dailyRule()->setExDates(['20260301', '20260302', '20260303']);

        expect(recurrenceTimes(ArrayTransformer::getRecurrences($rule, 2)))->toBe([
            '2026-03-04 10:00 – 11:00',
            '2026-03-05 10:00 – 11:00',
        ]);
    });

    it('counts inclusions toward the limit', function () {
        $rule = dailyRule()->setRDates(['2026-02-20']);

        expect(recurrenceTimes(ArrayTransformer::getRecurrences($rule, 2)))->toBe([
            '2026-02-20 10:00 – 11:00',
            '2026-03-01 10:00 – 11:00',
        ]);
    });

    it('can reuse a constraint', function () {
        $constraint = new BetweenConstraint(utc('2026-03-03'), utc('2026-03-05'));

        // the first run passes the end of the constraint, which makes Recurr set stopsTransformer
        // on it, so a second run would stop at its first occurrence before the constraint
        ArrayTransformer::getRecurrences(dailyRule(), ArrayTransformer::DEFAULT_LIMIT, $constraint);

        expect(recurrenceTimes(ArrayTransformer::getRecurrences(dailyRule(), ArrayTransformer::DEFAULT_LIMIT, $constraint)))->toBe([
            '2026-03-03 10:00 – 11:00',
            '2026-03-04 10:00 – 11:00',
        ]);
    });
});

describe('constraintEnds', function () {
    it('returns whether the constraint stops a rule that repeats forever', function (?ConstraintInterface $constraint, bool $expected) {
        expect(ArrayTransformer::constraintEnds($constraint))->toBe($expected);
    })->with([
        'range' => [fn () => new BetweenConstraint(utc('2026-03-01'), utc('2026-03-31')), true],
        'before a date' => [fn () => new BeforeConstraint(utc('2026-03-31')), true],
        'after a date' => [fn () => new AfterConstraint(utc('2026-03-01')), false],
        'none' => [null, false],
    ]);
});
