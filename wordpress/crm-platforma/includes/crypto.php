<?php
/**
 * JMBG: šifrovanje (XChaCha20-Poly1305, libsodium) i otisak za tačno
 * poklapanje (HMAC-SHA256). Ključevi se zadaju u wp-config.php, odvojeno od
 * baze: CRM_JMBG_ENCRYPTION_KEY i CRM_JMBG_INDEX_KEY. Bez njih je unos JMBG-a
 * isključen.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

function key_from(string $constant): ?string
{
    if (!defined($constant)) {
        return null;
    }
    $value = (string) constant($constant);
    if (preg_match('/^[0-9a-fA-F]{64}$/', $value)) {
        return hex2bin($value);
    }
    // Druga nasumična vrednost od najmanje 32 znaka: ključ se izvodi heširanjem.
    return strlen($value) >= 32 ? hash('sha256', "$constant:$value", true) : null;
}

function jmbg_enabled(): bool
{
    return function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
        && key_from('CRM_JMBG_ENCRYPTION_KEY') !== null
        && key_from('CRM_JMBG_INDEX_KEY') !== null;
}

function b64url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function b64url_decode(string $text): string
{
    return (string) base64_decode(strtr($text, '-_', '+/'), true);
}

function encrypt_jmbg(string $jmbg): string
{
    $key = key_from('CRM_JMBG_ENCRYPTION_KEY') ?? throw new \RuntimeException('JMBG ključ nije podešen.');
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($jmbg, 'jmbg-v1', $nonce, $key);
    return 'v1.' . b64url($nonce) . '.' . b64url($cipher);
}

function decrypt_jmbg(string $stored): string
{
    $key = key_from('CRM_JMBG_ENCRYPTION_KEY') ?? throw new \RuntimeException('JMBG ključ nije podešen.');
    $parts = explode('.', $stored);
    if (count($parts) !== 3 || $parts[0] !== 'v1') {
        throw new \RuntimeException('Nepoznat format šifrovanog podatka.');
    }
    $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(b64url_decode($parts[2]), 'jmbg-v1', b64url_decode($parts[1]), $key);
    if ($plain === false) {
        throw new \RuntimeException('JMBG se ne može dešifrovati (pogrešan ključ?).');
    }
    return $plain;
}

function jmbg_hash(string $jmbg): string
{
    $key = key_from('CRM_JMBG_INDEX_KEY') ?? throw new \RuntimeException('JMBG ključ nije podešen.');
    return hash_hmac('sha256', "jmbg:$jmbg", $key);
}

function random_token(): string
{
    return b64url(random_bytes(32));
}

function token_hash(string $token): string
{
    return hash('sha256', $token);
}
