---
title: Occurrence
---

# Class Occurrence

An occurrence of an `EventDate`, which knows whether the event is all day.

Occurrences returned by an `OccurrenceQuery` also know their event's element and date.

<small class="block">Extends <span class="code">[Recurrence](https://github.com/simshaun/recurr/blob/v5.0.3/src/Recurr/Recurrence.php '\\Recurr\\Recurrence')</span></small>

## Properties

### allDay

```php
public bool $allDay
```

### element

The event's element, when returned by an `OccurrenceQuery`

```php
public ?ElementInterface $element
```

### eventDate

The event's date, when returned by an `OccurrenceQuery`

```php
public ?EventDate $eventDate
```

## Methods

### __construct

```php
public __construct(?DateTimeInterface $start = null, ?DateTimeInterface $end = null, int $index = 0, bool $allDay = false, ?ElementInterface $element = null, ?EventDate $eventDate = null): mixed
```

|              |                                                                                                                                                    |     |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------------------- | --- |
| `$start`     | <span class="code">?DateTimeInterface</span>                                                                                                       |     |
| `$end`       | <span class="code">?DateTimeInterface</span>                                                                                                       |     |
| `$index`     | <span class="code">int</span>                                                                                                                      |     |
| `$allDay`    | <span class="code">bool</span>                                                                                                                     |     |
| `$element`   | <span class="code">?[ElementInterface](https://docs.craftcms.com/api/v5/craft-base-elementinterface.html '\\craft\\base\\ElementInterface')</span> |     |
| `$eventDate` | <span class="code">?[EventDate](EventDate.md '\\boundstate\\eventful\\models\\EventDate')</span>                                                   |     |
| **return**   | <span class="code">mixed</span>                                                                                                                    |     |

### getRecurrenceId

Returns when the occurrence was scheduled to start by the event's repeat rule,
which identifies the occurrence (like iCalendar's `RECURRENCE-ID`).

This is currently always the start, but could differ if an occurrence can be rescheduled in future,
so use it rather than the start to identify an occurrence (e.g. in URLs).

```php
public getRecurrenceId(): DateTimeInterface
```

|            |                                             |     |
| ---------- | ------------------------------------------- | --- |
| **return** | <span class="code">DateTimeInterface</span> |     |
