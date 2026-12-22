<?php

use KolayBi\ActivityLog\Support\Markdown;

it('escapes every Markdown control character', function () {
    expect(Markdown::escape('\`*_{}[]()<>#+-.!|~'))->toBe('\\\\\`\*\_\{\}\[\]\(\)\<\>\#\+\-\.\!\|\~');
});

it('turns newlines into spaces', function () {
    expect(Markdown::escape("a\nb\r\nc\rd"))->toBe('a b c d');
});

it('leaves plain text alone', function () {
    expect(Markdown::escape('Ayşe Yılmaz 42'))->toBe('Ayşe Yılmaz 42');
});
