<?php
// ============================================================
//  ONE-TIME INSTALLER
//  Open this file once in the browser:  http://localhost/.../install.php
//  It creates the database + tables and the default admin account.
//  Delete this file (or leave it - it refuses to run twice).
// ============================================================
$config = require __DIR__ . '/api/config.php';
$seed = require __DIR__ . '/api/seed.php';

$lockFile = __DIR__ . '/uploads/.installed';
$done = false;
$error = '';
$adminUser = $seed['admin']['username'];
$adminPass = $seed['admin']['password'];

if (file_exists($lockFile)) {
    $done = true;
    $already = true;
} else {
    $already = false;
    try {
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        $dbName = str_replace('`', '``', $config['name']);
        $base = 'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';charset=' . $config['charset'];
        try {
            // Shared hosting (InfinityFree etc.): the database already exists, connect to it directly.
            $pdo = new PDO($base . ';dbname=' . $config['name'], $config['user'], $config['pass'], $options);
        } catch (Throwable $e) {
            // Local XAMPP: create the database first.
            $pdo = new PDO($base, $config['user'], $config['pass'], $options);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$dbName}`");
        }

        $sql = file_get_contents(__DIR__ . '/database.sql');
        if ($sql === false) {
            throw new RuntimeException('database.sql could not be read.');
        }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }

        // Create the default admin only when no admin exists yet.
        $count = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        if ($count === 0) {
            $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
            $stmt->execute([$seed['admin']['username'], password_hash($seed['admin']['password'], PASSWORD_DEFAULT)]);
        }

        // Safety seed in case this file is used on an existing empty database.
        $cat = $pdo->prepare('INSERT IGNORE INTO categories (name, image) VALUES (?, ?)');
        foreach ($seed['categories'] as $c) {
            $cat->execute([$c['name'], $c['image']]);
        }
        $prod = $pdo->prepare(
            'INSERT IGNORE INTO products (title, description, category, price, image, best_seller, available)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($seed['products'] as $p) {
            $prod->execute([
                $p['title'], $p['description'], $p['category'], $p['price'],
                $p['image'], $p['best_seller'], $p['available'],
            ]);
        }

        if (!is_dir(__DIR__ . '/uploads')) {
            @mkdir(__DIR__ . '/uploads', 0775, true);
        }
        @file_put_contents($lockFile, date('c'));
        $done = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Moni's Hot - Install</title>
<style>
    body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f5f1ec;color:#2a201b;margin:0;padding:40px 16px}
    .card{max-width:640px;margin:0 auto;background:#fff;border:1px solid #e6dacd;border-radius:18px;padding:32px;box-shadow:0 10px 30px rgba(40,20,10,.07)}
    h1{margin:0 0 8px;font-size:1.7rem}
    h1 span{color:#d9381e}
    .ok{background:#d6f5df;color:#14602b;padding:14px 16px;border-radius:12px;margin:18px 0}
    .err{background:#ffe3de;color:#8c1d0d;padding:14px 16px;border-radius:12px;margin:18px 0;white-space:pre-wrap}
    .warn{background:#fff0cc;color:#7a5200;padding:14px 16px;border-radius:12px;margin:18px 0}
    code{background:#f5f1ec;padding:2px 7px;border-radius:6px}
    ul{line-height:1.8}
    a.btn{display:inline-block;background:#d9381e;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:600;margin-top:10px}
    a.btn+.btn{background:#1c1411;margin-left:8px}
</style>
</head>
<body>
<div class="card">
    <h1>Moni's <span>Hot</span> - Installer</h1>

    <?php if ($error !== ''): ?>
        <div class="err"><strong>Install failed:</strong><br><?php echo htmlspecialchars($error); ?></div>
        <div class="warn">
            Check <code>api/config.php</code> (host, database name, user, password).<br>
            If MySQL does not allow creating databases, create <code><?php echo htmlspecialchars($config['name']); ?></code>
            in phpMyAdmin, import <code>database.sql</code>, then open this page again.
        </div>
    <?php elseif ($done): ?>
        <div class="ok">
            <?php echo $already ? 'This project is already installed.' : 'Database, tables, demo products and the admin account were created successfully.'; ?>
        </div>
        <ul>
            <li><strong>Admin username:</strong> <code><?php echo htmlspecialchars($adminUser); ?></code></li>
            <li><strong>Admin password:</strong> <code><?php echo htmlspecialchars($adminPass); ?></code> (change it from Admin &rarr; Settings after login)</li>
            <li>Website: <code>index.html</code></li>
            <li>Admin login: <code>login.html</code> (type the username, not an email)</li>
        </ul>
        <a class="btn" href="index.html">Open website</a>
        <a class="btn" href="login.html">Admin login</a>
        <p style="color:#7a6c62;font-size:.9rem;margin-top:24px">
            For safety, delete <code>install.php</code> after this step. To run the installer again,
            delete <code>uploads/.installed</code> first.
        </p>
    <?php endif; ?>
</div>
</body>
</html>
