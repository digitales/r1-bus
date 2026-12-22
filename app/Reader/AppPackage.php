<?php

namespace App\Reader;

use RuntimeException;

/**
 * Packs reader/app as the .xtapp file that XTOS Licorice installs, with the
 * site's address and token inside so there is nothing to copy by hand.
 *
 * The format and the device's public key come from the MIT licensed tools in
 * omer-faruq-xteink/touch-licorice-apps and kycube/x4pro-emu; see
 * reader/LICENSE-xtapp. Every reader has the same key, so the encryption is what
 * the firmware expects, not a secret: treat a built file as you would the token.
 */
final readonly class AppPackage
{
    private const DEVICE_PUBLIC_KEY = '04085a8cf979b14b0792abdb3fd97c6a347ff6cd968e33475b73d6daa4fceee7ef'
        .'245b28a54ba0e310f04f227d380be89a38f54bf5516bcb518614291a569799ff';

    private const KEY_ID = '36036010c7bd05af';

    private const HEADER_BYTES = 0x80;

    private const FEATURE_CODE = 0x02;

    public function __construct(
        private string $directory,
        private string $devicePublicKey = self::DEVICE_PUBLIC_KEY,
    ) {}

    public function build(string $url, string $token): string
    {
        $manifest = json_decode($this->read('manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $key = random_bytes(16);
        $iv = random_bytes(16);
        $code = $this->openssl(openssl_encrypt($this->codeSection($url, $token), 'aes-128-ctr', $key, OPENSSL_RAW_DATA, $iv));

        $manifest = json_encode($manifest + $this->wrapKey($key) + [
            'iv_code' => bin2hex($iv),
            'hmac_code' => hash_hmac('sha256', $code, $key),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $body = $this->pad($manifest);
        $codeAt = self::HEADER_BYTES + strlen($body);
        $icon = $this->iconSection();
        $body .= $icon === '' ? $code : $this->pad($code);
        $iconAt = $icon === '' ? 0 : self::HEADER_BYTES + strlen($body);
        $body .= $icon;

        $header = 'XTAP'.pack('vv', 1, self::HEADER_BYTES)
            .pack('VV', self::HEADER_BYTES + strlen($body), self::FEATURE_CODE)
            .pack('VV', self::HEADER_BYTES, strlen($manifest))
            .pack('VV', $codeAt, strlen($code))
            .str_repeat("\0", 16)
            .pack('VV', $iconAt, strlen($icon));

        return str_pad($header, self::HEADER_BYTES, "\0").$body;
    }

    private function codeSection(string $url, string $token): string
    {
        $files = [
            'index.lua' => $this->read('index.lua'),
            'lib/screen.lua' => $this->read('lib/screen.lua'),
            'lib/site.lua' => sprintf("return { url = %s, token = %s }\n", $this->luaString($url), $this->luaString($token)),
            'lockscreen.lua' => $this->read('lockscreen.lua'),
        ];
        $table = '';
        $offset = 0;

        foreach ($files as $name => $contents) {
            $table .= str_pad($name, 96, "\0").pack('VV', $offset, strlen($contents));
            $offset += strlen($contents);
        }

        return 'XTCO'.pack('vvVV', 1, 0, count($files), 16 + strlen($table)).$table.implode('', $files);
    }

    /**
     * The content key, locked so that only the reader's own key opens it:
     * P-256 ECDH, then HKDF-SHA256, then AES key wrap.
     *
     * @return array<string, string>
     */
    private function wrapKey(string $key): array
    {
        $ephemeral = $this->openssl(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']));
        $point = openssl_pkey_get_details($ephemeral)['ec'];
        $shared = $this->openssl(openssl_pkey_derive($this->publicKeyPem(), $ephemeral, 32));
        $wrappingKey = hash_hkdf('sha256', $shared, 16, 'xteink.xtapp.appdek.wrap.v2', 'xteink.xtapp.wrap.'.self::KEY_ID);

        return [
            'dek_wrap_alg' => 'P256-ECDH-HKDF-SHA256-AESKW',
            'dek_wrap_key_id' => self::KEY_ID,
            // OpenSSL drops leading zero bytes from the coordinates.
            'dek_wrap_ephemeral_pub' => '04'.bin2hex(str_pad($point['x'], 32, "\0", STR_PAD_LEFT).str_pad($point['y'], 32, "\0", STR_PAD_LEFT)),
            'wrapped_dek_pack' => bin2hex(self::aesKeyWrap($wrappingKey, $key)),
        ];
    }

    /**
     * RFC 3394, which PHP's OpenSSL functions do not offer.
     */
    public static function aesKeyWrap(string $wrappingKey, string $key): string
    {
        $check = str_repeat("\xA6", 8);
        $blocks = str_split($key, 8);

        for ($round = 0; $round < 6; $round++) {
            foreach ($blocks as $index => $block) {
                $sealed = openssl_encrypt($check.$block, 'aes-128-ecb', $wrappingKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
                $check = substr($sealed, 0, 8) ^ pack('J', count($blocks) * $round + $index + 1);
                $blocks[$index] = substr($sealed, 8);
            }
        }

        return $check.implode('', $blocks);
    }

    private function publicKeyPem(): string
    {
        // The fixed ASN.1 prefix of an uncompressed P-256 public key.
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200'.$this->devicePublicKey);

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /**
     * icon.png as one bit per pixel. The app works without it, so a server
     * without GD just leaves it out.
     */
    private function iconSection(): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return '';
        }

        $image = imagecreatefromstring($this->read('icon.png'));
        imagepalettetotruecolor($image);
        [$width, $height] = [imagesx($image), imagesy($image)];
        $pixels = '';

        for ($y = 0; $y < $height; $y++) {
            $row = array_fill(0, intdiv($width + 7, 8), 0);

            for ($x = 0; $x < $width; $x++) {
                $colour = imagecolorat($image, $x, $y);
                $grey = (($colour >> 16 & 0xFF) * 299 + ($colour >> 8 & 0xFF) * 587 + ($colour & 0xFF) * 114) / 1000;

                if ($grey < 128) {
                    $row[intdiv($x, 8)] |= 0x80 >> ($x % 8);
                }
            }

            $pixels .= pack('C*', ...$row);
        }

        $icon = str_pad("XIC\0".pack('vvCCC', $width, $height, 1, 1, 1), 16, "\0").pack('VV', strlen($pixels), 0).$pixels;
        $entry = str_pad('app_icon_s', 24, "\0").pack('VVvvC', 0, strlen($icon), $width, $height, 1)."\0\0\0";
        $iconAt = 64 + strlen($entry);

        return str_pad('XTAB'.pack('vvVVVV', 1, 0, 1, 64, $iconAt, $iconAt + strlen($icon)), 64, "\0").$entry.$icon;
    }

    private function luaString(string $value): string
    {
        return '"'.preg_replace_callback('/[^A-Za-z0-9 .:\/_~?=&%+-]/', fn (array $match) => sprintf('\\%03d', ord($match[0])), $value).'"';
    }

    private function pad(string $bytes): string
    {
        return $bytes.str_repeat("\0", -strlen($bytes) & 15);
    }

    private function read(string $file): string
    {
        return file_get_contents("{$this->directory}/{$file}") ?: throw new RuntimeException("Cannot read the reader app's {$file}.");
    }

    /**
     * @template T
     *
     * @param  T|false  $result
     * @return T
     */
    private function openssl(mixed $result): mixed
    {
        return $result === false ? throw new RuntimeException('OpenSSL could not pack the reader app: '.openssl_error_string()) : $result;
    }
}
