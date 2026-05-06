<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $body = trim($_POST['body'] ?? '');

    if ($title === '' || $body === '') {
        $error = 'Title and body are required.';
    } else {
        // Retry on slug collision — extremely unlikely with 2.2B combinations
        // but handled correctly per the UNIQUE constraint on the slug column
        $inserted = false;
        while (!$inserted) {
            try {
                $slug = generate_slug();
                $stmt = db()->prepare('
                    INSERT INTO documents (title, body, created_by, slug)
                    VALUES (?, ?, ?, ?)
                ');
                $stmt->execute([$title, $body, $staff['id'], $slug]);
                $docId = (int) db()->lastInsertId();
                $inserted = true;
            } catch (\PDOException $e) {
                // Only retry on unique constraint violation
                // Any other DB error should bubble up
                if (strpos($e->getMessage(), 'UNIQUE constraint failed') === false) {
                    throw $e;
                }
            }
        }

        audit_log('create', 'document', $docId, [
            'title' => $title,
            'slug' => $slug,
        ]);
        header('Location: /admin.php?created=' . $docId);
        exit;
    }
}

$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    $stmt = db()->prepare('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        WHERE d.title LIKE ?
        ORDER BY d.created_at DESC
    ');
    $stmt->execute(['%' . $q . '%']);
} else {
    $stmt = db()->query('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        ORDER BY d.created_at DESC
    ');
}
$docs = $stmt->fetchAll();

render_header('Admin', $staff);
?>

<h1 class="page-title">Admin</h1>
<p class="page-subtitle">Create documents and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">Document <?= (int) $_GET['created'] ?> created.</div>
<?php endif ?>

<?php if ($error): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">New document</h2>
    <form method="post">
        <div class="form-field">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required>
        </div>
        <div class="form-field">
            <label for="body">Body</label>
            <textarea id="body" name="body" required></textarea>
        </div>
        <button type="submit" class="btn">Create document</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Documents</h2>
    <form method="get" style="margin-bottom: 1rem;">
        <input type="search" name="q" placeholder="Search by title..." value="<?= h($q) ?>">
        <button type="submit" class="btn">Search</button>
        <?php if ($q !== ''): ?>
            <a href="/admin.php">Clear</a>
        <?php endif ?>
    </form>
    <?php if (empty($docs)): ?>
        <p class="empty">
            <?= $q !== '' ? 'No documents match "' . h($q) . '".' : 'No documents yet.' ?>
        </p>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td><code><?= h($d['slug'] ?? '') ?></code></td>
                        <td><?= h($d['title']) ?></td>
                        <td><?= h($d['creator_name']) ?></td>
                        <td><?= h($d['created_at']) ?></td>
                        <td><a href="/share.php?doc=<?= (int) $d['id'] ?>" class="btn-link">Create share →</a></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>

<?php render_footer(); ?>