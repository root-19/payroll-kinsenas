<?php

namespace Tests\Feature\TimeClock;

use OpenSSLAsymmetricKey;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * Stands in for a phone: makes a real key pair and real signatures, so that
 * the server's own checks run in the tests.
 */
final class SoftPhone
{
    public readonly string $id;

    public bool $checksFingerprint = true;

    public string $origin = 'http://localhost';

    private OpenSSLAsymmetricKey $key;

    private string $userHandle = '';

    private int $counter = 0;

    public function __construct(?string $id = null)
    {
        $this->id = $id ?? random_bytes(32);
        $settings = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];

        // PHP on Windows does not always find this file by itself.
        foreach ([getenv('OPENSSL_CONF'), dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $file) {
            if (is_string($file) && is_file($file)) {
                $settings['config'] = $file;

                break;
            }
        }

        $key = openssl_pkey_new($settings);
        assert($key instanceof OpenSSLAsymmetricKey, (string) openssl_error_string());
        $this->key = $key;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function register(array $options): array
    {
        $this->userHandle = $options['user']['id'];
        $point = openssl_pkey_get_details($this->key)['ec'];
        $cose = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20".str_pad($point['x'], 32, "\0", STR_PAD_LEFT)
            ."\x22\x58\x20".str_pad($point['y'], 32, "\0", STR_PAD_LEFT);
        $data = $this->authenticatorData(0x40).str_repeat("\0", 16).pack('n', strlen($this->id)).$this->id.$cose;
        $attestation = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x59".pack('n', strlen($data)).$data;

        return $this->credential([
            'clientDataJSON' => self::encode($this->clientData('webauthn.create', $options['challenge'])),
            'attestationObject' => self::encode($attestation),
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function sign(array $options): array
    {
        $this->counter++;
        $client = $this->clientData('webauthn.get', $options['challenge']);
        $data = $this->authenticatorData();
        openssl_sign($data.hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->credential([
            'clientDataJSON' => self::encode($client),
            'authenticatorData' => self::encode($data),
            'signature' => self::encode($signature),
            'userHandle' => $this->userHandle,
        ]);
    }

    /**
     * Another phone that claims to be this one, but has its own key.
     */
    public function forgery(): self
    {
        $forgery = new self($this->id);
        $forgery->userHandle = $this->userHandle;
        $forgery->counter = $this->counter + 1;

        return $forgery;
    }

    private function authenticatorData(int $flags = 0): string
    {
        return hash('sha256', 'localhost', true).chr(0x01 | ($this->checksFingerprint ? 0x04 : 0) | $flags).pack('N', $this->counter);
    }

    private function clientData(string $type, string $challenge): string
    {
        return (string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, string>  $response
     * @return array<string, mixed>
     */
    private function credential(array $response): array
    {
        return ['id' => self::encode($this->id), 'rawId' => self::encode($this->id), 'type' => 'public-key', 'response' => $response];
    }

    private static function encode(string $bytes): string
    {
        return Base64UrlSafe::encodeUnpadded($bytes);
    }
}
