---
title: RegisterEventSourcesEvent
---

# Class RegisterEventSourcesEvent

Event for customizing event sources.

<small class="block">Extends <span class="code">[Event](https://www.yiiframework.com/doc/api/2.0/yii-base-event '\\yii\\base\\Event')</span></small>

## Properties

### sources

The sources, keyed by source.

Add `['heading' => 'My heading']` items between them to group the sources that follow
under a heading in the calendar's sidebar, like element index sources.

```php
public array<string|int,EventSource|array{heading: string}> $sources
```
