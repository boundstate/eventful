---
icon: lucide/database-search
---

# Event queries

Assuming you have a `meetings` section and that the entry type has an event date field with the handle `eventDate`,
you can query all ongoing and upcoming meetings in your template as follows:

```twig
{% set meetings = craft.entries()
    .section('meetings')
    .eventDate({ lastEnd: ['or', '>= now', ':empty:'] })
    .orderBy('eventDate ASC')
    .all() %}
```

Criteria can be combined, e.g. `{ repeats: true, firstStart: '> now' }`.

| Criteria                                   | Result                                            |
| ------------------------------------------ | ------------------------------------------------- |
| `{ lastEnd: ['or', '>= now', ':empty:'] }` | Ongoing and future (last occurrence hasn't ended) |
| `{ lastEnd: '>= now' }`                    | Ongoing and future, excluding never-ending events |
| `{ lastEnd: '< now' }`                     | Past (all occurrences have ended)                 |
| `{ firstStart: '> now' }`                  | Only future (no occurrence has started)           |
| `{ repeats: true }`                        | Repeating events                                  |
| `{ repeats: false }`                       | One-time events                                   |
| `{ allDay: true }`                         | All day events                                    |
| `{ allDay: false }`                        | Timed events                                      |

To find elements with or without an event date, use `.eventDate(':notempty:')` or `.eventDate(':empty:')`.

## Events in a range

Use the `inRange` query filter to find events that start in a range, or started before the range but are still in progress:

```twig
{% set start = date('monday this week') %}
{% set end = start|date_modify('+1 week') %}

{% set meetings = craft.entries()
    .section('meetings')
    .eventDate({ inRange: [start, end] })
    .orderBy('eventDate ASC')
    .all() %}
```

The `inRange` query filter compares against each event's first start and last end,
so it may return repeating events without any occurrences actually in the range.

To list the occurrences that are actually in the range, use `getOccurrencesInRange()`,
or to list the occurrences of all the events sorted together, use an [occurrence query](#occurrence-queries).

```twig
{% for meeting in meetings %}
    {% for occurrence in meeting.eventDate.getOccurrencesInRange(start, end, includeInProgress: true) %}
        <p>{{ meeting.title }}: {{ occurrence|eventDate }}</p>
    {% endfor %}
{% endfor %}
```

!!! tip ""

    Both ends of the range are inclusive, so an occurrence that starts exactly at the end of the range is included.
    An occurrence that ends exactly at the start of the range isn't in progress, so it's excluded.

## Events from all sources

To query the events of every source shown on the control panel calendar (e.g. for a calendar on the front end),
use `getEventQueries()`. It returns a new query for each source, keyed by source, with the source's custom query params
and the given date criteria applied, which you can modify before getting the events:

```php
use boundstate\eventful\Eventful;
use boundstate\eventful\models\ProductEventType;

$events = Eventful::getInstance()->events;
$elementsBySource = [];

foreach ($events->getEventQueries(date: ['inRange' => [$start, $end]]) as $key => $query) {
    $source = $events->findSourceByKey($key);

    if ($source->type instanceof ProductEventType) {
        // products don't have an author, so use a field instead
        $query->andRelatedTo(['targetElement' => $currentUser, 'field' => 'hosts']);
    } else {
        $query->andRelatedTo($currentUser);
    }

    $elementsBySource[$key] = $query->all();
}
```

Use `andRelatedTo()` and `andWhere()` rather than `relatedTo()` and `where()`,
which would replace any criteria from the source's custom query params.

You can also limit the queries to some sources with `sourceKeys`, or to the events a user can access with `user`.
The `user` criteria are applied to the queries you get, so changing the author criteria could give access to more events.

If you don't need to modify the queries, `getEvents()` takes the same arguments and returns the events of each source.

## Occurrence queries

To list each occurrence of the events separately (e.g. a weekly event once per week), sorted by start,
call `findOccurrences()` on an element query:

```twig
{% set occurrences = craft.entries()
    .section('meetings')
    .findOccurrences()
    .to('+3 months')
    .limit(10)
    .all() %}

{% for occurrence in occurrences %}
    <a href="{{ occurrence.element.url }}">{{ occurrence.element.title }}</a>
    {{ occurrence|eventDate }}
{% endfor %}
```

Filter and eager-load the events on the element query as usual (e.g. by section, category or `eventDate` criteria),
then set these occurrence criteria with methods like `.to('+3 months')`.
The occurrence query sets the event date field's `inRange` criteria itself, so use `from` and `to` instead
(setting both throws an error).

| Criteria            | Description                                                                                                                 |
| ------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `from`              | Occurrences in progress or starting at or after this date are included (default `'now'`)                                    |
| `to`                | Occurrences starting at or before this date are included (required, since events can repeat forever, except as noted below) |
| `includeInProgress` | Whether to include occurrences that started before `from` but haven't ended (default `true`)                                |
| `field`             | The handle of the event date field, if the elements have more than one                                                      |
| `onePerEvent`       | Whether to include only the first occurrence of each event, in the query's order (default `false`)                          |

So to list only upcoming occurrences, and not those already in progress, set `includeInProgress: false`.
In-progress occurrences are included by default so that long events, like an exhibition or a festival, stay listed
while they're still on. Note that `getOccurrencesInRange()` and `getNextOccurrence()` on a single event date
default `includeInProgress` to `false`.

Occurrences are sorted by start date, or with `.orderBy({ start: SORT_DESC })` (or `end`),
then by element ID, so occurrences starting at the same time always appear in the same order.

Each occurrence has the following properties, and can be formatted with the [`eventDate` filter](twig-filters.md):

| Property       | Description                                                         |
| -------------- | ------------------------------------------------------------------- |
| `element`      | The event element (e.g. the entry)                                  |
| `eventDate`    | The element's event date field value                                |
| `start`        | When this occurrence starts                                         |
| `end`          | When this occurrence ends                                           |
| `allDay`       | Whether the event is all day                                        |
| `recurrenceId` | Identifies the occurrence among the event's occurrences (see below) |

To link to a particular occurrence, use `recurrenceId` rather than `start`.
It's the occurrence's scheduled start, which is currently always the same as `start`,
but will stay the same if occurrences can be rescheduled in future:

```twig
<a href="{{ url(occurrence.element.url, { occurrence: occurrence.recurrenceId|atom }) }}">
```

### One occurrence per event

To list each event only once, at its next date (e.g. a few upcoming events on a home page), set `onePerEvent`:

```twig
{% set occurrences = craft.entries()
    .section('meetings')
    .findOccurrences({ onePerEvent: true })
    .limit(3)
    .all() %}
```

That way, a weekly event doesn't fill the list. An occurrence in progress counts as the event's next one,
unless `includeInProgress` is `false`. `to` is optional here, since there's only one occurrence per event to find.

The query's order decides which occurrence is included: sorted in descending order (e.g. `.orderBy({ start: SORT_DESC })`),
it's each event's latest occurrence in the range instead, so `to` is required. For example, to list recent events:

```twig
{% set occurrences = craft.entries()
    .section('meetings')
    .findOccurrences({ from: '-1 month', to: 'now', includeInProgress: false, onePerEvent: true })
    .orderBy({ start: SORT_DESC })
    .all() %}
```

`count()` and pagination count the events with an occurrence in the range.

### Pagination

Occurrence queries can be paginated like element queries:

```twig
{% paginate craft.entries()
    .section('meetings')
    .findOccurrences()
    .to('+3 months')
    .limit(10) as pageInfo, occurrences %}
```

### Calendars

To display occurrences on a calendar, query the month's occurrences, then list those that overlap each day.
That way, events lasting several days appear on each of them, and events that started last month
appear from the first day of the month:

```twig
{% set monthStart = date('first day of this month midnight') %}
{% set monthEnd = monthStart|date_modify('+1 month -1 second') %}

{% set occurrences = craft.entries()
    .section('meetings')
    .findOccurrences()
    .from(monthStart)
    .to(monthEnd)
    .all() %}

{% for day in 1..monthStart|date('t') %}
    {% set dayStart = monthStart|date_modify("+#{day - 1} days") %}
    {% set dayEnd = dayStart|date_modify('+1 day') %}

    <h3>{{ dayStart|date('l, F j') }}</h3>
    {% for occurrence in occurrences|filter(o => o.start < dayEnd and o.end > dayStart) %}
        {{ occurrence.element.title }} {{ occurrence|eventDate }}
    {% endfor %}
{% endfor %}
```

To list each occurrence only on the day it starts, group them instead, starting those in progress
on the first day of the month:

```twig
{% set occurrencesByDay = occurrences|group(o => max(o.start, monthStart)|date('Y-m-d')) %}
```

### Occurrences from all sources

To query the occurrences of every source shown on the control panel calendar (e.g. entries and Commerce products) together,
use `craft.eventful.occurrences()`. It takes the same criteria, except `field`, since each source uses
its own event date field. Limit it to some sources by passing `sources`:

```twig
{% set occurrences = craft.eventful
    .occurrences({ sources: ['entry:meetings:meeting', 'productType:workshops'] })
    .to('+1 month')
    .all() %}
```

In PHP, use `getOccurrenceQuery()`, which also takes a `user` to only query the events they can access:

```php
use boundstate\eventful\Eventful;

$query = Eventful::getInstance()->events->getOccurrenceQuery(sourceKeys: ['entry:meetings:meeting'])
    ->to('+1 month');
```

<!-- prettier-ignore -->
!!! note

    Occurrence queries load every event with occurrences in the range, not just the current page,
    so keep the range as small as you need, particularly with many events.
