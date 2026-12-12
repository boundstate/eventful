<?php

namespace boundstate\eventful\events;

use boundstate\eventful\models\EventSource;
use yii\base\Event;

/**
 * Event for customizing event sources.
 */
class RegisterEventSourcesEvent extends Event
{
    /**
     * The sources, keyed by source.
     * Add `['heading' => 'My heading']` items between them to group the sources that follow
     * under a heading in the calendar's sidebar, like element index sources.
     *
     * @var array<string|int, EventSource|array{heading: string}>
     */
    public array $sources = [];
}
