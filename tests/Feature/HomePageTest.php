<?php

use App\School\SchoolStore;

it('shows the home page to anyone, with only made-up stops', function () {
    $stops = ['out' => ['naptan_id' => '490000001X', 'name' => 'Secret Lane', 'heading' => 'To Nowhere']];
    app(SchoolStore::class)->saveSettings(schoolSettings(['class' => 'Hidden Class', 'stops' => $stops, 'periods' => []]));

    $this->get('/')
        ->assertOk()
        ->assertSee("Where's Your Other Shoe", false)
        ->assertSee('The next bus or train, on a screen by the door')
        ->assertSee('Angel Station, Stop F')
        ->assertSee('Diverted at Example Street')
        ->assertSee('From London Kings Cross')
        ->assertSee('Likely from 14:00, take coats')
        ->assertSeeInOrder(['Powered by TfL Open Data and National Rail', 'MET Norway', 'CC BY 4.0'])
        ->assertDontSee('Secret Lane')
        ->assertDontSee('Hidden Class');
});

it('links to the login, or to admin once signed in', function () {
    $this->get('/')->assertSee('Sign in');
    $this->actingAs(makeAdmin())->get('/')->assertSee(route('dashboard'))->assertDontSee('Sign in');
});
