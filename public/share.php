<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$docId = (int) ($_GET['doc'] ?? 0);
$stmt = db()->prepare('SELECT * FROM documents WHERE id = ?');
$stmt->execute([$docId]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    render_header('Not found', $staff);
    ?>
    <div class="banner banner-error">Document not found.</div>
    <p><a href="/admin.php" class="back-link">← back to admin</a></p>
    <?php
    render_footer();
    exit;
}

$error = null;
$created_token = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $publish_at = trim($_POST['publish_at'] ?? '');

    if ($email === '') {
        $error = 'Recipient email is required.';
    } else {
        // Normalise datetime-local format "2026-06-01T09:00" to "2026-06-01 09:00:00"
        $publishAtStored = $publish_at !== ''
            ? str_replace('T', ' ', $publish_at) . ':00'
            : null;

        $token = random_token();

        $stmt = db()->prepare('
            UPDATE documents SET publish_at = ? WHERE id = ?
        ');
        $stmt->execute([$publishAtStored, $doc['id']]);

        // Log scheduling change explicitly on the document
        if ($publishAtStored !== null) {
            audit_log('schedule', 'document', $doc['id'], [
                'publish_at' => $publishAtStored,
            ]);
        }

        $stmt = db()->prepare('
            INSERT INTO shares (document_id, token, recipient_email)
            VALUES (?, ?, ?)
        ');
        $stmt->execute([$doc['id'], $token, $email]);
        $shareId = (int) db()->lastInsertId();

        audit_log('create', 'share', $shareId, [
            'document_id' => $doc['id'],
            'recipient_email' => $email,
            'publish_at' => $publishAtStored,
        ]);

        $created_token = $token;
    }
}

render_header('Share · ' . $doc['title'], $staff);
?>

<a href="/admin.php" class="back-link">← back to admin</a>

<h1 class="page-title">Share "<?= h($doc['title']) ?>"</h1>
<p class="page-subtitle">Generate a one-time link for a recipient.</p>

<?php if ($error): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<?php if ($created_token): ?>
    <div class="banner banner-success">
        Share link ready:
        <code>http://<?= h($_SERVER['HTTP_HOST']) ?>/view.php?token=<?= h($created_token) ?></code>
    </div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">Create share link</h2>
    <form method="post">
        <div class="form-field">
            <label for="email">Recipient email</label>
            <input type="email" id="email" name="email" required>
        </div>
        <div class="form-field">
            <label for="publish_at">
                Publish at
                <span style="font-weight:normal; font-size:0.85rem; color:#666;">
                    (leave blank to publish immediately)
                </span>
            </label>
            <input type="datetime-local" id="publish_at" name="publish_at">
        </div>
        <button type="submit" class="btn">Generate link</button>
    </form>
</section>

<?php render_footer(); ?>