<?php

declare(strict_types=1);

namespace Ltaidwiki;

use League\OAuth1\Client\Credentials\TokenCredentials;
use League\OAuth1\Client\Server\Server;
use League\OAuth1\Client\Server\User;

final class WikimediaOAuthServer extends Server
{
    private const BASE_URL = 'https://meta.wikimedia.org/w/index.php?title=Special:OAuth/';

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
        return (string) ($data['username'] ?? '');
    }
}