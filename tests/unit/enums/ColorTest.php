<?php

use boundstate\eventful\enums\Color;

it('returns the color at the given index', function (int $index, Color $expected) {
    expect(Color::at($index))->toBe($expected->value);
})->with([
    'first' => [0, Color::PEACOCK],
    'second' => [1, Color::BASIL],
    'last' => [11, Color::CHERRY_BLOSSOM],
]);

it('wraps around once the palette is exhausted', function () {
    expect(Color::at(12))->toBe(Color::PEACOCK->value)
        ->and(Color::at(12 * 3 + 5))->toBe(Color::at(5));
});

it('never assigns deprecated colors', function () {
    $assigned = array_map(fn (int $index) => Color::at($index), range(0, 11));

    expect($assigned)->toHaveCount(12)
        ->each->not->toBeIn([Color::TOMATO->value, Color::BANANA->value, Color::PISTACHIO->value]);
});
