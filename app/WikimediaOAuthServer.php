<?php

declare(strict_types=1);

namespace Ltaidwiki;

use League\OAuth1\Client\Credentials\TokenCredentials;
use League\OAuth1\Client\Server\Server;
use League\OAuth1\Client\Server\User;
use GuzzleHttp\Exception\GuzzleException;

final class WikimediaOAuthServer extends Server
{
    private const BASE_URL = 'https://meta.wikimedia.org/w/index.php?title=Special:OAuth/';

    private string $identifyNonce = '';

    public function urlTemporaryCredentials()
    {
        return self::BASE_URL . 'initiate';
    }

    public function urlAuthorization()
    {
        return self::BASE_URL . 'authorize';
    }

    public function urlTokenCredentials()
    {
        return self::BASE_URL . 'token';
    }

    public function urlUserDetails()
    {
        return self::BASE_URL . 'identify';
    }

    public function userDetails($data, TokenCredentials $tokenCredentials)
    {
        $user = new User();
        $user->uid = $this->userUid($data, $tokenCredentials);
        $user->nickname = $this->userScreenName($data, $tokenCredentials);
        $user->name = $user->nickname;
        $user->extra = is_array($data) ? $data : [];

        return $user;
    }

    public function userUid($data, TokenCredentials $tokenCredentials)
    {
        return (string) ($data['sub'] ?? $data['user_id'] ?? '');
    }

    public function userEmail($data, TokenCredentials $tokenCredentials)
    {
        return null;
    }

    public function userScreenName($data, TokenCredentials $tokenCredentials)
    {
        return (string) ($data['username'] ?? $data['preferred_username'] ?? $data['name'] ?? '');
    }

    protected function baseProtocolParameters()
    {
        $parameters = parent::baseProtocolParameters();
        $this->identifyNonce = (string) $parameters['oauth_nonce'];

        return $parameters;
    }

    protected function fetchUserDetails(TokenCredentials $tokenCredentials, $force = true)
    {
        if ($this->cachedUserDetailsResponse && !$force) {
            return $this->cachedUserDetailsResponse;
        }

        $url = $this->urlUserDetails();
        $client = $this->createHttpClient();

        try {
            $response = $client->get($url, [
                'headers' => $this->getHeaders($tokenCredentials, 'GET', $url),
            ]);
        } catch (GuzzleException $exception) {
            throw new \RuntimeException('Gagal mengambil identitas Wikimedia.');
        }

        $parts = explode('.', trim((string) $response->getBody()));
        if (count($parts) !== 3) {
            throw new \RuntimeException('Respons identitas Wikimedia tidak valid.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = json_decode($this->decodeJwtPart($encodedHeader), true);
        $claims = json_decode($this->decodeJwtPart($encodedPayload), true);

        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256' || !is_array($claims)) {
            throw new \RuntimeException('Respons identitas Wikimedia tidak valid.');
        }

        $signature = $this->decodeJwtPart($encodedSignature);
        $secret = $this->getClientCredentials()->getSecret();
        $expectedSignature = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $secret, true);

        if (!hash_equals($expectedSignature, $signature)) {
            throw new \RuntimeException('Tanda tangan identitas Wikimedia tidak valid.');
        }

        $issuer = $claims['iss'] ?? '';
        $issuerHost = is_string($issuer) ? parse_url($issuer, PHP_URL_HOST) : null;
        $audience = $claims['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];
        $issuedAt = filter_var($claims['iat'] ?? null, FILTER_VALIDATE_INT);
        $expiresAt = filter_var($claims['exp'] ?? null, FILTER_VALIDATE_INT);
        $now = time();
        $validTimes = $issuedAt !== false
            && $expiresAt !== false
            && $issuedAt <= $now + 300
            && $issuedAt >= $now - 600
            && $expiresAt > $now;

        if ($issuerHost !== 'meta.wikimedia.org'
            || !in_array($this->getClientCredentials()->getIdentifier(), $audiences, true)
            || !$validTimes
            || !is_string($claims['nonce'] ?? null)
            || $this->identifyNonce === ''
            || !hash_equals($this->identifyNonce, $claims['nonce'])) {
            throw new \RuntimeException('Identitas Wikimedia gagal melewati pemeriksaan keamanan.');
        }

        if (!isset($claims['sub'], $claims['username']) || trim((string) $claims['username']) === '') {
            throw new \RuntimeException('Wikimedia tidak mengembalikan identitas pengguna yang valid.');
        }

        $this->cachedUserDetailsResponse = $claims;

        return $this->cachedUserDetailsResponse;
    }

    private function decodeJwtPart(string $part): string
    {
        $padding = strlen($part) % 4;
        if ($padding !== 0) {
            $part .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($part, '-_', '+/'), true);
        if ($decoded === false) {
            throw new \RuntimeException('Respons identitas Wikimedia tidak valid.');
        }

        return $decoded;
    }
}