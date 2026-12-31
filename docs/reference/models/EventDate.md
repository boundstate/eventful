---
title: EventDate
---

# Class EventDate

The value of an Event Date field: when an event starts and ends, and how it repeats.

An event that repeats has a Recurr rule built from the repeat attributes (`freq`, `interval`, `byDay`, etc.),
which generates its occurrences, along with any inclusion dates (`inDates`) and minus any exclusion dates (`exDates`).
Dates are in the event's timezone, or the system timezone for all day events.

The rule, occurrences, first start, last end, etc. are cached when they're first read,
and modifying the attributes afterwards doesn't update them. Only modify a value before
reading any of them (like `DefaultController::actionDelete()` does), or create a new one.

<small class="block">Extends <span class="code">[Model](https://docs.craftcms.com/api/v5/craft-base-model.html '\\craft\\base\\Model')</span></small>

## Constants

### FREQ_DAILY

### FREQ_WEEKLY

### FREQ_MONTHLY

### FREQ_YEARLY

### ENDS_COUNT

### ENDS_UNTIL

### DEFAULT_DURATION

Default event duration in minutes, when no end is given (matches the input JS)

## Properties

### allowNeverEnding

```php
public bool $allowNeverEnding
```

### start

```php
public ?DateTime $start
```

### end

```php
public ?DateTime $end
```

### timezone

```php
public ?string $timezone
```

### allDay

```php
public bool $allDay
```

### repeat

```php
public bool $repeat
```

### interval

```php
public ?int $interval
```

### freq

```php
public ?string $freq
```

### byDay

```php
public array $byDay
```

### byMonthDay

```php
public array $byMonthDay
```

### ends

```php
public ?string $ends
```

### count

```php
public ?int $count
```

### until

```php
public ?DateTime $until
```

### inDates

```php
public array $inDates
```

### exDates

```php
public array $exDates
```

## Methods

### __construct

```php
public __construct(mixed $config = []): mixed
```

|            |                                 |     |
| ---------- | ------------------------------- | --- |
| `$config`  | <span class="code">mixed</span> |     |
| **return** | <span class="code">mixed</span> |     |

### repeatsForCount

```php
public repeatsForCount(): bool
```

|            |                                |     |
| ---------- | ------------------------------ | --- |
| **return** | <span class="code">bool</span> |     |

### repeatsUntil

```php
public repeatsUntil(): bool
```

|            |                                |     |
| ---------- | ------------------------------ | --- |
| **return** | <span class="code">bool</span> |     |

### repeatsWeekly

```php
public repeatsWeekly(): bool
```

|            |                                |     |
| ---------- | ------------------------------ | --- |
| **return** | <span class="code">bool</span> |     |

### repeatsMonthly

```php
public repeatsMonthly(): bool
```

|            |                                |     |
| ---------- | ------------------------------ | --- |
| **return** | <span class="code">bool</span> |     |

### getRule

```php
public getRule(): ?Rule
```

|            |                                                                                                                        |     |
| ---------- | ---------------------------------------------------------------------------------------------------------------------- | --- |
| **return** | <span class="code">?[Rule](https://github.com/simshaun/recurr/blob/v5.0.3/src/Recurr/Rule.php '\\Recurr\\Rule')</span> |     |

### rules

```php
public rules(): array
```

|            |                                 |     |
| ---------- | ------------------------------- | --- |
| **return** | <span class="code">array</span> |     |

### validateUntil

```php
public validateUntil(): void
```

### validateEndDate

```php
public validateEndDate(): void
```

### getRepeatDescription

```php
public getRepeatDescription(): ?string
```

|            |                                   |     |
| ---------- | --------------------------------- | --- |
| **return** | <span class="code">?string</span> |     |

### getOccurrences

Returns the occurrences that pass the constraint, if any, up to 732 of them (`ArrayTransformer::DEFAULT_LIMIT`),
or all of them with a constraint that ends (a `BetweenConstraint` or `BeforeConstraint`).

Use [`getOccurrencesInRange()`](#getoccurrencesinrange) to get later occurrences.

```php
public getOccurrences(?ConstraintInterface $constraint = null): \Recurr\RecurrenceCollection<array-key,Occurrence>
```

|               |                                                                                                                                                                                              |     |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --- |
| `$constraint` | <span class="code">?[ConstraintInterface](https://github.com/simshaun/recurr/blob/v5.0.3/src/Recurr/Transformer/ConstraintInterface.php '\\Recurr\\Transformer\\ConstraintInterface')</span> |     |
| **return**    | <span class="code">\Recurr\RecurrenceCollection&lt;array-key,[Occurrence](Occurrence.md '\\boundstate\\eventful\\models\\Occurrence')&gt;</span>                                             |     |

### getNextOccurrence

```php
public getNextOccurrence(bool $includeInProgress = false): ?Occurrence
```

|                      |                                                                                                     |     |
| -------------------- | --------------------------------------------------------------------------------------------------- | --- |
| `$includeInProgress` | <span class="code">bool</span>                                                                      |     |
| **return**           | <span class="code">?[Occurrence](Occurrence.md '\\boundstate\\eventful\\models\\Occurrence')</span> |     |

### getOccurrencesInRange

Returns the occurrences that start in the range (inclusive), or with `$includeInProgress`,
also those that started before the range and end after its start.

The range can be left open (`$end` null), but then an event that repeats forever needs a `$limit`.

```php
public getOccurrencesInRange(DateTimeInterface $start, ?DateTimeInterface $end, bool $includeInProgress = false, ?int $limit = null): \Recurr\RecurrenceCollection<array-key,Occurrence>
```

|                      |                                                                                                                                                  |                                                         |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------- |
| `$start`             | <span class="code">DateTimeInterface</span>                                                                                                      |                                                         |
| `$end`               | <span class="code">?DateTimeInterface</span>                                                                                                     |                                                         |
| `$includeInProgress` | <span class="code">bool</span>                                                                                                                   |                                                         |
| `$limit`             | <span class="code">?int</span>                                                                                                                   | the most occurrences to return, or null for all of them |
| **return**           | <span class="code">\Recurr\RecurrenceCollection&lt;array-key,[Occurrence](Occurrence.md '\\boundstate\\eventful\\models\\Occurrence')&gt;</span> |                                                         |

### getFirstOccurrenceInRange

Returns the first occurrence that `getOccurrencesInRange()` would return,
without generating the others, so the range can be left open (`$end` null).

```php
public getFirstOccurrenceInRange(DateTimeInterface $start, ?DateTimeInterface $end = null, bool $includeInProgress = false): ?Occurrence
```

|                      |                                                                                                     |     |
| -------------------- | --------------------------------------------------------------------------------------------------- | --- |
| `$start`             | <span class="code">DateTimeInterface</span>                                                         |     |
| `$end`               | <span class="code">?DateTimeInterface</span>                                                        |     |
| `$includeInProgress` | <span class="code">bool</span>                                                                      |     |
| **return**           | <span class="code">?[Occurrence](Occurrence.md '\\boundstate\\eventful\\models\\Occurrence')</span> |     |

### getFirstStartDate

```php
public getFirstStartDate(): ?DateTime
```

|            |                                     |     |
| ---------- | ----------------------------------- | --- |
| **return** | <span class="code">?DateTime</span> |     |

### getLastEndDate

```php
public getLastEndDate(): ?DateTime
```

|            |                                     |     |
| ---------- | ----------------------------------- | --- |
| **return** | <span class="code">?DateTime</span> |     |

### isPast

```php
public isPast(): bool
```

|            |                                |     |
| ---------- | ------------------------------ | --- |
| **return** | <span class="code">bool</span> |     |
