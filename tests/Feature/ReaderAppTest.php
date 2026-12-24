<?php

use App\Reader\AppPackage;
use App\School\SchoolStore;

/**
 * Opens a package the way the reader does, with the private half of its key.
 *
 * @return array{manifest: array<string, mixed>, files: array<string, string>, icon: string}
 */
function openPackage(string $package, OpenSSLAsymmetricKey $deviceKey): array
{
    $header = unpack('a4magic/vversion/vheader/Vtotal/Vfeatures/VmanifestAt/VmanifestSize/VcodeAt/VcodeSize/x16/ViconAt/ViconSize', $package);
    expect($header)->toMatchArray(['magic' => 'XTAP', 'version' => 1, 'header' => 128, 'total' => strlen($package), 'features' => 2]);

    $manifest = json_decode(substr($package, $header['manifestAt'], $header['manifestSize']), true);
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200'.$manifest['dek_wrap_ephemeral_pub']);
    $shared = openssl_pkey_derive("-----BEGIN PUBLIC KEY-----\n".base64_encode($der)."\n-----END PUBLIC KEY-----\n", $deviceKey, 32);
    $wrappingKey = hash_hkdf('sha256', $shared, 16, 'xteink.xtapp.appdek.wrap.v2', 'xteink.xtapp.wrap.36036010c7bd05af');

    $wrapped = hex2bin($manifest['wrapped_dek_pack']);
    $check = substr($wrapped, 0, 8);
    $blocks = [substr($wrapped, 8, 8), substr($wrapped, 16, 8)];

    for ($step = 12; $step > 0; $step--) {
        $index = ($step - 1) % 2;
        $opened = openssl_decrypt(($check ^ pack('J', $step)).$blocks[$index], 'aes-128-ecb', $wrappingKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
        [$check, $blocks[$index]] = str_split($opened, 8);
    }

    expect(bin2hex($check))->toBe('a6a6a6a6a6a6a6a6');

    $key = implode('', $blocks);
    $sealed = substr($package, $header['codeAt'], $header['codeSize']);
    expect(hash_hmac('sha256', $sealed, $key))->toBe($manifest['hmac_code']);

    $code = openssl_decrypt($sealed, 'aes-128-ctr', $key, OPENSSL_RAW_DATA, hex2bin($manifest['iv_code']));
    $table = unpack('a4magic/vversion/vzero/Vcount/Vend', $code);
    expect($table['magic'])->toBe('XTCO');
    $files = [];

    for ($at = 16; $at < $table['end']; $at += 104) {
        $entry = unpack('a96name/Voffset/Vsize', $code, $at);
        $files[rtrim($entry['name'], "\0")] = substr($code, $table['end'] + $entry['offset'], $entry['size']);
    }

    expect($files)->toHaveCount($table['count']);

    return ['manifest' => $manifest, 'files' => $files, 'icon' => substr($package, $header['iconAt'], $header['iconSize'])];
}

it('packs the app with the address and token inside', function () {
    $deviceKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $point = array_map(fn (string $value) => str_pad($value, 32, "\0", STR_PAD_LEFT), openssl_pkey_get_details($deviceKey)['ec']);
    $package = new AppPackage(base_path('reader/app'), '04'.bin2hex($point['x'].$point['y']));

    $opened = openPackage($package->build('https://bus.test/api/reader/screen', 'abc"123'), $deviceKey);

    expect(array_keys($opened['files']))->toBe(['index.lua', 'lib/screen.lua', 'lib/site.lua', 'lockscreen.lua'])
        ->and($opened['files']['lockscreen.lua'])->toBe(file_get_contents(base_path('reader/app/lockscreen.lua')))
        ->and($opened['files']['lib/site.lua'])->toBe('return { url = "https://bus.test/api/reader/screen", token = "abc\034123" }'."\n")
        ->and($opened['manifest'])->toMatchArray(json_decode(file_get_contents(base_path('reader/app/manifest.json')), true))
        ->and(substr($opened['icon'], 0, 4))->toBe('XTAB')
        ->and(strlen($opened['icon']))->toBe(64 + 40 + 24 + 96 * 96 / 8);
});

it('wraps keys as RFC 3394 does', function () {
    $wrapped = AppPackage::aesKeyWrap(hex2bin('000102030405060708090A0B0C0D0E0F'), hex2bin('00112233445566778899AABBCCDDEEFF'));

    expect(bin2hex($wrapped))->toBe('1fa68b0a8112b447aef34bd8fb5a7b829d3e862371d2cfe5');
});

it('includes every Lua file of the app', function () {
    $files = collect(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('reader/app'), FilesystemIterator::SKIP_DOTS)))
        ->filter(fn (SplFileInfo $file) => $file->getExtension() === 'lua');

    // AppPackage names its files one by one. A new one has to be added there.
    expect($files)->toHaveCount(3);
});

it('downloads for the signed-in admin only', function () {
    $this->get('/admin/reader/app')->assertRedirect('/login');

    $response = $this->actingAs(makeAdmin())->get('https://localhost/admin/reader/app')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="howsmycommute.xtapp"')
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->getContent())->toStartWith('XTAP')
        ->not->toContain(app(SchoolStore::class)->readerToken());
});

it('will not pack an address that is not https', function () {
    $this->actingAs(makeAdmin())->get('http://localhost/admin/reader/app')->assertForbidden();
});
