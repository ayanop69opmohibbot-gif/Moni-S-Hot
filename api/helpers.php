<?php
// Shared helpers for the API.

class ApiError extends Exception
{
    public $status;

    public function __construct($message, $status = 400)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function fail($message, $status = 400)
{
    throw new ApiError($message, $status);
}

function send_json($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body_json()
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        fail('Invalid request data');
    }
    return $data;
}

function text($value, $max = 255)
{
    $value = trim((string) $value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max);
    }
    return substr($value, 0, $max);
}

function text_length($value)
{
    return function_exists('mb_strlen') ? mb_strlen((string) $value) : strlen((string) $value);
}

function now_ms()
{
    return (int) floor(microtime(true) * 1000);
}

function iso_datetime($value)
{
    if (!$value) {
        return null;
    }
    $ts = strtotime($value);
    return $ts ? date('c', $ts) : null;
}

function require_admin()
{
    if (empty($_SESSION['admin_id'])) {
        fail('Your admin session has expired. Please log in again.', 401);
    }
}

/* ---------------------------------------------------------------- mapping */

function map_product(array $p)
{
    return [
        'id'          => (string) $p['id'],
        'title'       => $p['title'],
        'description' => $p['description'],
        'category'    => $p['category'],
        'peice'       => (int) $p['price'],
        'Image'       => $p['image'],
        'bestSeller'  => !empty($p['best_seller']),
        'available'   => !empty($p['available']),
    ];
}

function map_category(array $c)
{
    return [
        'name'  => $c['name'],
        'image' => $c['image'],
    ];
}

function map_message(array $m)
{
    return [
        'id'      => (string) $m['id'],
        'name'    => $m['name'],
        'email'   => $m['email'],
        'subject' => $m['subject'],
        'message' => $m['message'],
        'date'    => iso_datetime($m['created_at']),
        'read'    => !empty($m['is_read']),
    ];
}

function order_items(PDO $pdo, $dbOrderId)
{
    $stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
    $stmt->execute([$dbOrderId]);
    return $stmt->fetchAll();
}

function map_order(array $o, array $items)
{
    $cart = [];
    foreach ($items as $item) {
        $cart[] = [
            'Image' => $item['image'],
            'title' => $item['title'],
            'peice' => (int) $item['price'],
            'qty'   => (int) $item['qty'],
        ];
    }

    return [
        'orderId'  => $o['order_code'],
        'customer' => $o['customer'],
        'email'    => $o['email'],
        'phone'    => $o['phone'],
        'address'  => $o['address'],
        'city'     => $o['city'],
        'payment'  => $o['payment'],
        'total'    => (int) $o['total'],
        'status'   => $o['status'],
        'startTime'=> (int) $o['start_time'],
        'cart'     => $cart,
    ];
}

/* ---------------------------------------------------------------- catalog */

function ensure_category(PDO $pdo, $name, $image = '')
{
    $stmt = $pdo->prepare('INSERT IGNORE INTO categories (name, image) VALUES (?, ?)');
    $stmt->execute([$name, $image]);
}

function reset_catalog(PDO $pdo)
{
    $seed = require __DIR__ . '/seed.php';

    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM products');
        $pdo->exec('DELETE FROM categories');

        $cat = $pdo->prepare('INSERT INTO categories (name, image) VALUES (?, ?)');
        foreach ($seed['categories'] as $c) {
            $cat->execute([$c['name'], $c['image']]);
        }

        $prod = $pdo->prepare(
            'INSERT INTO products (title, description, category, price, image, best_seller, available)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($seed['products'] as $p) {
            $prod->execute([
                $p['title'], $p['description'], $p['category'], $p['price'],
                $p['image'], $p['best_seller'], $p['available'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ---------------------------------------------------------------- images */

function image_extension($mime)
{
    $map = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    return $map[$mime] ?? null;
}

function save_uploaded_image($dataUrl)
{
    if (!is_string($dataUrl) || strlen($dataUrl) > 12 * 1024 * 1024) {
        fail('Picture must be smaller than 8 MB');
    }
    if (!preg_match('#^data:(image/[a-z+.-]+);base64,(.+)$#is', $dataUrl, $m)) {
        fail('Only JPG, PNG, WEBP or GIF pictures are allowed');
    }
    $ext = image_extension(strtolower($m[1]));
    if (!$ext) {
        fail('Only JPG, PNG, WEBP or GIF pictures are allowed');
    }
    $binary = base64_decode($m[2], true);
    if ($binary === false || $binary === '') {
        fail('The picture could not be read');
    }
    if (strlen($binary) > 8 * 1024 * 1024) {
        fail('Picture must be smaller than 8 MB');
    }
    if (@getimagesizefromstring($binary) === false) {
        fail('This file is not a valid picture');
    }

    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        fail('The uploads folder is not writable', 500);
    }
    $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (@file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $binary) === false) {
        fail('Could not save the picture', 500);
    }
    return 'uploads/' . $name;
}

function list_images()
{
    $root = dirname(__DIR__);
    $out = [];

    $uploads = glob($root . '/uploads/*');
    if ($uploads) {
        usort($uploads, function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });
        foreach ($uploads as $file) {
            if (is_file($file) && allowed_image_file($file)) {
                $out[] = 'uploads/' . basename($file);
            }
        }
    }

    $images = glob($root . '/images/*');
    if ($images) {
        sort($images, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($images as $file) {
            if (is_file($file) && allowed_image_file($file)) {
                $out[] = basename($file);
            }
        }
    }

    return $out;
}

function allowed_image_file($path)
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'jfif'], true);
}

/* ---------------------------------------------------------------- orders */

function advance_status($current, $startMs)
{
    $current = $current ?: 'Order Placed';
    if ($current === 'Cancelled' || $current === 'Delivered') {
        return $current;
    }
    $elapsed = now_ms() - (int) $startMs;
    if ($elapsed >= 30 * 60000) {
        $next = 'Delivered';
    } elseif ($elapsed >= 14 * 60000) {
        $next = 'Out for Delivery';
    } elseif ($elapsed >= 7 * 60000) {
        $next = 'Preparing';
    } else {
        $next = 'Order Placed';
    }
    $flow = ['Order Placed' => 0, 'Preparing' => 1, 'Out for Delivery' => 2, 'Delivered' => 3];
    return ($flow[$next] ?? 0) > ($flow[$current] ?? 0) ? $next : $current;
}
