<?php

use boundstate\eventful\base\EventType;
use boundstate\eventful\db\OccurrenceQuery;
use boundstate\eventful\Eventful;
use boundstate\eventful\gql\queries\Occurrences as OccurrencesQuery;
use boundstate\eventful\gql\resolvers\Occurrences;
use boundstate\eventful\models\EntryEventType;
use boundstate\eventful\models\EventDate;
use boundstate\eventful\models\EventSource;
use boundstate\eventful\models\Occurrence;
use boundstate\eventful\services\Events;
use boundstate\eventful\transformers\ArrayTransformer;
use craft\base\ElementInterface;
use craft\elements\db\EntryQuery;
use craft\elements\Entry;
use craft\elements\User;
use craft\models\GqlSchema;
use craft\models\Section;
use craft\models\Site;
use craft\services\Sites;
use GraphQL\Error\UserError;

function useGqlSchema(string ...$scope): void
{
    Craft::$app->getGql()->setActiveSchema(new GqlSchema(['name' => 'Test', 'scope' => $scope]));
}

/**
 * Returns an entry query without its custom field behavior, which Craft generates when it's installed.
 */
function entryQuery(): EntryQuery
{
    return new class(Entry::class) extends EntryQuery
    {
        public mixed $eventDate = null;

        /** @var ElementInterface[] */
        public array $elements = [];

        public function eventDate(mixed $value): static
        {
            $this->eventDate = $value;

            return $this;
        }

        public function all($db = null): array
        {
            return $this->elements;
        }

        public function behaviors(): array
        {
            return [];
        }
    };
}

function meetingType(): EntryEventType
{
    return new class(['dateFieldHandle' => 'eventDate', 'section' => new Section(['id' => 5, 'uid' => 'meetings-uid'])]) extends EntryEventType
    {
        public function find(): EntryQuery
        {
            return entryQuery();
        }
    };
}

function restrictedQuery(array $params = []): EntryQuery|false
{
    $type = meetingType();
    $query = $type->find();
    Craft::configure($query, $params);
    $source = new EventSource(['type' => $type]);

    return Occurrences::restrictToSchema($query, $source, [1]) ? $query : false;
}

describe('canQueryWithGql', function () {
    it('requires permission to read the section', function (array $scope, bool $expected) {
        useGqlSchema(...$scope);

        expect(meetingType()->canQueryWithGql())->toBe($expected);
    })->with([
        [['sections.meetings-uid:read'], true],
        [['sections.meetings-uid:save'], false],
        [['sections.other-uid:read'], false],
        [[], false],
    ]);

    it('leaves out custom types by default', function () {
        useGqlSchema('sections.meetings-uid:read');
        $type = new class extends EventType
        {
            public function find(): EntryQuery
            {
                return entryQuery();
            }

            public function displayName(): string
            {
                return 'Custom';
            }
        };

        expect($type->canQueryWithGql())->toBeFalse();
    });
});

describe('restrictToSchema', function () {
    it('limits the site, section, drafts and revisions', function () {
        useGqlSchema('sections.meetings-uid:read');

        expect(json_encode(restrictedQuery(['drafts' => null, 'trashed' => null])->where))
            ->toContain('{"elements_sites.siteId":[1]}')
            ->toContain('{"entries.sectionId":5}')
            ->toContain('{"elements.draftId":null}')
            ->toContain('{"elements.revisionId":null}')
            ->toContain('{"elements.archived":false,"elements.dateDeleted":null}');
    });

    it('only allows active statuses', function (mixed $status, array|false $expected) {
        useGqlSchema('sections.meetings-uid:read');
        $query = restrictedQuery(['status' => $status]);

        expect($query ? $query->status : false)->toBe($expected);
    })->with([
        'any' => [null, ['live']],
        'live' => [['live'], ['live']],
        'live or disabled' => [['live', 'disabled'], ['live']],
        'live or disabled, as a string' => ['live, disabled', ['live']],
        'disabled' => ['disabled', false],
        'enabled' => ['enabled', ['live']],
        'enabled or disabled' => [['enabled', 'disabled'], ['live']],
        'capitalized' => ['Live', ['live']],
        'not enabled' => [['not', 'enabled'], false],
        'not disabled' => [['not', 'disabled'], ['live']],
        'not live' => [['not', 'live'], false],
    ]);

    it('limits an authenticated user to the entries they can view', function () {
        useGqlSchema('sections.meetings-uid:read');
        expect(restrictedQuery()->editable)->toBeNull();

        Craft::$app->getGql()->getActiveSchema()->user = $this->createStub(User::class);
        expect(restrictedQuery()->editable)->toBeTrue();
    });

    it('allows drafts and inactive elements if the schema does', function () {
        useGqlSchema('sections.meetings-uid:read', 'elements.drafts:read', 'elements.inactive:read');
        $query = restrictedQuery(['status' => null]);

        expect($query->status)->toBeNull()
            ->and(json_encode($query->where))->not->toContain('draftId')
            ->toContain('{"entries.sectionId":5}');
    });
});

