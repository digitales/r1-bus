<?php

use App\School\SchoolStore;

it('shows the home page to anyone, with only made-up stops', function () {
    $stops = ['out' => ['naptan_id' => '490000001X', 'name' => 'Secret Lane', 'heading' => 'To Nowhere']];
    app(SchoolStore::class)->saveSettings(schoolSettings(['class' => 'Hidden Class', 'stops' => $stops, 'periods' => []]));

    $this->get('/')
        ->assertOk()
        ->assertSee('The next bus, on a screen by the door')
        ->assertSee('Angel Station, Stop F')
        ->assertDontSee('Secret Lane')
        ->assertDontSee('Hidden Class');
});

it('links to the login, or to admin once signed in', function () {
    $this->get('/')->assertSee('Sign in');
    $this->actingAs(makeAdmin())->get('/')->assertSee(route('admin'))->assertDontSee('Sign in');
});
