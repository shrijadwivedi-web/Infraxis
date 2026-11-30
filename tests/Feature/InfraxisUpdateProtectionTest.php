<?php

use App\Actions\Server\UpdateCoolify;
use App\Livewire\Upgrade;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

it('does not run upstream updates unless explicitly enabled', function () {
    config(['infraxis.allow_upstream_updates' => false]);
    Process::fake();

    (new UpdateCoolify)->handle();

    Process::assertNothingRan();
});

it('shows that Infraxis releases are independently maintained', function () {
    config(['infraxis.allow_upstream_updates' => false]);

    Livewire::test(Upgrade::class, ['fullButton' => true])
        ->assertSet('upstreamUpdatesDisabled', true)
        ->assertSet('isUpgradeAvailable', false)
        ->assertSee('Infraxis releases are independently maintained');
});
