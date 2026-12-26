<?php
/**
 * 上传 API（HMAC 签名校验）
 * POST /api/upload.php
 *
 * 认证方式：公钥 + HMAC-SHA256 签名（密钥不在网络明文传递）
 * 防重放：timestamp（时间戳，校验有效期）+ nonce（随机串，配合 SQLite 去重）
 * 防篡改：可选 body_hash（文件内容哈希）
 *
 * 调用方需提供的字段：
 *   public_key  公钥，标识身份
 *   timestamp   客户端当前 Unix 时间戳（秒）
 *   nonce       随机字符串（每次请求唯一）
 *   sign        签名 = HMAC-SHA256(secret, "public_key=..&timestamp=..&nonce=..")
 *   file        要上传的 HTML 文件（multipart/form-data）
 *   可选 body_hash = hash('sha256', 文件原始内容)，用于确保内容未被篡改
 *
 * 成功返回 JSON：{"success":true,"url":".../previews/YYYYMMDD/xxx.html"}
 */

header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/../config.php';

function respond(bool $success, array $data = [], int $code = 200): void {
    http_response_code($code);
    $out = array_merge(['success' => $success], $data);
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------- 1. 读取签名相关字段（POST 字段或 Header） ----------
$publicKey = $_POST['public_key']  ?? $_SERVER['HTTP_X_PUBLIC_KEY']  ?? '';
$timestamp = $_POST['timestamp']   ?? $_SERVER['HTTP_X_TIMESTAMP']   ?? '';
$nonce     = $_POST['nonce']       ?? $_SERVER['HTTP_X_NONCE']       ?? '';
$sign      = $_POST['sign']        ?? $_SERVER['HTTP_X_SIGN']        ?? '';
$bodyHash  = $_POST['body_hash']   ?? $_SERVER['HTTP_X_BODY_HASH']   ?? '';

if ($publicKey === '' || $timestamp === '' || $nonce === '' || $sign === '') {
    respond(false, ['error' => '缺少签名参数：需 public_key、timestamp、nonce、sign'], 400);
}

// ---------- 2. 校验时间戳有效期（防重放）----------
// 允许 300 秒（5 分钟）偏差，超出则拒绝，可防止截获的历史请求被重放
$now = time();
$delta = abs($now - (int)$timestamp);
if ($delta > 300) {
    respond(false, ['error' => '时间戳已过期或来自未来'], 401);
}

// ---------- 3. 校验公钥存在 ----------
if (!isset($config['keys'][$publicKey])) {
    respond(false, ['error' => '认证失败：未知的公钥'], 401);
}

$secret = (string)$config['keys'][$publicKey];

// ---------- 4. 计算并比对签名 ----------
// 待签名字符串：public_key=..&timestamp=..&nonce=..
$stringToSign = "public_key={$publicKey}&timestamp={$timestamp}&nonce={$nonce}";
$expectedSign = hash_hmac('sha256', $stringToSign, $secret);

if (!hash_equals($expectedSign, $sign)) {
    respond(false, ['error' => '认证失败：签名校验不通过'], 401);
}

// ---------- 5. （可选）防重放 nonce 去重 ----------
// 仅当启用 SQLite 时才做 nonce 去重；无 SQLite 时靠时间戳有效期兜底
if (!empty($config['sqlite_path'])) {
    try {
        $pdo = new PDO('sqlite:' . $config['sqlite_path']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nonces (
            public_key TEXT, nonce TEXT, created_at INTEGER,
            PRIMARY KEY (public_key, nonce)
        )');
        // 清理 10 分钟前的历史 nonce，避免表无限增长
        $pdo->exec('DELETE FROM nonces WHERE created_at < ' . ($now - 600));
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO nonces (public_key, nonce, created_at) VALUES (?,?,?)');
        $stmt->execute([$publicKey, $nonce, $now]);
        if ($stmt->rowCount() === 0) {
            respond(false, ['error' => '检测到重复的请求（nonce 已使用过）'], 409);
        }
    } catch (Throwable $e) {
        // nonce 去重失败不阻断上传
    }
}

// ---------- 6. 校验上传文件 ----------
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    respond(false, ['error' => '上传失败：未收到文件或文件上传出错'], 400);
}

$file = $_FILES['file'];
$ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if ($ext !== $config['allowed_ext']) {
    respond(false, ['error' => "只允许上传 {$config['allowed_ext']} 文件"], 400);
}

$content = file_get_contents($file['tmp_name']);
if ($content === false || trim($content) === '') {
    respond(false, ['error' => '文件内容为空'], 400);
}

// 简单校验：看起来是 HTML
if (stripos($content, '<html') === false && stripos($content, '<body') === false) {
    respond(false, ['error' => '文件不是有效的 HTML'], 400);
}

// ---------- 7. （可选）校验文件内容哈希（防篡改）----------
if ($bodyHash !== '') {
    $calc = hash('sha256', $content);
    if (!hash_equals($calc, $bodyHash)) {
        respond(false, ['error' => '文件内容校验失败：body_hash 不匹配'], 400);
    }
}

// ---------- 8. 生成保存路径 /previews/YYYYMMDD/xxx.html ----------
$uploadDir  = rtrim($config['upload_dir'], '/\\');
$dateDir    = date($config['date_format']);
$targetDir  = $uploadDir . '/' . $dateDir;

if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true)) {
    respond(false, ['error' => '无法创建目录：' . $targetDir], 500);
}

$slug = preg_replace('/[^a-zA-Z0-9_-]/', '', pathinfo($file['name'], PATHINFO_FILENAME));
$slug = $slug !== '' ? $slug : 'preview';
$filename = time() . '_' . substr($slug, 0, 40) . '.' . $ext;
$target   = $targetDir . '/' . $filename;

if (file_put_contents($target, $content) === false) {
    respond(false, ['error' => '写入文件失败'], 500);
}

// ---------- 9. 可选：SQLite 记录上传元数据 ----------
if (!empty($config['sqlite_path'])) {
    try {
        $pdo = new PDO('sqlite:' . $config['sqlite_path']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE IF NOT EXISTS uploads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            public_key TEXT, filename TEXT, url TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');
        $stmt = $pdo->prepare('INSERT INTO uploads (public_key, filename, url, created_at) VALUES (?,?,?,?)');
        $stmt->execute([$publicKey, $file['name'], $filename, date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        // 记录失败不阻断上传
    }
}

// ---------- 10. 构造返回 URL ----------
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    ? 'https' : (($_SERVER['SERVER_PORT'] ?? '') == 443 ? 'https' : 'http');
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$url  = $scheme . '://' . $host . '/previews/' . $dateDir . '/' . rawurlencode($filename);

respond(true, ['url' => $url]);
