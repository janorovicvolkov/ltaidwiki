<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$page = $_GET['page'] ?? 'cases';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $user = currentUser();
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
            $title = trim((string) ($_POST['title'] ?? ''));
            $subject = trim((string) ($_POST['subject'] ?? ''));
            $summary = trim((string) ($_POST['summary'] ?? ''));
            $pattern = trim((string) ($_POST['pattern'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $status = (string) ($_POST['status'] ?? 'active');
            $severity = (string) ($_POST['severity'] ?? 'medium');
            $firstSeen = trim((string) ($_POST['first_seen'] ?? ''));
            $lastSeen = trim((string) ($_POST['last_seen'] ?? ''));
            $evidence = trim((string) ($_POST['evidence_urls'] ?? ''));
            if ($title === '' || $subject === '' || $summary === '' || $pattern === '') {
                throw new InvalidArgumentException('Judul, subjek, ringkasan, dan pola perilaku wajib diisi.');
            }
            if (!in_array($status, ['active', 'watch', 'closed'], true)
                || !in_array($severity, ['low', 'medium', 'high'], true)) {
                throw new InvalidArgumentException('Status atau tingkat prioritas tidak valid.');
            }
            if (mb_strlen($title) > 180 || mb_strlen($subject) > 255) {
                throw new InvalidArgumentException('Judul atau subjek melebihi batas panjang.');
            }
            foreach (preg_split('/\R/', $evidence) ?: [] as $url) {
                if (trim($url) !== '' && filter_var(trim($url), FILTER_VALIDATE_URL) === false) {
                    throw new InvalidArgumentException('Setiap tautan bukti harus berupa URL yang valid.');
                }
            }
            $firstSeen = $firstSeen === '' ? null : $firstSeen;
            $lastSeen = $lastSeen === '' ? null : $lastSeen;
            $values = [
                'title' => $title,
                'subject' => $subject,
                'summary' => $summary,
                'pattern' => $pattern,
                'description' => $description,
                'status' => $status,
                'severity' => $severity,
                'first_seen' => $firstSeen,
                'last_seen' => $lastSeen,
                'evidence_urls' => $evidence,
                'user_id' => $user['id'],
            ];
            $fieldLabels = [
                'title' => 'Judul',
                'subject' => 'Subjek',
                'summary' => 'Ringkasan',
                'pattern' => 'Pola perilaku',
                'description' => 'Informasi tambahan',
                'status' => 'Status',
                'severity' => 'Prioritas',
                'first_seen' => 'Tanggal pertama terlihat',
                'last_seen' => 'Tanggal terakhir terlihat',
                'evidence_urls' => 'Tautan bukti',
            ];
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id === null) {
                    $statement = $pdo->prepare(
                        'INSERT INTO cases (title, subject, summary, pattern, status, severity, first_seen, last_seen, description, evidence_urls, created_by, updated_by) VALUES (:title, :subject, :summary, :pattern, :status, :severity, :first_seen, :last_seen, :description, :evidence_urls, :created_by, :updated_by)'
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
                        'UPDATE cases SET title = :title, subject = :subject, summary = :summary, pattern = :pattern, status = :status, severity = :severity, first_seen = :first_seen, last_seen = :last_seen, description = :description, evidence_urls = :evidence_urls, updated_by = :user_id WHERE id = :id'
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
        if ($action === 'set-role') {
            requireRole($user, ['admin']);
            $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $role = (string) ($_POST['role'] ?? 'pending');
            if (!$targetId || !in_array($role, ['pending', 'user', 'admin'], true)) {
                throw new InvalidArgumentException('Peran pengguna tidak valid.');
            }
            if ($targetId === (int) $user['id'] && $role !== 'admin') {
                throw new InvalidArgumentException('Admin tidak dapat menurunkan perannya sendiri.');
            }
            $pdo = db();
            $pdo->beginTransaction();

            try {
                $lookup = $pdo->prepare('SELECT role, log FROM users WHERE id = :id FOR UPDATE');
                $lookup->execute(['id' => $targetId]);
                $target = $lookup->fetch();

                if (!$target) {
                    throw new InvalidArgumentException('Pengguna tidak ditemukan.');
                }

                $log = json_decode((string) $target['log'], true);
                if (!is_array($log) || !array_is_list($log)) {
                    $log = [];
                }
                if ($target['role'] !== $role) {
                    $log[] = [
                        'event' => 'role_changed',
                        'at' => gmdate(DATE_ATOM),
                        'from' => $target['role'],
                        'to' => $role,
                        'changed_by' => $user['username'],
                    ];
                }

                $statement = $pdo->prepare('UPDATE users SET role = :role, log = :log WHERE id = :id');
                $statement->execute([
                    'role' => $role,
                    'log' => json_encode($log, JSON_THROW_ON_ERROR),
                    'id' => $targetId,
                ]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            flash('Peran pengguna berhasil diperbarui.');
            redirect('/panel-admin/');
        }
        throw new InvalidArgumentException('Aksi tidak dikenali.');
    }
    if ($user === null) {
        $cases = [];
        $stats = ['total' => 0, 'active' => 0, 'watch' => 0, 'closed' => 0];
    } else {
        $search = trim((string) ($_GET['q'] ?? ''));
        $statusFilter = (string) ($_GET['status'] ?? '');
        $where = [];
        $parameters = [];
        if ($search !== '') {
            $where[] = '(title LIKE :search_title OR subject LIKE :search_subject OR summary LIKE :search_summary OR pattern LIKE :search_pattern OR description LIKE :search_description)';
            $term = '%' . $search . '%';
            $parameters += [
                'search_title' => $term,
                'search_subject' => $term,
                'search_summary' => $term,
                'search_pattern' => $term,
                'search_description' => $term,
            ];
        }
        if (in_array($statusFilter, ['active', 'watch', 'closed'], true)) {
            $where[] = 'status = :status';
            $parameters['status'] = $statusFilter;
        }
        $sql = 'SELECT id, title, subject, summary, status, severity, first_seen, last_seen, updated_at FROM cases';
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
            'SELECT activity.id, activity.case_id, activity.action, activity.changed_fields, activity.created_at, cases.title, users.username FROM case_activity AS activity INNER JOIN cases ON cases.id = activity.case_id INNER JOIN users ON users.id = activity.user_id ORDER BY activity.created_at DESC, activity.id DESC LIMIT 8'
        );
        $recentActivity = $activityStatement->fetchAll();
    }
    $selectedCase = null;
    $editingCase = null;
    if ($user !== null && isset($_GET['id'])) {
        $statement = db()->prepare(
            'SELECT cases.*, user.username AS updated_by_username FROM cases INNER JOIN users AS user ON user.id = cases.updated_by WHERE cases.id = :id'
        );
        $statement->execute(['id' => filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)]);
        $selectedCase = $statement->fetch() ?: null;
    }
    if ($user !== null && isset($_GET['edit'])) {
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