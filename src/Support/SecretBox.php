<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

use ErnestDefoe\Lookout\LookoutConfig;

/**
 * Encrypts alert-channel URLs (Discord/webhook URLs are secrets: whoever has one can post).
 * Sodium secretbox with the key in config.php lookout.channel_key (base64, 32 bytes); the
 * checker holds the same key to send. Without a key (tests) a per-process test key is used.
 */
class SecretBox
{
    private ?string $testKey = null;

    public function __construct(private readonly LookoutConfig $config)
    {
    }

    public function seal(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key()));
    }

    public function open(string $sealed): ?string
    {
        $raw = base64_decode($sealed, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $out = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key());

        return $out === false ? null : $out;
    }

    private function key(): string
    {
        $key = $this->config->channelKey();
        $k = $key !== null ? base64_decode($key, true) : false;
        if (is_string($k) && strlen($k) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            return $k;
        }
        if ($this->config->separate()) {
            throw new \RuntimeException('Lookout: channel_key is missing from its config');
        }

        return $this->testKey ??= random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
