<?php

declare(strict_types=1);

$statusLabels = ['active' => 'Aktif', 'watch' => 'Dipantau', 'closed' => 'Ditutup'];
$severityLabels = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'];
$roleLabels = ['user' => 'Pengguna', 'admin' => 'Administrator'];

if (!function_exists('h')) {
    function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function formattedDate(?string $date): string
{
    if ($date === null || $date === '') {
        return 'Belum dicatat';
    }

    return date('d M Y', strtotime($date));
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0e1512">
    <title>LTA IDWIKI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/ltaidwiki.svg">
    <link rel="stylesheet" href="/assets/app.css?v=20261128">
    <link rel="stylesheet" href="/assets/dark.css?v=20261128">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/" aria-label="LTA IDWIKI beranda">
        <img class="brand-icon" src="/assets/ltaidwiki.svg" alt="" aria-hidden="true" width="40" height="40">
        <span class="brand-name">LTA IDWIKI</span>
    </a>
    <div class="topbar-right">
        <span class="privacy-note"><span class="privacy-dot"></span>Pusat Data LTA Wikipedia Bahasa Indonesia</span>
        <?php if ($user !== null): ?>
            <details class="profile-menu">
                <summary class="user-chip" aria-label="Menu profil <?= h($user['username']) ?>">
                    <span class="avatar"><?= h(mb_strtoupper(mb_substr($user['username'], 0, 1))) ?></span>
                    <span class="profile-name"><?= h($user['username']) ?></span>
                    <span class="profile-chevron" aria-hidden="true">⌄</span>
                </summary>
                <div class="profile-popover">
                    <?php if (($user['role'] ?? '') === 'admin'): ?>
                        <a class="profile-menu-link" href="/panel-admin/">Panel Admin</a>
                    <?php endif; ?>
                    <form method="post" action="/" class="profile-menu-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button class="profile-menu-logout" type="submit">Keluar Log</button>
                    </form>
                </div>
            </details>
        <?php else: ?>
            <a class="button button-dark button-small" href="/oauth.php?start=1">Masuk Log <span aria-hidden="true">↗</span></a>
        <?php endif; ?>
    </div>
</header>

<main>
    <?php if (isset($errorMessage)): ?>
        <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
    <?php endif; ?>
    <?php if ($flashMessage !== null): ?>
        <div class="notice notice-<?= h($flashMessage['kind'] ?? 'success') ?>" role="status"><?= h($flashMessage['message'] ?? '') ?></div>
    <?php endif; ?>
    <?php if ($user === null): ?>
        <section class="entry-page">
            <div class="entry-heading">
                <p class="eyebrow"><span class="eyebrow-rule"></span>PUSAT DATA LTA · IDWIKI</p>
                <h1>Database Penyalahguna Jangka Panjang <span>Wikipedia</span></h1>
                <p>Dokumentasi kasus Penyalahguna Jangka Panjang, dikelola komunitas dengan catatan perubahan yang dapat ditinjau.</p>
            </div>
            <div class="entry-grid">
                <article class="entry-card entry-login">
                    <div class="entry-card-top"><span class="entry-number">01</span><span class="entry-mark" aria-hidden="true">↗</span></div>
                    <p class="eyebrow">AKUN WIKIMEDIA</p>
                    <h2>Masuk ke arsip</h2>
                    <p>Gunakan akun Wikimedia untuk membuka direktori kasus dan aktivitas pengguna.</p>
                    <a class="button button-dark" href="/oauth.php?start=1">Masuk dengan akun Wikimedia <span aria-hidden="true">↗</span></a>
                </article>
                <article class="entry-card">
                    <div class="entry-card-top"><span class="entry-number">02</span><span class="entry-symbol" aria-hidden="true">⌕</span></div>
                    <p class="eyebrow">DIREKTORI</p>
                    <h2>Cari catatan LTA</h2>
                    <p>Telusuri nama, subjek, dan pola perilaku setelah masuk.</p>
                    <span class="entry-foot">AKSES TERAUTENTIKASI</span>
                </article>
                <article class="entry-card">
                    <div class="entry-card-top"><span class="entry-number">03</span><span class="entry-symbol" aria-hidden="true">↻</span></div>
                    <p class="eyebrow">JEJAK PERUBAHAN</p>
                    <h2>Riwayat terjaga</h2>
                    <p>Setiap pembaruan mencatat pengguna, waktu, dan kolom yang berubah.</p>
                    <span class="entry-foot">AKSES TERBATAS</span>
                </article>
            </div>
            <div class="entry-notice"><strong><big>!</big></strong> <p>Akun Wikimedia yang belum diizinkan tidak dapat masuk. Hubungi administrator situs agar nama pengguna Anda ditambahkan ke daftar akses.</p><span class="entry-notice-label">AKSES TERBATAS</span></div>
        </section>
    <?php else: ?>
        <section class="page-heading">
            <div>
                <p class="eyebrow"><span class="eyebrow-rule"></span>PUSAT DATA LTA · IDWIKI</p>
                <?php if ($page === 'admin'): ?>
                    <h1>Panel <span>Administrator</span></h1>
                    <p class="page-subtitle">Kelola akses dan peran pengguna di database.</p>
                <?php else: ?>
                    <h1>Database Penyalahguna Jangka Panjang <span>Wikipedia</span></h1>
                    <p class="page-subtitle">Dokumentasi kasus Penyalahguna Jangka Panjang, dikelola komunitas dengan catatan perubahan yang dapat ditinjau.</p>
                <?php endif; ?>
            </div>
            <?php if ($page !== 'admin' && ($isUser || $isAdmin)): ?>
                <a class="button button-dark" href="<?= h(route(['page' => 'new'])) ?>"><span aria-hidden="true">＋</span> Catat kasus</a>
            <?php endif; ?>
        </section>
        <?php if ($page === 'admin' && ($user['role'] ?? '') === 'admin'): ?>
            <section class="panel-section user-management">
                <div class="section-heading"><div><p class="eyebrow">DAFTAR AKSES</p><h2>Pengguna yang diizinkan</h2></div><span class="result-count"><?= count($users) ?> akun</span></div>
                <form method="post" action="/" class="authorize-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="authorize-user">
                    <label class="authorize-name">Nama pengguna Wikimedia<input name="username" maxlength="255" required autocomplete="off" placeholder="Contoh: ExampleEditor"></label>
                    <label class="authorize-role">Akses<select name="role"><option value="user">Pengguna</option><option value="admin">Administrator</option></select></label>
                    <button class="button button-dark" type="submit">Tambah akses <span aria-hidden="true">＋</span></button>
                </form>
                <div class="table-wrap"><table><thead><tr><th>Nama pengguna</th><th>Akses</th><th>Ditambahkan</th><th>Login terakhir</th><th>Ubah akses</th><th></th></tr></thead><tbody>
                <?php foreach ($users as $account): ?>
                    <tr>
                        <td class="account-name"><?= h($account['username']) ?></td>
                        <td><span class="role-pill role-<?= h($account['role']) ?>"><?= h($roleLabels[$account['role']] ?? $account['role']) ?></span></td>
                        <td><?= h(formattedDate($account['created_at'])) ?></td>
                        <td><?= h(formattedDate($account['last_login'] ?? null)) ?></td>
                        <?php $isSelf = mb_strtolower($account['username']) === mb_strtolower($user['username']); ?>
                        <td><?php if ($isSelf): ?>Akses Anda tidak dapat diubah di sini.<?php else: ?><form method="post" action="/" class="role-form"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="authorize-user"><input type="hidden" name="username" value="<?= h($account['username']) ?>"><select name="role" aria-label="Akses untuk <?= h($account['username']) ?>"><?php foreach ($roleLabels as $key => $label): ?><option value="<?= h($key) ?>" <?= $account['role'] === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><button class="icon-button" type="submit" aria-label="Simpan akses">↗</button></form><?php endif; ?></td>
                        <td><?php if (!$isSelf): ?><form method="post" action="/" class="role-form" onsubmit="return confirm('Cabut akses <?= h($account['username']) ?>?')"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="remove-authorized-user"><input type="hidden" name="authorized_id" value="<?= (int) $account['authorized_id'] ?>"><button class="icon-button remove-access" type="submit" aria-label="Cabut akses <?= h($account['username']) ?>">×</button></form><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            </section>
        <?php elseif ($page === 'new' || $editingCase !== null): ?>
            <?php if ($isUser || $isAdmin): ?>
                <?php $formCase = $editingCase ?? ['id' => '', 'lta' => '', 'summary' => '', 'pattern' => '', 'status' => 'active', 'severity' => 'medium', 'first_seen' => '', 'ip_addresses' => '']; ?>
                <section class="form-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">DOKUMENTASI</p>
                            <h2><?= $editingCase !== null ? 'Perbarui catatan' : 'Catat kasus baru' ?></h2>
                        </div>
                        <a class="text-link" href="/">← Kembali</a>
                    </div>
                    <form method="post" action="/" class="case-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="save-case"><input type="hidden" name="id" value="<?= h((string) $formCase['id']) ?>">
                        <div class="form-grid">
                            <label>Nama LTA<input name="lta" maxlength="255" required value="<?= h((string) $formCase['lta']) ?>"></label>
                            <label class="full-width">Ringkasan subjek<textarea name="summary" rows="4" required><?= h((string) $formCase['summary']) ?></textarea></label>
                            <label class="full-width">Pola perilaku<textarea name="pattern" rows="4" required><?= h((string) $formCase['pattern']) ?></textarea></label>
                            <label class="full-width">Alamat dan/atau rentang IP<textarea name="ip_addresses" rows="3"><?= h((string) $formCase['ip_addresses']) ?></textarea></label>
                            <label>Status<select name="status"><?php foreach ($statusLabels as $key => $label): ?><option value="<?= h($key) ?>" <?= $formCase['status'] === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label><label>Prioritas<select name="severity"><?php foreach ($severityLabels as $key => $label): ?><option value="<?= h($key) ?>" <?= $formCase['severity'] === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
                            <label class="full-width">Pertama kali tercatat<input type="date" name="first_seen" value="<?= h((string) ($formCase['first_seen'] ?? '')) ?>"></label>
                        </div>
                        <div class="form-caution">
                            <span><strong><big>!</big></strong></span>
                            <p>Gunakan bukti publik yang relevan. Hindari memuat spekulasi atau klaim yang tidak dapat diverifikasi buktinya.</p>
                        </div>
                        <button class="button button-dark" type="submit">Simpan <span aria-hidden="true">↗</span></button>
                    </form>
                </section>
            <?php endif; ?>
            <?php elseif ($selectedCase !== null): ?>
                <section class="detail-section">
                    <a class="text-link" href="/">← Kembali</a>
                    <div class="detail-header">
                        <div>
                            <div class="case-tags">
                                <span class="status-pill status-<?= h($selectedCase['status']) ?>"><?= h($statusLabels[$selectedCase['status']] ?? $selectedCase['status']) ?></span>
                                <span class="priority priority-<?= h($selectedCase['severity']) ?>">Prioritas <?= h($severityLabels[$selectedCase['severity']] ?? $selectedCase['severity']) ?></span>
                            </div>
                            <h2><?= h($selectedCase['lta']) ?></h2>
                            <p class="detail-subject">LTA Tercatat <strong><?= h($selectedCase['lta']) ?></strong></p>
                        </div>
                        <?php if ($isUser || $isAdmin): ?>
                            <a class="button button-outline" href="<?= h(route(['edit' => $selectedCase['id']])) ?>">Ubah catatan ↗</a>
                        <?php endif; ?>
                    </div>
                    <div class="detail-meta">
                        <div>
                            <span>PERTAMA TERLIHAT</span>
                            <strong><?= h(formattedDate($selectedCase['first_seen'])) ?></strong>
                        </div>
                        <div>
                            <span>DIPERBARUI</span>
                            <strong><?= h(formattedDate($selectedCase['updated_at'])) ?></strong>
                        </div>
                        <div>
                            <span>DIPERBARUI OLEH</span>
                            <strong><?= h($selectedCase['updated_by_username']) ?></strong>
                        </div>
                    </div>
                    <div class="detail-columns"><article><p class="eyebrow">RINGKASAN</p><p class="prose"><?= nl2br(h($selectedCase['summary'])) ?></p><p class="eyebrow">POLA PERILAKU</p><p class="prose"><?= nl2br(h($selectedCase['pattern'])) ?></p><p class="eyebrow">ALAMAT DAN RENTANG IP</p><p class="prose"><?= trim((string) $selectedCase['ip_addresses']) !== '' ? nl2br(h($selectedCase['ip_addresses'])) : 'Belum ada data IP.' ?></p></article></div>
                </section>
            <?php else: ?>
                <section class="stats-row">
                    <div class="stat-item">
                        <span class="stat-number"><?= (int) ($stats['total'] ?? 0) ?></span>
                        <span class="stat-label">TOTAL CATATAN</span></div>
                        <div class="stat-item">
                            <span class="stat-number stat-active"><?= (int) ($stats['active'] ?? 0) ?></span>
                            <span class="stat-label">AKTIF</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number stat-watch"><?= (int) ($stats['watch'] ?? 0) ?></span>
                            <span class="stat-label">DIPANTAU</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number stat-closed"><?= (int) ($stats['closed'] ?? 0) ?></span>
                            <span class="stat-label">DITUTUP</span>
                        </div>
                    </div>
                    <div class="stats-note">Maks. 100 hasil terbaru</div>
                </section>
                <div class="dashboard-grid">
                    <section class="panel-section directory-panel">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">DIREKTORI</p>
                                <h2>Temukan catatan LTA</h2>
                            </div>
                            <span class="result-count"><?= count($cases) ?> hasil</span>
                        </div>
                        <form class="filter-bar" method="get" action="/">
                            <label class="search-field">
                                <span aria-hidden="true">⌕</span>
                                <input type="search" name="q" placeholder="Cari nama LTA, ringkasan, atau pola..." value="<?= h($searchValue) ?>" aria-label="Cari catatan LTA">
                            </label>
                            <label class="filter-select">
                                <span>Status</span>
                                <select name="status" aria-label="Filter status">
                                    <option value="">Semua</option>
                                    <?php foreach ($statusLabels as $key => $label): ?>
                                        <option value="<?= h($key) ?>" <?= ($_GET['status'] ?? '') === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button class="button button-dark filter-submit" type="submit">Cari LTA <span aria-hidden="true">↗</span></button>
                        </form>
                        <?php if ($cases === []): ?>
                            <div class="empty-state">
                                <span class="empty-icon">○</span>
                                <h3><?= $searchValue !== '' || !empty($_GET['status']) ? 'Tidak ada catatan yang cocok' : 'Arsip masih kosong' ?></h3>
                                <p><?= $searchValue !== '' || !empty($_GET['status']) ? 'Coba ubah kata pencarian atau filter.' : ($isUser ? 'Tambahkan catatan pertama dengan bukti yang dapat diverifikasi.' : 'Belum ada catatan yang dipublikasikan oleh user.') ?></p>
                                <?php if (($isUser || $isAdmin) && $searchValue === '' && empty($_GET['status'])): ?>
                                    <a class="text-link" href="<?= h(route(['page' => 'new'])) ?>">Catat kasus pertama →</a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="case-list">
                                <?php foreach ($cases as $case): ?>
                                    <a class="case-row" href="<?= h(route(['id' => $case['id']])) ?>"><div class="case-main"><div class="case-tags"><span class="status-pill status-<?= h($case['status']) ?>"><?= h($statusLabels[$case['status']] ?? $case['status']) ?></span><span class="priority priority-<?= h($case['severity']) ?>"><?= h($severityLabels[$case['severity']] ?? $case['severity']) ?></span></div><h3><?= h($case['lta']) ?></h3><p><?= h(mb_strimwidth($case['summary'], 0, 150, '…')) ?></p></div><div class="case-date"><span>PEMBARUAN</span><strong><?= h(formattedDate($case['updated_at'])) ?></strong></div><span class="case-arrow" aria-hidden="true">↗</span></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                    <aside class="activity-panel" aria-labelledby="activity-heading">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">JEJAK PERUBAHAN</p>
                                <h2 id="activity-heading">Aktivitas terbaru</h2>
                            </div>
                            <span class="activity-live"><span></span> TERBARU</span>
                        </div>
                        <?php if ($recentActivity === []): ?>
                            <div class="activity-empty">Belum ada aktivitas. Perubahan catatan akan muncul di sini.</div>
                        <?php else: ?><ol class="activity-list">
                                <?php foreach ($recentActivity as $activity): ?>
                                    <?php $changedFields = json_decode($activity['changed_fields'], true); $changeText = $activity['action'] === 'created' ? 'membuat catatan' : 'mengubah ' . implode(', ', is_array($changedFields) ? $changedFields : []); ?>
                                    <li class="activity-item">
                                        <span class="activity-marker" aria-hidden="true"></span>
                                        <div class="activity-copy">
                                            <a class="activity-case" href="<?= h(route(['id' => $activity['case_id']])) ?>"><?= h($activity['title']) ?></a>
                                            <p><strong><?= h($activity['username']) ?></strong> <?= h($changeText) ?></p>
                                            <time datetime="<?= h(date(DATE_ATOM, strtotime($activity['created_at']))) ?>"><?= h(date('d M Y · H:i', strtotime($activity['created_at']))) ?></time>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    <p class="activity-note">Riwayat mencatat nama pengguna dan kolom yang berubah. Nilai lama tidak disalin ke panel aktivitas.</p>
                </aside>
            </div>
            <p class="form-caution">
                <span><strong><big>i</big></strong></span> Informasi disusun untuk keperluan komunitas. Verifikasi setiap bukti dan jangan memuat informasi yang tidak relevan.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<footer class="site-footer"><a class="footer-brand" href="/">LTA IDWIKI</a><span><strong><big>©</big></strong> Komunitas Wikipedia Bahasa Indonesia <?php echo date("Y"); ?></span><span class="footer-status">Dikelola oleh Satuan Penangkal Vandalisme WBI <strong><big>⚙</big></strong></span></footer>
</body>
</html>