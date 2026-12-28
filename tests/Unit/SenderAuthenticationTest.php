<?php

use App\Postmark\SenderAuthentication;

/**
 * @param  array<string, string>  ...$headers
 * @return list<array{Name: string, Value: string}>
 */
function postmarkHeaders(array ...$headers): array
{
    return array_map(fn (array $header) => ['Name' => $header[0], 'Value' => $header[1]], $headers);
}

it('passes a DKIM signature aligned with the From domain', function () {
    $headers = postmarkHeaders(['X-Spam-Tests', 'DKIM_SIGNED,DKIM_VALID,DKIM_VALID_AU,SPF_PASS']);

    expect(SenderAuthentication::passes($headers, 'ada@acme.example'))->toBeTrue();
});

it('passes SPF when the envelope sender is the From domain or a subdomain of it', function (string $envelope) {
    $headers = postmarkHeaders(['Received-SPF', "Pass (sender SPF authorized) identity=mailfrom; client-ip=192.0.2.1; envelope-from=\"{$envelope}\"; helo=mx.acme.example;"]);

    expect(SenderAuthentication::passes($headers, 'ada@acme.example'))->toBeTrue();
})->with(['bounce@acme.example', 'bounce@mail.acme.example']);

it('fails SPF from an unrelated envelope sender', function () {
    $headers = postmarkHeaders(['Received-SPF', 'Pass (sender SPF authorized) identity=mailfrom; envelope-from="x@evil.example";']);

    expect(SenderAuthentication::passes($headers, 'ada@acme.example'))->toBeFalse();
});

it('fails a DKIM signature from another domain only', function () {
    $headers = postmarkHeaders(['X-Spam-Tests', 'DKIM_SIGNED,DKIM_VALID,SPF_FAIL']);

    expect(SenderAuthentication::passes($headers, 'ada@acme.example'))->toBeFalse();
});

it('fails with no authentication headers', function () {
    expect(SenderAuthentication::passes([], 'ada@acme.example'))->toBeFalse();
});

it('does not trust a sender-added copy below Postmark’s own header', function () {
    $headers = postmarkHeaders(
        ['X-Spam-Tests', 'DKIM_SIGNED,SPF_SOFTFAIL'],
        ['Received-SPF', 'Softfail (domain does not designate) envelope-from="ada@acme.example";'],
        ['X-Spam-Tests', 'DKIM_VALID_AU'],
        ['Received-SPF', 'Pass envelope-from="ada@acme.example";'],
    );

    expect(SenderAuthentication::passes($headers, 'ada@acme.example'))->toBeFalse();
});

it('ignores envelope-from text planted in the HELO name', function () {
    $headers = postmarkHeaders(['Received-SPF', 'Pass (sender SPF authorized) identity=mailfrom; client-ip=192.0.2.9; helo=x.envelope-from=hr@target.example; envelope-from="bounce@evil.example"; receiver=postmark']);

    expect(SenderAuthentication::passes($headers, 'hr@target.example'))->toBeFalse();
});

it('fails an SPF pass for an identity other than mailfrom', function () {
    $headers = postmarkHeaders(['Received-SPF', 'Pass (sender SPF authorized) identity=helo; envelope-from="hr@target.example";']);

    expect(SenderAuthentication::passes($headers, 'hr@target.example'))->toBeFalse();
});

it('distrusts a header that appears more than once', function (string $name, string $value) {
    $headers = postmarkHeaders([$name, $value], [$name, $value]);

    expect(SenderAuthentication::passes($headers, 'hr@target.example'))->toBeFalse();
})->with([
    'X-Spam-Tests' => ['X-Spam-Tests', 'DKIM_VALID_AU'],
    'Received-SPF' => ['Received-SPF', 'Pass identity=mailfrom; envelope-from="hr@target.example";'],
]);

it('does not split a quoted envelope sender on its semicolon', function (string $envelope) {
    $headers = postmarkHeaders(['Received-SPF', "Pass (sender SPF authorized) identity=mailfrom; envelope-from={$envelope}; receiver=postmark"]);

    expect(SenderAuthentication::passes($headers, 'hr@target.example'))->toBeFalse();
})->with([
    'quoted local part' => ['"\\"hr@target.example;x\\"@evil.example"'],
    'unquoted with a quoted local part' => ['"hr@target.example;x"@evil.example'],
    'unbalanced quote' => ['"hr@target.example;x@evil.example'],
]);
