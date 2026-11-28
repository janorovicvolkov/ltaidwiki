<?php

declare(strict_types=1);

use League\OAuth1\Client\Credentials\TemporaryCredentials;
use League\OAuth1\Client\Credentials\TokenCredentials;

require_once dirname(__DIR__) . '/app/functions.php';

try {
    if (isset($_GET['start'])) {
        $server = oauthServer();
        $temporary = $server->getTemporaryCredentials();
        $_SESSION['oauth_temporary'] = serialize($temporary);
        session_write_close();
        redirect($server->getAuthorizationUrl($temporary));
    }

    if (!isset($_GET['callback'])) {
        http_response_code(400);
        exit('Permintaan OAuth tidak valid.');
    }

    $serialized = $_SESSION['oauth_temporary'] ?? null;
    unset($_SESSION['oauth_temporary']);

    if (!is_string($serialized) || !isset($_GET['oauth_token'], $_GET['oauth_verifier'])) {
        throw new RuntimeException('Sesi OAuth tidak valid. Silakan masuk kembali.');
    }

    $temporary = unserialize($serialized, ['allowed_classes' => [TemporaryCredentials::class]]);

    if (!$temporary instanceof TemporaryCredentials) {
        throw new RuntimeException('Sesi OAuth tidak valid. Silakan masuk kembali.');
    }

    $server = oauthServer();
    $token = $server->getTokenCredentials(
        $temporary,
        (string) $_GET['oauth_token'],
        (string) $_GET['oauth_verifier']
    );

    if (!$token instanceof TokenCredentials) {
        throw new RuntimeException('Otentikasi Wikimedia gagal.');
    }

    $identity = $server->getUserDetails($token);
    $wikiId = (string) $identity->uid;
    $username = trim((string) $identity->nickname);

    if ($wikiId === '' || $username === '') {
        throw new RuntimeException('Wikimedia tidak mengembalikan identitas pengguna yang valid.');
    }

    $pdo = db();
    $authorization = $pdo->prepare(
        'SELECT role FROM authorized_users WHERE LOWER(username) = LOWER(:username)'
    );
    $authorization->execute(['username' => $username]);
    $approvedRole = $authorization->fetchColumn();

    if (!in_array($approvedRole, ['user', 'admin'], true)) {
        throw new RuntimeException(
            'Akun Wikimedia ini belum diizinkan. Hubungi administrator situs agar nama pengguna Anda ditambahkan.'
        );
    }

    $pdo->beginTransaction();

    try {
        $existing = $pdo->prepare('SELECT id, log FROM users WHERE wiki_user_id = :wiki_id FOR UPDATE');
        $existing->execute(['wiki_id' => $wikiId]);
        $account = $existing->fetch();
        $loginEvent = [
            'event' => 'login',
            'at' => gmdate(DATE_ATOM),
            'username' => $username,
        ];

        if ($account === false) {
            $insert = $pdo->prepare(
                'INSERT INTO users (wiki_user_id, username, role, log) VALUES (:wiki_id, :username, :role, :log)'
            );
            $insert->execute([
                'wiki_id' => $wikiId,
                'username' => $username,
                'role' => $approvedRole,
                'log' => json_encode([$loginEvent], JSON_THROW_ON_ERROR),
            ]);
            $userId = (int) $pdo->lastInsertId();
        } else {
            $log = json_decode((string) $account['log'], true);
            if (!is_array($log) || !array_is_list($log)) {
                $log = [];
            }
            $log[] = $loginEvent;

            $update = $pdo->prepare(
                'UPDATE users SET username = :username, role = :role, last_login = CURRENT_TIMESTAMP, log = :log WHERE id = :id'
            );
            $update->execute([
                'username' => $username,
                'role' => $approvedRole,
                'log' => json_encode($log, JSON_THROW_ON_ERROR),
                'id' => $account['id'],
            ]);
            $userId = (int) $account['id'];
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $userId;
    flash('Berhasil masuk sebagai ' . $username . '.');
    redirect('/');
} catch (Throwable $exception) {
    flash($exception->getMessage(), 'error');
    redirect('/');
}
