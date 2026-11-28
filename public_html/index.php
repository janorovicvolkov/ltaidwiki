<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/functions.php';
$page = $_GET['page'] ?? 'cases';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $user = currentUser();
    $hasCaseAccess = $user !== null && in_array($user['role'], ['user', 'admin'], true);
    if ($method === 'POST') {
        if ($user === null) {
            http_response_code(401);
            exit('Silakan masuk terlebih dahulu.');
        }
        verifyCsrfToken();
        $action = $_POST['action'] ?? '';
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            redirect('/');
        }
        if ($action === 'save-case') {
            requireRole($user, ['user', 'admin']);
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $lta = trim((string) ($_POST['lta'] ?? ''));
            $summary = trim((string) ($_POST['summary'] ?? ''));
            $pattern = trim((string) ($_POST['pattern'] ?? ''));
            $status = (string) ($_POST['status'] ?? 'active');
            $severity = (string) ($_POST['severity'] ?? 'medium');
            $firstSeen = trim((string) ($_POST['first_seen'] ?? ''));
            $ipAddresses = trim((string) ($_POST['ip_addresses'] ?? ''));
            if ($ipAddresses === '') {
                throw new InvalidArgumentException('Alamat dan/atau rentang IP wajib diisi.');
            }
            if ($lta === '' || $summary === '' || $pattern === '') {
                throw new InvalidArgumentException('Nama LTA, ringkasan, dan pola perilaku wajib diisi.');
            }
            if (!in_array($status, ['active', 'watch', 'closed'], true)
                || !in_array($severity, ['low', 'medium', 'high'], true)) {
                throw new InvalidArgumentException('Status atau tingkat prioritas tidak valid.');
            }
            if (mb_strlen($lta) > 255) {
                throw new InvalidArgumentException('Nama LTA melebihi batas panjang.');
            }
            $firstSeen = $firstSeen === '' ? null : $firstSeen;
            $values = [
                'lta' => $lta,
                'summary' => $summary,
                'pattern' => $pattern,
                'status' => $status,
                'severity' => $severity,
                'first_seen' => $firstSeen,
                'ip_addresses' => $ipAddresses,
                'user_id' => $user['id'],
            ];
            $fieldLabels = [
                'lta' => 'Nama LTA',
                'summary' => 'Ringkasan',
                'pattern' => 'Pola perilaku',
                'status' => 'Status',
                'severity' => 'Prioritas',
                'first_seen' => 'Tanggal pertama terlihat',
                'ip_addresses' => 'Alamat dan/atau rentang IP',
            ];
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id === null) {
                    $statement = $pdo->prepare(
                        'INSERT INTO cases (lta, summary, pattern, status, severity, first_seen, ip_addresses, created_by, updated_by) VALUES (:lta, :summary, :pattern, :status, :severity, :first_seen, :ip_addresses, :created_by, :updated_by)'
                    );
                    $insertValues = $values;
                    unset($insertValues['user_id']);
                    $insertValues['created_by'] = $user['id'];
                    $insertValues['updated_by'] = $user['id'];
                    $statement->execute($insertValues);
                    $caseId = (int) $pdo->lastInsertId();
                    $action = 'created';
                    $changedFields = array_values($fieldLabels);
                } else {
                    $existingStatement = $pdo->prepare('SELECT * FROM cases WHERE id = :id FOR UPDATE');
                    $existingStatement->execute(['id' => $id]);
                    $existing = $existingStatement->fetch();
                    if (!$existing) {
                        throw new InvalidArgumentException('Catatan kasus tidak ditemukan.');
                    }
                    $changedFields = [];
                    foreach ($fieldLabels as $field => $label) {
                        $oldValue = $existing[$field] === null ? null : (string) $existing[$field];
                        $newValue = $values[$field] === null ? null : (string) $values[$field];
                        if ($oldValue !== $newValue) {
                            $changedFields[] = $label;
                        }
                    }
                    $updateValues = $values;
                    $updateValues['id'] = $id;
                    $statement = $pdo->prepare(
                        'UPDATE cases SET lta = :lta, summary = :summary, pattern = :pattern, status = :status, severity = :severity, first_seen = :first_seen, ip_addresses = :ip_addresses, updated_by = :user_id WHERE id = :id'
                    );
                    $statement->execute($updateValues);
                    $caseId = $id;
                    $action = 'updated';
                }
                if ($action === 'created' || $changedFields !== []) {
                    $activityStatement = $pdo->prepare(
                        'INSERT INTO case_activity (case_id, user_id, action, changed_fields) VALUES (:case_id, :user_id, :action, :changed_fields)'
                    );
                    $activityStatement->execute([
                        'case_id' => $caseId,
                        'user_id' => $user['id'],
                        'action' => $action,
                        'changed_fields' => json_encode($changedFields, JSON_THROW_ON_ERROR),
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            flash($id === null ? 'Kasus baru berhasil ditambahkan.' : 'Perubahan kasus berhasil disimpan.');
            redirect('/');
        }
        if ($action === 'authorize-user') {
            requireRole($user, ['admin']);
            $username = trim((string) ($_POST['username'] ?? ''));
            $role = (string) ($_POST['role'] ?? 'user');
            if ($username === '' || mb_strlen($username) > 255 || preg_match('/[\x00-\x1F\x7F]/', $username)) {
                throw new InvalidArgumentException('Nama pengguna Wikimedia tidak valid.');
            }
            if (!in_array($role, ['user', 'admin'], true)) {
                throw new InvalidArgumentException('Peran pengguna tidak valid.');
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $lookup = $pdo->prepare('SELECT id, role FROM authorized_users WHERE LOWER(username) = LOWER(:username) FOR UPDATE');
                $lookup->execute(['username' => $username]);
                $target = $lookup->fetch();
                $isSelf = mb_strtolower($username) === mb_strtolower($user['username']);

                if ($isSelf && $role !== 'admin') {
                    throw new InvalidArgumentException('Admin tidak dapat menurunkan perannya sendiri.');
                }
                if ($target && $target['role'] === 'admin' && $role !== 'admin') {
                    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM authorized_users WHERE role = 'admin'")->fetchColumn();
                    if ($adminCount <= 1) {
                        throw new InvalidArgumentException('Tidak dapat menghapus atau menurunkan satu-satunya admin.');
                    }
                }

                if ($target) {
                    $save = $pdo->prepare('UPDATE authorized_users SET role = :role WHERE id = :id');
                    $save->execute(['role' => $role, 'id' => $target['id']]);
                    $message = 'Hak akses pengguna berhasil diperbarui.';
                } else {
                    $save = $pdo->prepare(
                        'INSERT INTO authorized_users (username, role, added_by) VALUES (:username, :role, :added_by)'
                    );
                    $save->execute(['username' => $username, 'role' => $role, 'added_by' => $user['id']]);
                    $message = 'Pengguna berhasil ditambahkan ke daftar yang diizinkan.';
                }

                $accountLookup = $pdo->prepare('SELECT id, log FROM users WHERE LOWER(username) = LOWER(:username)');
                $accountLookup->execute(['username' => $username]);
                $account = $accountLookup->fetch();
                if ($account) {
                    $log = json_decode((string) $account['log'], true);
                    if (!is_array($log) || !array_is_list($log)) {
                        $log = [];
                    }
                    $log[] = [
                        'event' => $target ? 'role_changed' : 'approved',
                        'at' => gmdate(DATE_ATOM),
                        'to' => $role,
                        'changed_by' => $user['username'],
                    ];
                    $accountUpdate = $pdo->prepare('UPDATE users SET role = :role, log = :log WHERE id = :id');
                    $accountUpdate->execute([
                        'role' => $role,
                        'log' => json_encode($log, JSON_THROW_ON_ERROR),
                        'id' => $account['id'],
                    ]);
                }

                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            flash($message);
            redirect('/panel-admin/');
        }

        if ($action === 'remove-authorized-user') {
            requireRole($user, ['admin']);
            $authorizedId = filter_input(INPUT_POST, 'authorized_id', FILTER_VALIDATE_INT);
            if (!$authorizedId) {
                throw new InvalidArgumentException('Pengguna yang dipilih tidak valid.');
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $lookup = $pdo->prepare('SELECT username, role FROM authorized_users WHERE id = :id FOR UPDATE');
                $lookup->execute(['id' => $authorizedId]);
                $target = $lookup->fetch();
                if (!$target) {
                    throw new InvalidArgumentException('Pengguna yang dipilih tidak ditemukan.');
                }
                if (mb_strtolower($target['username']) === mb_strtolower($user['username'])) {
                    throw new InvalidArgumentException('Admin tidak dapat menghapus dirinya sendiri dari daftar akses.');
                }
                if ($target['role'] === 'admin') {
                    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM authorized_users WHERE role = 'admin'")->fetchColumn();
                    if ($adminCount <= 1) {
                        throw new InvalidArgumentException('Tidak dapat menghapus satu-satunya admin.');
                    }
                }

                $accountLookup = $pdo->prepare('SELECT id, log FROM users WHERE LOWER(username) = LOWER(:username)');
                $accountLookup->execute(['username' => $target['username']]);
                $account = $accountLookup->fetch();
                if ($account) {
                    $log = json_decode((string) $account['log'], true);
                    if (!is_array($log) || !array_is_list($log)) {
                        $log = [];
                    }
                    $log[] = [
                        'event' => 'access_removed',
                        'at' => gmdate(DATE_ATOM),
                        'changed_by' => $user['username'],
                    ];
                    $accountUpdate = $pdo->prepare('UPDATE users SET log = :log WHERE id = :id');
                    $accountUpdate->execute([
                        'log' => json_encode($log, JSON_THROW_ON_ERROR),
                        'id' => $account['id'],
                    ]);
                }

                $delete = $pdo->prepare('DELETE FROM authorized_users WHERE id = :id');
                $delete->execute(['id' => $authorizedId]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            flash('Akses pengguna dicabut. Catatan pengguna tetap tersimpan.');
            redirect('/panel-admin/');
        }
        throw new InvalidArgumentException('Aksi tidak dikenali.');
    }
    if (!$hasCaseAccess) {
        $cases = [];
        $stats = ['total' => 0, 'active' => 0, 'watch' => 0, 'closed' => 0];
    } else {
        $search = trim((string) ($_GET['q'] ?? ''));
        $statusFilter = (string) ($_GET['status'] ?? '');
        $where = [];
        $parameters = [];
        if ($search !== '') {
            $where[] = '(lta LIKE :search_lta OR summary LIKE :search_summary OR pattern LIKE :search_pattern)';
            $term = '%' . $search . '%';
            $parameters += [
                'search_lta' => $term,
                'search_summary' => $term,
                'search_pattern' => $term,
            ];
        }
        if (in_array($statusFilter, ['active', 'watch', 'closed'], true)) {
            $where[] = 'status = :status';
            $parameters['status'] = $statusFilter;
        }
        $sql = 'SELECT id, lta, summary, status, severity, first_seen, updated_at FROM cases';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY updated_at DESC LIMIT 100';
        $statement = db()->prepare($sql);
        $statement->execute($parameters);
        $cases = $statement->fetchAll();
        $statsStatement = db()->query(
            "SELECT COUNT(*) AS total, SUM(status = 'active') AS active, SUM(status = 'watch') AS watch, SUM(status = 'closed') AS closed FROM cases"
        );
        $stats = $statsStatement->fetch() ?: ['total' => 0, 'active' => 0, 'watch' => 0, 'closed' => 0];
        $activityStatement = db()->query(
            'SELECT activity.id, activity.case_id, activity.action, activity.changed_fields, activity.created_at, cases.lta AS title, users.username FROM case_activity AS activity INNER JOIN cases ON cases.id = activity.case_id INNER JOIN users ON users.id = activity.user_id ORDER BY activity.created_at DESC, activity.id DESC LIMIT 8'
        );
        $recentActivity = $activityStatement->fetchAll();
    }
    $selectedCase = null;
    $editingCase = null;
    if ($hasCaseAccess && isset($_GET['id'])) {
        $statement = db()->prepare(
            'SELECT cases.*, user.username AS updated_by_username FROM cases INNER JOIN users AS user ON user.id = cases.updated_by WHERE cases.id = :id'
        );
        $statement->execute(['id' => filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)]);
        $selectedCase = $statement->fetch() ?: null;
    }
    if ($hasCaseAccess && isset($_GET['edit'])) {
        requireRole($user, ['user', 'admin']);
        $statement = db()->prepare('SELECT * FROM cases WHERE id = :id');
        $statement->execute(['id' => filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT)]);
        $editingCase = $statement->fetch() ?: null;
    }
    $isUser = $user !== null && in_array($user['role'], ['user', 'admin'], true);
    $isAdmin = $user !== null && $user['role'] === 'admin';
    $recentActivity = $recentActivity ?? [];
    $flashMessage = takeFlash();
    $searchValue = (string) ($_GET['q'] ?? '');
} catch (Throwable $exception) {
    http_response_code($exception instanceof InvalidArgumentException ? 422 : 500);
    $errorMessage = $exception->getMessage();
    $user = isset($user) ? $user : null;
    $cases = $cases ?? [];
    $stats = $stats ?? ['total' => 0, 'active' => 0, 'watch' => 0, 'closed' => 0];
    $selectedCase = $selectedCase ?? null;
    $editingCase = $editingCase ?? null;
    $recentActivity = $recentActivity ?? [];
    $isUser = $isUser ?? false;
    $isAdmin = $isAdmin ?? false;
    $flashMessage = $flashMessage ?? null;
    $searchValue = $searchValue ?? '';
}

require dirname(__DIR__) . '/views/layout.php';