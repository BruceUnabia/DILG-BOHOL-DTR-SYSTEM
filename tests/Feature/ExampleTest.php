<?php

use App\Models\User;

test('home routes guests to login and signed-in users to their dashboard', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('home'))->assertRedirect(route('dashboard'));
});
