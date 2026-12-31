<?php

use boundstate\eventful\Eventful;
use craft\events\RegisterGqlTypesEvent;
use craft\services\Gql;
use yii\base\Event;
use yii\console\Request;

afterEach(fn () => Event::offAll());

it('registers every type, so fragments work when types are loaded lazily', function () {
    Craft::$app->set('request', new class extends Request
    {
        public bool $isCpRequest = false;
    });
    $plugin = (new ReflectionClass(Eventful::class))->newInstanceWithoutConstructor();
    (new ReflectionMethod($plugin, 'attachEventHandlers'))->invoke($plugin);

    $event = new RegisterGqlTypesEvent;
    Event::trigger(Gql::class, Gql::EVENT_REGISTER_GQL_TYPES, $event);

    $types = array_map(
        fn (string $path): string => 'boundstate\\eventful\\gql\\types\\'.basename($path, '.php'),
        glob(dirname(__DIR__, 3).'/src/gql/types/*.php'),
    );
    expect($event->types)->toEqualCanonicalizing($types);
});
