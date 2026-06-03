<?php

use App\Support\CurrentProvider;

test('CurrentProvider toggles between tenant and super-admin context', function () {
    $current = new CurrentProvider;

    expect($current->id())->toBeNull()
        ->and($current->isSuperAdmin())->toBeTrue()
        ->and($current->isResolved())->toBeFalse();

    $current->set(42);

    expect($current->id())->toBe(42)
        ->and($current->isSuperAdmin())->toBeFalse()
        ->and($current->isResolved())->toBeTrue();

    $current->set(null);

    expect($current->id())->toBeNull()
        ->and($current->isSuperAdmin())->toBeTrue();
});
