<?php
// ============================================================
//  Moni's Hot - single PHP API entry point
//  All page scripts talk to:  api.php?action=...
// ============================================================
declare(strict_types=1);

require __DIR__ . '/api/helpers.php';
require __DIR__ . '/api/db.php';

if (session_status() === PHP_SESSION_NONE) {
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/');
    }
    session_start();
}

function need_method($method)
{
    $actual = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (strtoupper($actual) !== strtoupper($method)) {
        fail('Method not allowed', 405);
    }
}

function session_user(PDO $pdo)
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

try {
    $pdo = db_connect();
    $action = isset($_GET['action']) ? (string) $_GET['action'] : '';

    if ($action === '' ) {
        fail('Missing action', 404);
    }

    // ======================================================== PUBLIC
    if ($action === 'ping') {
        send_json(['ok' => true]);
    }

    if ($action === 'products') {
        need_method('GET');
        $rows = $pdo->query('SELECT * FROM products WHERE available = 1 ORDER BY id ASC')->fetchAll();
        send_json(array_map('map_product', $rows));
    }

    if ($action === 'categories') {
        need_method('GET');
        $rows = $pdo->query('SELECT name, image FROM categories ORDER BY id ASC')->fetchAll();
        send_json(array_map('map_category', $rows));
    }

    if ($action === 'user-me') {
        need_method('GET');
        $user = session_user($pdo);
        send_json([
            'loggedIn' => (bool) $user,
            'name'     => $user ? $user['name'] : '',
            'email'    => $user ? $user['email'] : '',
            'admin'    => !empty($_SESSION['admin_id']),
        ]);
    }

    if ($action === 'user-register') {
        need_method('POST');
        $b = body_json();
        $name = text($b['name'] ?? '', 80);
        $email = strtolower(text($b['email'] ?? '', 190));
        $password = (string) ($b['password'] ?? '');

        if (text_length($name) < 3) {
            fail('Name must be at least 3 characters');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fail('Enter a valid email');
        }
        if (strlen($password) < 6 || strlen($password) > 64) {
            fail('Password must be 6 to 64 characters');
        }
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            fail('This email is already registered');
        }
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        send_json(['ok' => true], 201);
    }

    if ($action === 'user-login') {
        need_method('POST');
        $b = body_json();
        $email = strtolower(text($b['email'] ?? '', 190));
        $password = (string) ($b['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            fail('Email or password is wrong', 401);
        }
        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];

        send_json([
            'name'  => $user['name'],
            'email' => $user['email'],
        ]);
    }

    if ($action === 'logout') {
        need_method('POST');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        send_json(['ok' => true]);
    }

    if ($action === 'order-create') {
        need_method('POST');
        $user = session_user($pdo);
        if (!$user) {
            fail('Please log in to place your order', 401);
        }
        $b = body_json();

        $name    = text($b['customer'] ?? '', 80);
        $email   = strtolower(text($b['email'] ?? '', 190));
        $phone   = text($b['phone'] ?? '', 30);
        $address = text($b['address'] ?? '', 300);
        $city    = text($b['city'] ?? '', 80);
        $payment = strtolower(text($b['payment'] ?? '', 20));

        if (text_length($name) < 3) {
            fail('Enter your full name');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fail('Enter a valid email');
        }
        if (!preg_match('/^03\d{2}-?\d{7}$/', $phone)) {
            fail('Enter a valid phone (03XX-XXXXXXX)');
        }
        if (text_length($address) < 10) {
            fail('Enter your complete address');
        }
        if ($city === '') {
            fail('Select a city');
        }
        if (!in_array($payment, ['cod', 'card', 'jazz', 'easy'], true)) {
            fail('Choose a payment method');
        }
        if (empty($b['cart']) || !is_array($b['cart']) || count($b['cart']) > 50) {
            fail('Your cart is empty');
        }

        $cart = [];
        $total = 0;
        $findProduct = $pdo->prepare('SELECT * FROM products WHERE title = ? AND available = 1');
        foreach ($b['cart'] as $item) {
            $title = text($item['title'] ?? '', 120);
            $qty = (int) ($item['qty'] ?? 0);
            $findProduct->execute([$title]);
            $product = $findProduct->fetch();
            if (!$product) {
                fail('"' . $title . '" is no longer available');
            }
            if ($qty < 1 || $qty > 10) {
                fail('Invalid quantity');
            }

            $found = false;
            foreach ($cart as &$line) {
                if ($line['title'] === $product['title']) {
                    $line['qty'] = min(10, $line['qty'] + $qty);
                    $found = true;
                    break;
                }
            }
            unset($line);
            if (!$found) {
                $cart[] = [
                    'product_id' => (int) $product['id'],
                    'title'      => $product['title'],
                    'price'      => (int) $product['price'],
                    'qty'        => $qty,
                    'image'      => $product['image'],
                ];
            }
        }
        foreach ($cart as $line) {
            $total += $line['price'] * $line['qty'];
        }

        $orderCode = 'MH-' . now_ms() . '-' . random_int(100, 999);
        $startTime = now_ms();

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO orders (order_code, user_id, customer, email, phone, address, city, payment, total, status, start_time)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $orderCode, (int) $user['id'], $name, $email, $phone,
                $address, $city, $payment, $total, 'Order Placed', $startTime,
            ]);
            $dbOrderId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, title, price, qty, image) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $savedCart = [];
            foreach ($cart as $line) {
                $itemStmt->execute([
                    $dbOrderId, $line['product_id'], $line['title'], $line['price'], $line['qty'], $line['image'],
                ]);
                $savedCart[] = [
                    'Image' => $line['image'],
                    'title' => $line['title'],
                    'peice' => $line['price'],
                    'qty'   => $line['qty'],
                ];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        send_json([
            'orderId'  => $orderCode,
            'customer' => $name,
            'email'    => $email,
            'phone'    => $phone,
            'address'  => $address,
            'city'     => $city,
            'payment'  => $payment,
            'total'    => $total,
            'cart'     => $savedCart,
            'status'   => 'Order Placed',
            'startTime'=> $startTime,
        ], 201);
    }

    if ($action === 'order-cancel') {
        need_method('POST');
        $b = body_json();
        $orderId = text($b['orderId'] ?? '', 80);
        if ($orderId === '') {
            fail('Order not found', 404);
        }
        $stmt = $pdo->prepare('SELECT id, status, start_time FROM orders WHERE order_code = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            fail('Order not found', 404);
        }
        $status = advance_status($order['status'], $order['start_time']);
        if ($status === 'Delivered') {
            $pdo->prepare("UPDATE orders SET status = 'Delivered' WHERE id = ?")->execute([$order['id']]);
            fail('Delivered orders cannot be cancelled');
        }
        $pdo->prepare("UPDATE orders SET status = 'Cancelled' WHERE id = ?")->execute([$order['id']]);
        send_json(['ok' => true]);
    }

    if ($action === 'message-create') {
        need_method('POST');
        $b = body_json();
        $name = text($b['name'] ?? '', 80);
        $email = strtolower(text($b['email'] ?? '', 190));
        $subject = text($b['subject'] ?? '', 120);
        $message = text($b['message'] ?? '', 1000);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
            fail('Please fill in your name, a valid email and your message');
        }
        $stmt = $pdo->prepare('INSERT INTO messages (name, email, subject, message) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, $subject, $message]);
        send_json(['ok' => true], 201);
    }

    // ======================================================== ADMIN
    if ($action === 'admin-login') {
        need_method('POST');
        $b = body_json();
        $username = text($b['username'] ?? '', 60);
        $password = (string) ($b['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ?');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            fail('Invalid Username or Password', 401);
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        send_json(['ok' => true, 'token' => 'php-session']);
    }

    if ($action === 'admin-check') {
        need_method('GET');
        require_admin();
        send_json(['ok' => true]);
    }

    if ($action === 'admin-products') {
        need_method('GET');
        require_admin();
        $rows = $pdo->query('SELECT * FROM products ORDER BY id DESC')->fetchAll();
        send_json(array_map('map_product', $rows));
    }

    if ($action === 'admin-product-save') {
        need_method('POST');
        require_admin();
        $b = body_json();

        $id = isset($b['id']) && $b['id'] !== '' && $b['id'] !== null ? (int) $b['id'] : 0;
        $title = text($b['title'] ?? '', 120);
        $description = text($b['description'] ?? '', 500);
        $category = text($b['category'] ?? '', 80);
        $image = text($b['Image'] ?? $b['image'] ?? '', 300);
        $rawPrice = $b['peice'] ?? null;

        if (text_length($title) < 3) {
            fail('Title must be at least 3 characters');
        }
        if (text_length($category) < 2) {
            fail('Choose a category');
        }
        if (!is_numeric($rawPrice) || (float) $rawPrice < 1 || (float) $rawPrice > 1000000 || floor((float) $rawPrice) != (float) $rawPrice) {
            fail('Price must be a whole number of 1 or more');
        }
        if (text_length($description) < 10) {
            fail('Description must be at least 10 characters');
        }
        if ($image === '') {
            fail('Choose or upload an image');
        }

        $stmt = $pdo->prepare('SELECT id FROM products WHERE title = ? AND id <> ?');
        $stmt->execute([$title, $id]);
        if ($stmt->fetch()) {
            fail('A product with this title already exists');
        }

        $price = (int) $rawPrice;
        $bestSeller = !empty($b['bestSeller']) ? 1 : 0;
        $available = array_key_exists('available', $b) && !$b['available'] ? 0 : 1;

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE products SET title = ?, description = ?, category = ?, price = ?, image = ?, best_seller = ?, available = ? WHERE id = ?'
            );
            $stmt->execute([$title, $description, $category, $price, $image, $bestSeller, $available, $id]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO products (title, description, category, price, image, best_seller, available) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$title, $description, $category, $price, $image, $bestSeller, $available]);
            $id = (int) $pdo->lastInsertId();
        }

        ensure_category($pdo, $category);
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$id]);
        send_json(map_product($stmt->fetch()));
    }

    if ($action === 'admin-product-delete') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $id = (int) ($b['id'] ?? 0);
        if ($id < 1) {
            fail('Product not found', 404);
        }
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-category-save') {
        need_method('POST');
        require_admin();
        $b = body_json();

        $name = text($b['name'] ?? '', 80);
        $image = text($b['image'] ?? '', 300);
        $oldName = text($b['oldName'] ?? '', 80);

        if (text_length($name) < 2) {
            fail('Category name must be at least 2 characters');
        }

        if ($oldName !== '') {
            $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ?');
            $stmt->execute([$oldName]);
            $old = $stmt->fetch();
            if (!$old) {
                fail('Category not found', 404);
            }
            $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ? AND id <> ?');
            $stmt->execute([$name, $old['id']]);
            if ($stmt->fetch()) {
                fail('This category already exists');
            }
            $pdo->prepare('UPDATE categories SET name = ?, image = ? WHERE id = ?')->execute([$name, $image, $old['id']]);
            $pdo->prepare('UPDATE products SET category = ? WHERE category = ?')->execute([$name, $oldName]);
        } else {
            $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ?');
            $stmt->execute([$name]);
            if ($stmt->fetch()) {
                fail('This category already exists');
            }
            $pdo->prepare('INSERT INTO categories (name, image) VALUES (?, ?)')->execute([$name, $image]);
        }
        send_json(['ok' => true]);
    }

    if ($action === 'admin-category-delete') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $name = text($b['name'] ?? '', 80);
        if ($name === '') {
            fail('Category not found', 404);
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category = ?');
        $stmt->execute([$name]);
        if ((int) $stmt->fetchColumn() > 0) {
            fail('Move or delete the products in this category first');
        }
        $pdo->prepare('DELETE FROM categories WHERE name = ?')->execute([$name]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-orders') {
        need_method('GET');
        require_admin();
        $orders = $pdo->query('SELECT * FROM orders ORDER BY id ASC')->fetchAll();
        $out = [];
        $update = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
        foreach ($orders as $order) {
            $newStatus = advance_status($order['status'], $order['start_time']);
            if ($newStatus !== $order['status']) {
                $update->execute([$newStatus, $order['id']]);
                $order['status'] = $newStatus;
            }
            $out[] = map_order($order, order_items($pdo, $order['id']));
        }
        send_json($out);
    }

    if ($action === 'admin-order-status') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $orderId = text($b['orderId'] ?? '', 80);
        $status = text($b['status'] ?? '', 40);
        $allowed = ['Order Placed', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled'];
        if (!in_array($status, $allowed, true)) {
            fail('Bad status');
        }
        $stmt = $pdo->prepare('SELECT id FROM orders WHERE order_code = ?');
        $stmt->execute([$orderId]);
        if (!$stmt->fetch()) {
            fail('Order not found', 404);
        }
        $pdo->prepare('UPDATE orders SET status = ? WHERE order_code = ?')->execute([$status, $orderId]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-order-delete') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $orderId = text($b['orderId'] ?? '', 80);
        $stmt = $pdo->prepare('SELECT id FROM orders WHERE order_code = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            fail('Order not found', 404);
        }
        $pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$order['id']]);
        $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$order['id']]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-orders-clear') {
        need_method('POST');
        require_admin();
        $pdo->exec('DELETE FROM order_items');
        $pdo->exec('DELETE FROM orders');
        send_json(['ok' => true]);
    }

    if ($action === 'admin-messages') {
        need_method('GET');
        require_admin();
        $rows = $pdo->query('SELECT * FROM messages ORDER BY id ASC')->fetchAll();
        send_json(array_map('map_message', $rows));
    }

    if ($action === 'admin-message-read') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $id = (int) ($b['id'] ?? 0);
        $read = !empty($b['read']) ? 1 : 0;
        $pdo->prepare('UPDATE messages SET is_read = ? WHERE id = ?')->execute([$read, $id]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-message-delete') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $id = (int) ($b['id'] ?? 0);
        $pdo->prepare('DELETE FROM messages WHERE id = ?')->execute([$id]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-messages-clear') {
        need_method('POST');
        require_admin();
        $pdo->exec('DELETE FROM messages');
        send_json(['ok' => true]);
    }

    if ($action === 'admin-users') {
        need_method('GET');
        require_admin();
        $rows = $pdo->query('SELECT id, name, email, joined, last_login FROM users ORDER BY id DESC')->fetchAll();
        $out = [];
        foreach ($rows as $u) {
            $out[] = [
                'id'        => (string) $u['id'],
                'name'      => $u['name'],
                'email'     => $u['email'],
                'joined'    => iso_datetime($u['joined']),
                'lastLogin' => iso_datetime($u['last_login']),
            ];
        }
        send_json($out);
    }

    if ($action === 'admin-user-delete') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $id = (int) ($b['id'] ?? 0);
        if ($id < 1) {
            fail('User not found', 404);
        }
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-images') {
        need_method('GET');
        require_admin();
        send_json(list_images());
    }

    if ($action === 'admin-upload') {
        need_method('POST');
        require_admin();
        $b = body_json();
        send_json(['path' => save_uploaded_image($b['data'] ?? '')], 201);
    }

    if ($action === 'admin-settings') {
        need_method('POST');
        require_admin();
        $b = body_json();
        $current = (string) ($b['current'] ?? '');
        $username = text($b['username'] ?? '', 60);
        $password = (string) ($b['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
        $stmt->execute([(int) $_SESSION['admin_id']]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($current, $admin['password_hash'])) {
            fail('Current password is wrong');
        }
        if (text_length($username) < 3) {
            fail('Username must be at least 3 characters');
        }
        if ($password !== '' && strlen($password) < 6) {
            fail('New password must be at least 6 characters');
        }
        $stmt = $pdo->prepare('SELECT id FROM admins WHERE username = ? AND id <> ?');
        $stmt->execute([$username, $admin['id']]);
        if ($stmt->fetch()) {
            fail('This username is already taken');
        }
        if ($password !== '') {
            $pdo->prepare('UPDATE admins SET username = ?, password_hash = ? WHERE id = ?')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
        } else {
            $pdo->prepare('UPDATE admins SET username = ? WHERE id = ?')->execute([$username, $admin['id']]);
        }
        send_json(['ok' => true]);
    }

    if ($action === 'admin-reset-products') {
        need_method('POST');
        require_admin();
        reset_catalog($pdo);
        send_json(['ok' => true]);
    }

    if ($action === 'admin-export') {
        need_method('GET');
        require_admin();

        $products = array_map('map_product', $pdo->query('SELECT * FROM products ORDER BY id ASC')->fetchAll());
        $categories = array_map('map_category', $pdo->query('SELECT name, image FROM categories ORDER BY id ASC')->fetchAll());
        $orders = [];
        foreach ($pdo->query('SELECT * FROM orders ORDER BY id ASC')->fetchAll() as $order) {
            $orders[] = map_order($order, order_items($pdo, $order['id']));
        }
        $messages = array_map('map_message', $pdo->query('SELECT * FROM messages ORDER BY id ASC')->fetchAll());

        send_json([
            'products'   => $products,
            'categories' => $categories,
            'orders'     => $orders,
            'messages'   => $messages,
        ]);
    }

    fail('Unknown action', 404);
} catch (ApiError $e) {
    send_json(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('[monis-hot] ' . $e->getMessage());
    send_json(['error' => 'Server error. Please check the database connection.'], 500);
}
