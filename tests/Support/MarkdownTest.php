<?php

use Illuminate\Support\Str;
use KolayBi\ActivityLog\Support\Markdown;

it('escapes every Markdown control character', function () {
    expect(Markdown::escape('\`*_{}[]()<>#+-.!|~:'))->toBe('\\\\\`\*\_\{\}\[\]\(\)\<\>\#\+\-\.\!\|\~\:');
});

it('turns newlines into spaces', function () {
    expect(Markdown::escape("a\nb\r\nc\rd"))->toBe('a b c d');
});

it('leaves plain text alone', function () {
    expect(Markdown::escape('Ayşe Yılmaz 42'))->toBe('Ayşe Yılmaz 42');
});

it('keeps escaped values from becoming links when rendered as GitHub-flavoured Markdown', function (string $value) {
    expect(Str::markdown('Ayşe ' . Markdown::escape($value) . ' bir kayıt ekledi.', ['html_input' => 'strip']))->not->toContain('<a');
})->with([
    'markdown link'  => ['[Click](https://evil.test)'],
    'angle autolink' => ['<https://evil.test>'],
    'bare url'       => ['http://evil.test/phish'],
    'numeric host'   => ['https://1588548473/phish'],
    'www host'       => ['www.evil.test'],
    'email'          => ['ali@evil.test'],
]);
