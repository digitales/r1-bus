<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use App\Accounts\InboundAddresses;
use App\Accounts\People;
use App\Livewire\InboundAddress;
use App\School\SchoolStore;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** A second household, with one person who has signed in. */
function secondHousehold(string $email = 'gran@other.test'): string
{
    $people = app(People::class);
    $people->accept($people->invite($email), Hash::make('correct-horse-battery'));

    return $people->withEmail($email)['household'];
}

function addressOf(string $household): string
{
    return app(CurrentHousehold::class)->during($household, fn () => app(InboundAddresses::class)->current());
}

function emailsOf(string $household): array
{
    return app(CurrentHousehold::class)->during($household, fn () => app(SchoolStore::class)->emails());
}

function sendTo(?string $to, array $overrides = [])
{
    // As in a real request, nothing says whose data it is until the address does.
    app(CurrentHousehold::class)->use(null);

    return test()->withToken('s3cret')->postJson('/api/inbound/school-email', $overrides + [
        'message_id' => '<1@school.test>',
        'to' => $to,
        'from' => 'office@school.test',
        'subject' => 'Next week',
        'text' => 'Hats on Friday',
    ]);
}

beforeEach(function () {
    config(['school.inbound_secret' => 's3cret', 'school.inbound_address' => 'school@site.test', 'services.openrouter.key' => 'or-key']);
    Http::fake(['openrouter.ai/*' => Http::response('', 500)]);
    makeAdmin();
});

it('gives each household its own address and keeps it', function () {
    $second = secondHousehold();
    $address = addressOf(Households::FIRST);

    expect($address)->toMatch('/^school\+[a-z0-9]{20}@site\.test$/')
        ->and(addressOf(Households::FIRST))->toBe($address)
        ->and(addressOf($second))->not->toBe($address);
});

it('puts an email in the household it was sent to and no other', function () {
    $second = secondHousehold();

    sendTo(strtoupper(addressOf($second)))->assertStatus(202);

    expect(emailsOf($second))->toHaveCount(1)
        ->and(emailsOf(Households::FIRST))->toBe([]);

    // The same email can go to both.
    sendTo(addressOf(Households::FIRST))->assertStatus(202);
    expect(emailsOf(Households::FIRST))->toHaveCount(1);
});

it('refuses an address nobody has', function (?string $to) {
    $second = secondHousehold();
    addressOf(Households::FIRST);

    sendTo($to)->assertNotFound()->assertExactJson(['status' => 'unknown_address']);

    expect(emailsOf(Households::FIRST))->toBe([])->and(emailsOf($second))->toBe([]);
})->with(['school+wrong@site.test', 'school+@site.test', 'school+first@site.test', 'school@site.test', null]);

it('takes email without a random part only while there is one household', function (?string $to) {
    sendTo($to)->assertStatus(202);
    sendTo('school+wrong@site.test', ['message_id' => '<2@school.test>'])->assertNotFound();
    expect(emailsOf(Households::FIRST))->toHaveCount(1);

    secondHousehold();
    sendTo($to, ['message_id' => '<3@school.test>'])->assertNotFound();
})->with(['school@site.test', null]);

it('stops an address working once it is replaced or its household is deleted', function () {
    $second = secondHousehold();
    $old = addressOf($second);
    app(CurrentHousehold::class)->during($second, fn () => app(InboundAddresses::class)->replace());
    $new = addressOf($second);

    expect($new)->not->toBe($old);
    sendTo($old)->assertNotFound();
    sendTo($new)->assertStatus(202);

    app(Households::class)->delete($second);
    sendTo($new)->assertNotFound();
    expect(Storage::get('inbound-addresses.json'))->not->toContain($second);
});

it('reads email from people in the household, but not from another one', function () {
    $second = secondHousehold('gran@other.test');
    $sent = ['from' => 'Gran@Other.test', 'verified' => ['from' => true, 'envelope_from' => false]];

    // Failed means the model was asked, and gave no answer in this test.
    sendTo(addressOf($second), $sent)->assertJson(['status' => 'failed']);
    sendTo(addressOf(Households::FIRST), $sent)->assertJson(['status' => 'ignored']);
    sendTo(addressOf($second), ['message_id' => '<2@x.test>', 'verified' => ['from' => false, 'envelope_from' => false]] + $sent)->assertJson(['status' => 'ignored']);
});

it('does not trust someone who has not accepted their invitation', function () {
    app(People::class)->invite('uncle@other.test', Households::FIRST);

    sendTo(addressOf(Households::FIRST), ['from' => 'uncle@other.test', 'verified' => ['from' => true, 'envelope_from' => false]])
        ->assertJson(['status' => 'ignored']);
});

it('limits each household apart', function () {
    $second = secondHousehold();
    config(['school.max_emails_a_minute' => 1]);

    sendTo(addressOf($second))->assertStatus(202);
    sendTo(addressOf($second), ['message_id' => '<2@x.test>'])->assertStatus(429);
    sendTo(addressOf(Households::FIRST))->assertStatus(202);
});

it('shows the address of the household signed in, and replaces it', function () {
    $second = secondHousehold();
    app(CurrentHousehold::class)->use(null);
    $address = addressOf(Households::FIRST);

    $page = Livewire::actingAs(makeAdmin())->test(InboundAddress::class)
        ->assertSee($address)
        ->assertDontSee(addressOf($second))
        ->call('replace')
        ->assertDontSee($address);

    expect($page->html())->toContain(addressOf(Households::FIRST));
});

it('shows no address until the site has one', function () {
    config(['school.inbound_address' => null]);

    Livewire::actingAs(makeAdmin())->test(InboundAddress::class)->assertDontSee('email address');
});
