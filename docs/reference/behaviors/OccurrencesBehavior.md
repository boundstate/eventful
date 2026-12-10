---
title: OccurrencesBehavior
---

# Class OccurrencesBehavior

Adds a `findOccurrences()` method to element queries.

<small class="block">Extends <span class="code">[Behavior](https://www.yiiframework.com/doc/api/2.0/yii-base-behavior '\\yii\\base\\Behavior')</span></small>

## Methods

### findOccurrences

Returns a query for the occurrences of the matched events.

```php
public findOccurrences(array{from?: mixed, to?: mixed, includeInProgress?: bool, field?: string} $config = []): OccurrenceQuery
```

|            |                                                                                                                     |     |
| ---------- | ------------------------------------------------------------------------------------------------------------------- | --- |
| `$config`  | <span class="code">array{from?: mixed, to?: mixed, includeInProgress?: bool, field?: string}</span>                 |     |
| **return** | <span class="code">[OccurrenceQuery](../db/OccurrenceQuery.md '\\boundstate\\eventful\\db\\OccurrenceQuery')</span> |     |
