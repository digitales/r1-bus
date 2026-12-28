<?php

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use App\Accounts\InboundAddresses;
use App\Accounts\People;
use App\School\SchoolStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

const FROM_SCHOOL = [['Name' => 'X-Spam-Tests', 'Value' => 'DKIM_SIGNED,DKIM_VALID,DKIM_VALID_AU'], ['Name' => 'Message-ID', 'Value' => '<1@school.test>']];

function postmarkAddress(string $household = Households::FIRST): string
{
    return app(CurrentHousehold::class)->during($household, fn () => app(InboundAddresses::class)->current());
}

function postmark(array $overrides = [], string $password = 's3cret')
{
    $payload = $overrides + [
        'From' => 'The Office <office@school.test>',
        'FromFull' => ['Email' => 'office@school.test', 'Name' => 'The Office'],
        'OriginalRecipient' => postmarkAddress(),
        'Subject' => 'Next week',
        'MessageID' => 'postmark-1',
        'Date' => 'Fri, 2 Oct 2026 15:00:00 +0100',
        'TextBody' => 'Hats on Friday',
        'HtmlBody' => '',
        'Headers' => FROM_SCHOOL,
        'Attachments' => [],
    ];
    // As in a real request, nothing says whose data it is until the address does.
    app(CurrentHousehold::class)->use(null);

    return test()->withBasicAuth('postmark', $password)->postJson('/api/inbound/postmark', $payload);
}

function firstEmails(): array
{
    return app(CurrentHousehold::class)->during(Households::FIRST, fn () => app(SchoolStore::class)->emails());
}

beforeEach(function () {
    config(['school.postmark_secret' => 's3cret', 'school.inbound_address' => 'abc123@inbound.postmarkapp.com', 'services.openrouter.key' => 'or-key']);
    // Failed means the model was asked, and gave no answer in this test.
    Http::fake(['openrouter.ai/*' => Http::response('', 500)]);
    makeAdmin();
    app(SchoolStore::class)->saveSettings(schoolSettings());
});

it('refuses Postmark without the right password, or while none is set', function () {
    postmark(password: 'wrong')->assertUnauthorized();
    config(['school.postmark_secret' => null]);
    postmark(password: '')->assertUnauthorized();

    expect(firstEmails())->toBe([]);
});

it('takes an email in and reads it', function () {
    postmark()->assertOk()->assertJson(['status' => 'failed']);

    Http::assertSent(fn (Request $request) => str_contains($request['messages'][1]['content'], 'Hats on Friday'));
    expect(firstEmails()[0])
        ->from->toBe('office@school.test')
        ->sender_check->toBe('confirmed')
        ->sent_at->toBe(1790949600);

    // Postmark sends it again when it missed the answer.
    postmark(['MessageID' => 'postmark-2'])->assertOk();
    expect(firstEmails())->toHaveCount(1);
});

it('does not read an email whose sender Postmark did not confirm', function (array $headers) {
    postmark(['Headers' => $headers])->assertOk()->assertJson(['status' => 'ignored']);

    Http::assertNothingSent();
})->with([
    'nothing said' => [[]],
    'failed' => [[['Name' => 'X-Spam-Tests', 'Value' => 'DKIM_INVALID'], ['Name' => 'Received-SPF', 'Value' => 'Fail identity=mailfrom; envelope-from="office@school.test"']]],
    'a planted second copy' => [[...FROM_SCHOOL, FROM_SCHOOL[0]]],
    'confirmed for someone else' => [[['Name' => 'Received-SPF', 'Value' => 'Pass identity=mailfrom; envelope-from="x@evil.test"']]],
]);

it('reads what someone in the household forwards, and what their account forwards for them', function () {
    $spf = fn (string $from) => [['Name' => 'Received-SPF', 'Value' => "Pass (authorized) identity=mailfrom; client-ip=192.0.2.1; envelope-from=\"{$from}\"; helo=x"]];

    postmark(['FromFull' => ['Email' => 'ross@example.com'], 'Headers' => $spf('ross@example.com')])->assertJson(['status' => 'failed']);
    postmark(['MessageID' => '2', 'FromFull' => ['Email' => 'office@elsewhere.test'], 'Headers' => $spf('ross@example.com')])->assertJson(['status' => 'failed']);
    postmark(['MessageID' => '3', 'FromFull' => ['Email' => 'ross@example.com'], 'Headers' => []])->assertJson(['status' => 'ignored']);
});

it('puts it in the household it was sent to, or refuses it for good', function () {
    $people = app(People::class);
    $people->accept($people->invite('gran@other.test'), Hash::make('correct-horse-battery'));
    $second = $people->withEmail('gran@other.test')['household'];

    postmark(['OriginalRecipient' => postmarkAddress($second)])->assertOk();
    expect(firstEmails())->toBe([])
        ->and(app(CurrentHousehold::class)->during($second, fn () => app(SchoolStore::class)->emails()))->toHaveCount(1);

    // Postmark stops trying after a 403.
    postmark(['OriginalRecipient' => 'abc123+wrong@inbound.postmarkapp.com', 'ToFull' => [['Email' => 'ross+news@example.com']]])->assertForbidden();
    postmark(['OriginalRecipient' => 'abc123@inbound.postmarkapp.com'])->assertForbidden();

    // Redirected on the way, so only the To line has the household's address.
    postmark(['OriginalRecipient' => 'abc123@inbound.postmarkapp.com', 'ToFull' => [['Email' => 'x@y.test'], ['Email' => postmarkAddress()]]])->assertOk();
    expect(firstEmails())->toHaveCount(1);
});

it('reads HTML when there is no text part', function () {
    postmark(['TextBody' => '', 'HtmlBody' => '<style>p{}</style><p>Bring &pound;1</p><table><tr><td>Mon</td><td>PE</td></tr></table>']);

    expect(firstEmails()[0]['text'])->toBe("Bring £1\nMon | PE |");
});

it('picks out the attachments that may have words in them', function () {
    $file = fn (string $name, string $type, array $more = []) => $more + ['Name' => $name, 'ContentType' => $type, 'Content' => base64_encode('not really'), 'ContentLength' => 10];

    postmark(['Attachments' => [
        $file('news.pdf', 'application/pdf', ['Content' => base64_encode(pdfFile(['Coats on Monday']))]),
        $file('photo.jpg', 'image/jpeg'),
        $file('logo.png', 'image/png', ['ContentID' => 'logo']),
        $file('huge.pdf', 'application/pdf', ['Content' => str_repeat('A', 6_000_000), 'ContentID' => 'x']),
    ]]);

    expect(firstEmails()[0])->text->toBe("Hats on Friday\n\nAttachment: news.pdf\n\nCoats on Monday")->attachments->toBe(2);
});

it('drops automatic replies but not automatic newsletters', function () {
    $header = fn (string $value) => [...FROM_SCHOOL, ['Name' => 'Auto-Submitted', 'Value' => $value]];

    postmark(['Headers' => $header('auto-replied')])->assertOk()->assertJson(['status' => 'auto_reply']);
    postmark(['Subject' => 'Automatic reply: Next week'])->assertJson(['status' => 'auto_reply']);
    expect(firstEmails())->toBe([]);

    postmark(['Headers' => $header('auto-generated')])->assertJson(['status' => 'failed']);
});

it('copes with an email that is missing everything', function () {
    app(CurrentHousehold::class)->use(null);

    $this->withBasicAuth('postmark', 's3cret')->postJson('/api/inbound/postmark', ['Headers' => 'x', 'Attachments' => [1], 'From' => []])->assertOk();
});
