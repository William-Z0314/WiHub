<?php
/**
 * 全局配置模板
 * 请复制为 config.php 并替换为高强度随机密钥
 * HMAC 签名校验 + 可选 SQLite 记录
 */

return [
    // ---------- 密钥对（公钥标识身份 / secret 用于 HMAC 签名）----------
    // 每个客户端拥有一对：公钥(public_key) 与 签名密钥(secret)
    // secret 只用于服务端计算并比对 HMAC 签名，客户端用它对请求参数做签名，
    // 密钥本身不会在网络上明文传递。建议使用 `openssl rand -hex 24` 生成。
    'keys' => [
        'demo_client' => 'replace_with_your_32_plus_char_random_secret_key',
    ],

    // 上传保存的根目录（相对于本文件所在目录）
    'upload_dir' => __DIR__ . '/previews',

    // 生成文件名的时间格式，用于 /previews/YYYYMMDD/XXX.html
    'date_format' => 'Ymd',

    // 允许的扩展名 / 类型
    'allowed_ext' => 'html',

    // ---------- 可选 SQLite 记录 ----------
    // 启用后：1) 记录每次上传的元数据  2) 对 nonce 做去重以彻底防重放
    // 请确保所在目录可写；若不需要可改为 null
    'sqlite_path' => __DIR__ . '/previews.db',
];
