<?php

use boundstate\eventful\fields\EventDate;
use craft\base\ElementInterface;

describe('settings', function () {
    it('converts the legacy all day setting', function (bool $allDay, string $allDayMode) {
        expect((new EventDate(['allDay' => $allDay]))->allDayMode)->toBe($allDayMode);
    })->with([
        [true, EventDate::ALL_DAY_ALWAYS],
        [false, EventDate::ALL_DAY_NEVER],
    ]);

    it('does not save the legacy all day setting', function () {
        expect((new EventDate(['allDay' => true]))->getSettings())
            ->not->toHaveKey('allDay')
            ->toHaveKey('allDayMode', EventDate::ALL_DAY_ALWAYS);
    });
});

describe('normalizeValue', function () {
    $timed = [
        'start' => '2026-03-02 15:00:00',
        'end' => '2026-03-02 16:00:00',
        'timezone' => 'America/Toronto',
    ];

    it('uses the field setting unless all day is optional', function (string $allDayMode, ?bool $stored, bool $expected) use ($timed) {
        $field = new EventDate(['allDayMode' => $allDayMode]);
        $value = $stored === null ? $timed : [...$timed, 'allDay' => $stored];

        expect($field->normalizeValue($value, null)->allDay)->toBe($expected);
    })->with([
        [EventDate::ALL_DAY_NEVER, true, false],
        [EventDate::ALL_DAY_ALWAYS, false, true],
        [EventDate::ALL_DAY_OPTIONAL, true, true],
        [EventDate::ALL_DAY_OPTIONAL, false, false],
        [EventDate::ALL_DAY_OPTIONAL, null, false],
    ]);

    it('ignores the time inputs of an all day event from the request', function () {
        setSystemTimezone('America/Los_Angeles');
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_OPTIONAL]);

        $value = $field->normalizeValueFromRequest([
            'allDay' => '1',
            'start' => ['date' => '2026-03-02', 'time' => '10:00', 'timezone' => 'America/Toronto'],
            'end' => ['time' => '11:00', 'timezone' => 'America/Toronto'],
            'timezone' => 'America/Toronto',
        ], null);

        expect($value->allDay)->toBeTrue()
            ->and($value->start->format('Y-m-d H:i'))->toBe('2026-03-02 00:00')
            ->and($value->end->format('Y-m-d H:i:s'))->toBe('2026-03-02 23:59:59')
            ->and($value->validate())->toBeTrue();
    });

    it('uses the end date of an all day event from the request', function () {
        setSystemTimezone('America/Los_Angeles');
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_OPTIONAL]);

        $value = $field->normalizeValueFromRequest([
            'allDay' => '1',
            'start' => ['date' => '2026-03-02', 'time' => '10:00', 'timezone' => 'America/Toronto'],
            'end' => ['date' => '2026-03-04', 'time' => '11:00', 'timezone' => 'America/Toronto'],
            'timezone' => 'America/Toronto',
        ], null);

        expect($value->start->format('Y-m-d H:i'))->toBe('2026-03-02 00:00')
            ->and($value->end->format('Y-m-d H:i:s'))->toBe('2026-03-04 23:59:59')
            ->and($value->validate())->toBeTrue();
    });

    it('ignores the end date of an event from the request unless all day', function () {
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_OPTIONAL]);

        $value = $field->normalizeValueFromRequest([
            'start' => ['date' => '2026-03-02', 'time' => '10:00', 'timezone' => 'America/Toronto'],
            'end' => ['date' => '2026-03-04', 'time' => '11:00', 'timezone' => 'America/Toronto'],
            'timezone' => 'America/Toronto',
        ], null);

        expect($value->end->format('Y-m-d H:i'))->toBe('2026-03-02 11:00');
    });

    it('uses the system timezone rather than the user\'s preferred one for all day events from the request', function () {
        setSystemTimezone('America/Los_Angeles');
        // in the control panel, Craft's timezone (and the one the inputs post) is the user's preferred one
        Craft::$app->setTimeZone('America/Toronto');
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_ALWAYS]);

        $value = $field->normalizeValueFromRequest([
            'start' => ['date' => '2026-03-02', 'time' => '10:00', 'timezone' => 'America/Toronto'],
            'end' => ['date' => '2026-03-02', 'time' => '11:00', 'timezone' => 'America/Toronto'],
        ], null);

        expect($value->start->format('Y-m-d H:i e'))->toBe('2026-03-02 00:00 America/Los_Angeles');
    });

    it('ignores the time inputs of an always all day field from the request', function () {
        setSystemTimezone('America/Los_Angeles');
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_ALWAYS]);

        $value = $field->normalizeValueFromRequest([
            'start' => ['date' => '2026-03-02', 'time' => '10:00', 'timezone' => 'America/Toronto'],
            'end' => ['date' => '2026-03-02', 'time' => '11:00', 'timezone' => 'America/Toronto'],
            'timezone' => 'America/Toronto',
        ], null);

        expect($value->allDay)->toBeTrue()
            ->and($value->start->format('Y-m-d H:i T'))->toBe('2026-03-02 00:00 PST')
            ->and($value->end->format('Y-m-d H:i:s T'))->toBe('2026-03-02 23:59:59 PST')
            ->and($value->validate())->toBeTrue();
    });

    it('reads dates as days in the event timezone', function (?string $timezone) {
        setSystemTimezone('America/Los_Angeles');
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_OPTIONAL]);

        $value = $field->normalizeValue(['start' => '2027-05-10', 'end' => '2027-05-12', 'allDay' => true, 'timezone' => $timezone], null);

        expect($value->start->format('Y-m-d H:i'))->toBe('2027-05-10 00:00')
            ->and($value->end->format('Y-m-d H:i:s'))->toBe('2027-05-12 23:59:59')
            ->and($value->validate())->toBeTrue();
    })->with(['Asia/Tokyo', 'America/Toronto', null]);

    it('reads the until date as the end of that day', function () {
        $value = (new EventDate)->normalizeValue([
            'start' => '2027-01-04T09:30:00-05:00',
            'end' => '2027-01-04T10:00:00-05:00',
            'timezone' => 'America/Toronto',
            'freq' => 'DAILY',
            'ends' => 'until',
            'until' => '2027-03-31',
        ], null);

        expect($value->until->format('Y-m-d H:i:s T'))->toBe('2027-03-31 23:59:59 EDT');
    });
});

describe('serializeValue', function () {
    it('stores whether the event is all day', function (bool $allDay) {
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_OPTIONAL]);
        $value = $field->normalizeValue([
            'start' => '2026-03-02 15:00:00',
            'end' => '2026-03-02 16:00:00',
            'timezone' => 'America/Toronto',
            'allDay' => $allDay,
        ], null);

        expect($field->serializeValue($value, null))->toHaveKey('allDay', $allDay);
    })->with([true, false]);
});

describe('getPreviewHtml', function () {
    it('shows the date of an all day event in any user timezone', function () {
        setSystemTimezone('America/Los_Angeles');
        $field = new EventDate(['allDayMode' => EventDate::ALL_DAY_ALWAYS]);
        $value = $field->normalizeValue(['start' => '2026-03-02 08:00:00', 'timezone' => 'America/Los_Angeles'], null);

        // in the control panel, Craft's timezone is the user's preferred one
        Craft::$app->setTimeZone('Pacific/Honolulu');

        expect($field->getPreviewHtml($value, $this->createMock(ElementInterface::class)))->toBe('Mar 2, 2026');
    });
});
