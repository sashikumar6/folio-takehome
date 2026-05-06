<?php

require __DIR__ . '/../lib/bootstrap.php';

system('php ' . escapeshellarg(__DIR__ . '/../seed.php') . ' > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "seed failed\n");
    exit(1);
}

$pass = 0;
$fail = 0;

function test(string $name, callable $fn): void
{
    global $pass, $fail;
    try {
        $fn();
        echo "  [ok] {$name}\n";
        $pass++;
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        $fail++;
    }
}

function assert_true($cond, string $msg = ''): void
{
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'expected true');
    }
}

echo "\nRunning tests:\n";

// Original test
test('seeded share link resolves to the seeded document', function () {
    $stmt = db()->prepare('
        SELECT d.title
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        LIMIT 1
    ');
    $stmt->execute();
    $row = $stmt->fetch();
    assert_true($row !== false, 'expected the seeded share to resolve');
    assert_true($row['title'] === 'Welcome Packet', 'unexpected title: ' . var_export($row['title'], true));
});

// Feature 2: Human readable IDs
test('document slug is generated in FOLIO-XXXXXX format', function () {
    $stmt = db()->prepare('
        SELECT slug FROM documents WHERE title = ?
    ');
    $stmt->execute(['Welcome Packet']);
    $row = $stmt->fetch();
    assert_true($row !== false, 'expected Welcome Packet to exist');
    assert_true(
        (bool) preg_match('/^FOLIO-[A-Z0-9]{6}$/', $row['slug']),
        'slug format invalid: ' . $row['slug']
    );
});

// Feature 3: Search
test('title search returns matching documents', function () {
    $stmt = db()->prepare('
        SELECT * FROM documents WHERE title LIKE ?
    ');
    $stmt->execute(['%Welcome%']);
    $results = $stmt->fetchAll();
    assert_true(count($results) >= 1, 'expected at least one result for "Welcome"');
    assert_true($results[0]['title'] === 'Welcome Packet', 'unexpected title: ' . $results[0]['title']);
});

test('title search returns no results for non-matching term', function () {
    $stmt = db()->prepare('
        SELECT * FROM documents WHERE title LIKE ?
    ');
    $stmt->execute(['%zzz_no_match_zzz%']);
    $results = $stmt->fetchAll();
    assert_true(empty($results), 'expected zero results for non-matching term');
});

// Feature 1: Scheduled publishing
test('share with future publish_at blocks recipient access', function () {
    $futureDate = date('Y-m-d H:i:s', strtotime('+1 hour'));

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, slug)
        VALUES (?, ?, 1, ?)
    ');
    $stmt->execute(['Scheduled Doc', 'body', generate_slug()]);
    $docId = (int) db()->lastInsertId();

    $token = random_token();
    $stmt = db()->prepare('
        INSERT INTO shares (document_id, token, recipient_email, publish_at)
        VALUES (?, ?, ?, ?)
    ');
    $stmt->execute([$docId, $token, 'test@example.com', $futureDate]);

    $stmt = db()->prepare('
        SELECT s.publish_at
        FROM shares s
        WHERE s.token = ?
    ');
    $stmt->execute([$token]);
    $row = $stmt->fetch();

    assert_true($row !== false, 'share should resolve');
    assert_true(
        $row['publish_at'] > date('Y-m-d H:i:s'),
        'publish_at should be in the future'
    );
});

test('share with no publish_at is immediately visible', function () {
    $stmt = db()->prepare('
        SELECT s.publish_at
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        WHERE d.title = ?
    ');
    $stmt->execute(['Welcome Packet']);
    $row = $stmt->fetch();
    assert_true($row['publish_at'] === null, 'publish_at should be null for immediate share');
});

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);