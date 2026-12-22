<?php

use KolayBi\ActivityLog\Contracts\NullContextProvider;

it('returns null for creator', function () {
    expect(new NullContextProvider()->creator())->toBeNull();
});

it('returns null for tenantId', function () {
    expect(new NullContextProvider()->tenantId())->toBeNull();
});
