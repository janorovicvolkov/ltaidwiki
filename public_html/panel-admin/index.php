<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/functions.php';

$page = 'admin';
$user = currentUser();
$isAdmin = $user !== null && $user['role'] === 'admin';
$isUser = $user !== null && in_array($user['role'], ['user', 'admin'], true);
$cases = [];
$stats = ['total' => 0, 'active' => 0, 'watch' => 0, 'closed' => 0];
$selectedCase = null;
$editingCase = null;
$recentActivity = [];
$searchValue = '';
$errorMessage = null;
$flashMessage = takeFlash();

try {
	if ($user === null) {
		http_response_code(401);
		throw new RuntimeException('Silakan masuk dengan akun administrator.');
	}

	requireRole($user, ['admin']);
	$users = db()->query(
		' SELECT authorized_users.id AS authorized_id, authorized_users.username, authorized_users.role, authorized_users.created_at, users.id AS user_id, users.last_login FROM authorized_users LEFT JOIN users ON LOWER(users.username) = LOWER(authorized_users.username) ORDER BY authorized_users.role, authorized_users.username'
	)->fetchAll();
} catch (Throwable $exception) {
	if (http_response_code() < 400) {
		http_response_code(403);
	}
	$errorMessage = $exception->getMessage();
	$users = [];
}

require dirname(__DIR__, 2) . '/views/layout.php';