describe('applyArguments', function () {
    it('applies the arguments to the query', function () {
        $query = new OccurrenceQuery;
        Occurrences::applyArguments($query, [
            'from' => '2026-07-01',
            'to' => '2026-08-01T00:00:00-04:00',
            'includeInProgress' => false,
        ]);

        expect($query->from->format(DATE_ATOM))->toBe('2026-07-01T00:00:00+00:00')
            ->and($query->to->getTimestamp())->toBe((new DateTime('2026-08-01T04:00:00Z'))->getTimestamp())
            ->and($query->includeInProgress)->toBeFalse()
            ->and($query->onePerEvent)->toBeFalse();
    });

    it('allows the longest range when it ends on a date', function () {
        $query = new OccurrenceQuery;
        Occurrences::applyArguments($query, ['from' => '2026-01-01', 'to' => '2028-01-01']);

        expect($query->to->format('Y-m-d H:i:s'))->toBe('2028-01-01 23:59:59');
    });

    it('does not require an end for one occurrence per event', function () {
        $query = new OccurrenceQuery;
        Occurrences::applyArguments($query, ['onePerEvent' => true]);

        expect($query->to)->toBeNull()->and($query->onePerEvent)->toBeTrue();
    });

    it('rejects ranges that could generate too many occurrences', function (array $arguments, string $message) {
        expect(fn () => Occurrences::applyArguments(new OccurrenceQuery, $arguments))->toThrow(UserError::class, $message);
    })->with([
        [[], '`to` is required unless `onePerEvent` is true.'],
        [['from' => '2026-01-01', 'to' => '2028-01-02'], '`to` can’t be more than 2 years after `from`.'],
        [['from' => '9999-01-01', 'onePerEvent' => true], '`from` can’t be more than 10 years from now.'],
    ]);
});

