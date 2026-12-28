<?php

/**
 * Linkmend on a real Teme: it passes Teme's check, turns on and makes its tables.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

it('passes Teme’s check and makes its tables', function (): void {
    $plugin = $this->plugin(dirname(__DIR__, 2));
    expect($plugin->check())->toBe([]);

    $plugin->enable();

    foreach (['items', 'addresses', 'links', 'checks'] as $table) {
        expect(Schema::hasTable("linkmend_{$table}"))->toBeTrue();
    }
});
