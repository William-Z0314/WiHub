<?php
$config = require __DIR__ . '/config.php';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>在线预览系统</title>
<link rel="icon" type="image/png" href="assets/logo.png">
<style>
  * { box-sizing: border-box; }
  body { font-family: -apple-system, "Segoe UI", "Microsoft YaHei", sans-serif; margin: 0; background: #f5f7fa; color: #2c3e50; }
  header { background: #2c3e50; color: #fff; padding: 40px 20px; text-align: center; }
  header .logo { width: 56px; height: 56px; display: block; margin: 0 auto 14px; }
  header h1 { margin: 0 0 10px; font-size: 30px; }
  header p { margin: 0; opacity: .85; }
  .wrap { max-width: 900px; margin: 0 auto; padding: 30px 20px; }
  .card { background: #fff; border-radius: 10px; padding: 24px 28px; margin-bottom: 22px; box-shadow: 0 1px 4px rgba(0,0,0,.06); }
  .card h2 { margin-top: 0; font-size: 22px; border-left: 4px solid #2c3e50; padding-left: 12px; }
  .card h3 { font-size: 16px; color: #34495e; }
  code, pre { background: #f0f2f5; border-radius: 6px; }
  code { padding: 2px 6px; color: #c0392b; }
  pre { padding: 14px 16px; overflow-x: auto; font-size: 13px; line-height: 1.6; }
  table { width: 100%; border-collapse: collapse; font-size: 14px; }
  th, td { border: 1px solid #dfe4ea; padding: 8px 12px; text-align: left; }
  th { background: #f0f2f5; }
  .highlight { background: #e8f5e9; }
  footer { text-align: center; padding: 30px; color: #95a5a6; font-size: 13px; }
</style>
</head>
<body>

<header>
  <img class="logo" src="assets/logo.png" alt="Logo" width="56" height="56" fetchpriority="high">
  <h1>在线预览系统</h1>
  <p>基于 PHP + HTML 的最简在线网页预览服务（可选 SQLite 记录）</p>
</header>

<div class="wrap">

  <div class="card">
    <h2>API：上传接口</h2>
    <h3>接口地址</h3>
    <pre>POST /api/upload.php</pre>

    <h3>请求参数</h3>
    <table>
      <tr><th>参数</th><th>位置</th><th>类型</th><th>说明</th></tr>
      <tr><td><code>public_key</code></td><td>POST / Header</td><td>string</td><td>公钥（标识身份，必填）</td></tr>
      <tr><td><code>timestamp</code></td><td>POST / Header</td><td>int</td><td>客户端 Unix 时间戳（秒），必填</td></tr>
      <tr><td><code>nonce</code></td><td>POST / Header</td><td>string</td><td>随机串，每次请求唯一，必填</td></tr>
      <tr><td><code>sign</code></td><td>POST / Header</td><td>string</td><td>HMAC 签名，必填</td></tr>
      <tr><td><code>body_hash</code></td><td>POST / Header</td><td>string</td><td>文件内容 SHA-256（可选）</td></tr>
      <tr><td><code>file</code></td><td>multipart/form-data</td><td>file</td><td>要上传的 HTML 文件（必填）</td></tr>
    </table>
    <p>也可通过请求头 <code>X-Public-Key</code>、<code>X-Timestamp</code>、<code>X-Nonce</code>、<code>X-Sign</code>、<code>X-Body-Hash</code> 传递，与 POST 字段二选一。</p>

    <h3>签名计算</h3>
    <pre>sign = HMAC-SHA256(secret, "public_key={public_key}&amp;timestamp={timestamp}&amp;nonce={nonce}")</pre>
    <p>其中 <code>secret</code> 为与 <code>public_key</code> 对应的签名密钥。</p>

    <h3>成功响应示例</h3>
    <pre>{
  "success": true,
  "url": "https://你的域名/previews/20261014/1697880000_abc.html"
}</pre>

    <h3>失败响应示例</h3>
    <pre>{
  "success": false,
  "error": "认证失败：签名校验不通过"
}</pre>

    <h3>签名示例脚本（PHP）</h3>
    <pre>$secret   = 'demo_secret_1234567890abcdef';
$publicKey = 'demo_public_key';
$timestamp = time();
$nonce     = bin2hex(random_bytes(8));
$stringToSign = "public_key={$publicKey}&amp;timestamp={$timestamp}&amp;nonce={$nonce}";
$sign = hash_hmac('sha256', $stringToSign, $secret);</pre>

    <h3>curl 调用示例（需先计算签名）</h3>
    <pre>timestamp=$(date +%s); nonce=$(openssl rand -hex 8)
sign=$(printf "public_key=demo_public_key&amp;timestamp=%s&amp;nonce=%s" "$timestamp" "$nonce" \
  | openssl dgst -sha256 -hmac "demo_secret_1234567890abcdef" -hex | awk '{print $2}')

curl -X POST http://localhost:8000/api/upload.php \
  -F "public_key=demo_public_key" \
  -F "timestamp=$timestamp" \
  -F "nonce=$nonce" \
  -F "sign=$sign" \
  -F "file=@/path/to/your.html"</pre>
  </div>

  <div class="card">
    <h2>访问预览</h2>
    <p>上传成功后，直接访问返回的 <code>url</code> 字段即可在线查看保存的网页。</p>
    <p>预览文件物理存放结构：</p>
    <pre>/previews/
  └── 20261014/
       └── 1697880000_abc.html</pre>
    <p>其中 <code>YYYYMMDD</code> 为上传当天日期，文件名含时间戳，避免重名覆盖；同时限制仅允许 <code>html</code> 类型文件。</p>
  </div>

</div>

<footer>在线预览系统 · 最简单化 PHP 实现</footer>

</body>
</html>