describe('resolve', function () {
    /**
     * Registers a `meetings` source with the given events, and a `private` one the schema can't query.
     *
     * @param  array<string, EventDate>  $events  by title
     */
    function useEvents(array $events): void
    {
        $test = test();
        $query = entryQuery();
        foreach ($events as $title => $date) {
            $element = $test->createStub(ElementInterface::class);
            $element->method('__toString')->willReturn($title);
            $element->method('getFieldValue')->willReturn($date);
            $query->elements[] = $element;
        }

        $private = meetingType();
        $private->section = new Section(['id' => 6, 'uid' => 'private-uid']);

        $service = $test->createStub(Events::class);
        $sources = [
            'meetings' => new EventSource(['type' => meetingType()]),
            'private' => new EventSource(['type' => $private]),
        ];
        $service->method('getSources')->willReturn($sources);
        $service->method('findSourceByKey')->willReturnCallback(fn (string $key): EventSource => $sources[$key]);
        $service->method('getEventQueries')->willReturnCallback(
            fn (mixed $date = null, ?array $extraQueryParams = null, ?array $sourceKeys = null): array => array_fill_keys($sourceKeys, $query),
        );

        $plugin = (new ReflectionClass(Eventful::class))->newInstanceWithoutConstructor();
        $plugin->set('events', $service);
        Eventful::setInstance($plugin);

        $sites = $test->createStub(Sites::class);
        $sites->method('getAllSites')->willReturn([
            new Site(['id' => 1, 'uid' => 'en-uid', 'handle' => 'en']),
            new Site(['id' => 2, 'uid' => 'fr-uid', 'handle' => 'fr']),
        ]);
        Craft::$app->set('sites', $sites);

        useGqlSchema('sections.meetings-uid:read', 'sites.en-uid:read');
    }

    function gqlMeeting(string $start, string $end, array $config = []): EventDate
    {
        return new EventDate(['start' => new DateTime($start), 'end' => new DateTime($end), 'timezone' => 'UTC', ...$config]);
    }

    function inOneWeek(): string
    {
        return date('Y-m-d', strtotime('+1 week'));
    }

    function resolvedTitles(array $arguments): array
    {
        return array_map(fn (Occurrence $o): string => (string) $o->element, Occurrences::resolve(null, $arguments));
    }

    afterEach(fn () => Eventful::setInstance(null));

    beforeEach(function () {
        $this->elements = fakeElements();
        useEvents([
            'Later' => gqlMeeting('+2 days', '+3 days'),
            'In progress' => gqlMeeting('-1 hour', '+1 hour'),
            'Soon' => gqlMeeting('+2 hours', '+3 hours'),
        ]);
    });

    it('returns a page of the sorted occurrences, and counts them all', function () {
        $arguments = ['to' => inOneWeek()];

        expect(resolvedTitles($arguments))->toBe(['In progress', 'Soon', 'Later'])
            ->and(resolvedTitles([...$arguments, 'limit' => 1, 'offset' => 1]))->toBe(['Soon'])
            ->and(Occurrences::resolveCount(null, $arguments))->toBe(3);
    });

    it('applies the max results config', function () {
        Craft::$app->getConfig()->getGeneral()->maxGraphqlResults = 2;

        expect(resolvedTitles(['to' => inOneWeek()]))->toHaveCount(2)
            ->and(resolvedTitles(['to' => inOneWeek(), 'limit' => 50]))->toHaveCount(2);
    });

    it('caps the occurrences', function () {
        $daily = ['repeat' => true, 'freq' => EventDate::FREQ_DAILY, 'allowNeverEnding' => true];
        useEvents(['A' => gqlMeeting('-1 day', '-23 hours', $daily), 'B' => gqlMeeting('-1 day', '-23 hours', $daily)]);

        expect(resolvedTitles(['to' => date('Y-m-d', strtotime('+1 year')), 'limit' => 5000]))->toHaveCount(ArrayTransformer::DEFAULT_LIMIT);
    });

    it('only registers the queries if the schema can query a source', function () {
        expect(array_keys(OccurrencesQuery::getQueries()))->toBe(['eventfulOccurrences', 'eventfulOccurrenceCount']);

        useGqlSchema('sections.other-uid:read', 'sites.en-uid:read');
        expect(OccurrencesQuery::getQueries())->toBe([]);
    });

    it('refuses sources that do not exist or the schema cannot query', function (string $key) {
        Occurrences::resolve(null, ['to' => inOneWeek(), 'sources' => [$key]]);
    })->with(['private', 'unknown'])->throws(UserError::class);

    it('refuses sites that do not exist or the schema cannot query', function (string $handle) {
        Occurrences::resolve(null, ['to' => inOneWeek(), 'site' => ['en', $handle]]);
    })->with(['fr', 'unknown'])->throws(UserError::class);

    it('returns nothing for no sources or sites', function (string $argument) {
        expect(resolvedTitles(['to' => inOneWeek(), $argument => []]))->toBe([]);
    })->with(['sources', 'site']);

    it('expires cached results when the first occurrence is over', function () {
        Occurrences::resolve(null, ['to' => inOneWeek()]);
        expect($this->elements->expiryDate->getTimestamp())->toEqualWithDelta(time() + 3600, 5);

        Occurrences::resolve(null, ['to' => inOneWeek(), 'includeInProgress' => false]);
        expect($this->elements->expiryDate->getTimestamp())->toEqualWithDelta(time() + 7200, 5);
    });

    it('does not expire cached results for a fixed range', function () {
        Occurrences::resolve(null, ['from' => date('Y-m-d'), 'to' => inOneWeek()]);

        expect($this->elements->expiryDate)->toBeNull();
    });
});
