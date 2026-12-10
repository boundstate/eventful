---
title: OccurrenceQuery
---

# Class OccurrenceQuery

Queries the occurrences of the events matched by one or more element queries, in a date range.

Occurrences are sorted by start, and can be paginated (e.g. with `{% paginate %}`).
Filter the events with the element query, since occurrences can't be filtered with `where()`.

```twig
{% set occurrences = craft.entries()
    .section('events')
    .findOccurrences()
    .to('+3 months') %}
```

<small class="block">Extends <span class="code">[BaseObject](https://www.yiiframework.com/doc/api/2.0/yii-base-baseobject '\\yii\\base\\BaseObject')</span>, Implements <span class="code">[QueryInterface](https://www.yiiframework.com/doc/api/2.0/yii-db-queryinterface '\\yii\\db\\QueryInterface')</span></small>

## Properties

### from

Occurrences in progress at or starting after this date are returned (see `$includeInProgress`)

```php
public mixed $from
```

### to

Occurrences starting at or before this date are returned. Required, since events can repeat forever.

```php
public mixed $to
```

### includeInProgress

Whether to include occurrences that started before `from` but are still in progress.

Otherwise, only occurrences starting at or after `from` are returned.

```php
public bool $includeInProgress
```

### field

The handle of the event date field, if the elements have more than one

```php
public ?string $field
```

## Methods

### from

```php
public from(mixed $value): static
```

|            |                                  |     |
| ---------- | -------------------------------- | --- |
| `$value`   | <span class="code">mixed</span>  |     |
| **return** | <span class="code">static</span> |     |

### to

```php
public to(mixed $value): static
```

|            |                                  |     |
| ---------- | -------------------------------- | --- |
| `$value`   | <span class="code">mixed</span>  |     |
| **return** | <span class="code">static</span> |     |

### includeInProgress

```php
public includeInProgress(bool $value = true): static
```

|            |                                  |     |
| ---------- | -------------------------------- | --- |
| `$value`   | <span class="code">bool</span>   |     |
| **return** | <span class="code">static</span> |     |

### field

```php
public field(?string $value): static
```

|            |                                   |     |
| ---------- | --------------------------------- | --- |
| `$value`   | <span class="code">?string</span> |     |
| **return** | <span class="code">static</span>  |     |

### all

```php
public all(mixed $db = null): Occurrence[]
```

|            |                                                                                                                |     |
| ---------- | -------------------------------------------------------------------------------------------------------------- | --- |
| `$db`      | <span class="code">mixed</span>                                                                                |     |
| **return** | <span class="code">[Occurrence](../models/Occurrence.md '\\boundstate\\eventful\\models\\Occurrence')[]</span> |     |

### one

```php
public one(mixed $db = null): ?Occurrence
```

|            |                                                                                                               |     |
| ---------- | ------------------------------------------------------------------------------------------------------------- | --- |
| `$db`      | <span class="code">mixed</span>                                                                               |     |
| **return** | <span class="code">?[Occurrence](../models/Occurrence.md '\\boundstate\\eventful\\models\\Occurrence')</span> |     |

### count

Returns the number of occurrences, ignoring `limit` and `offset`.

```php
public count(mixed $q = '*', mixed $db = null): int
```

|            |                                 |     |
| ---------- | ------------------------------- | --- |
| `$q`       | <span class="code">mixed</span> |     |
| `$db`      | <span class="code">mixed</span> |     |
| **return** | <span class="code">int</span>   |     |

### exists

```php
public exists(mixed $db = null): bool
```

|            |                                 |     |
| ---------- | ------------------------------- | --- |
| `$db`      | <span class="code">mixed</span> |     |
| **return** | <span class="code">bool</span>  |     |

### where

```php
public where(mixed $condition): never
```

|              |                                 |     |
| ------------ | ------------------------------- | --- |
| `$condition` | <span class="code">mixed</span> |     |
| **return**   | <span class="code">never</span> |     |

### andWhere

```php
public andWhere(mixed $condition): never
```

|              |                                 |     |
| ------------ | ------------------------------- | --- |
| `$condition` | <span class="code">mixed</span> |     |
| **return**   | <span class="code">never</span> |     |

### orWhere

```php
public orWhere(mixed $condition): never
```

|              |                                 |     |
| ------------ | ------------------------------- | --- |
| `$condition` | <span class="code">mixed</span> |     |
| **return**   | <span class="code">never</span> |     |

### indexBy

```php
public indexBy(mixed $column): never
```

|            |                                 |     |
| ---------- | ------------------------------- | --- |
| `$column`  | <span class="code">mixed</span> |     |
| **return** | <span class="code">never</span> |     |
