<div align="center">

<img src="assets/logo.png" width="84" height="84" alt="WiHub Logo" />

# WiHub

**极简、零依赖的 HTML 在线预览发布服务**

基于原生 PHP 与 SQLite 构建 · HMAC-SHA256 签名鉴权 · 防重放与完整性校验

[![PHP](https://img.shields.io/badge/PHP-7.4%2B-1E3A8A?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/SQLite-Optional-0F172A?style=flat-square&logo=sqlite&logoColor=white)](https://www.sqlite.org/)
[![Auth](https://img.shields.io/badge/Auth-HMAC--SHA256-2563EB?style=flat-square)](api/upload.php)
[![Dependencies](https://img.shields.io/badge/Dependencies-Zero-10B981?style=flat-square)](#)
[![Live](https://img.shields.io/badge/Demo-hub.wizs.vip-3B82F6?style=flat-square)](https://hub.wizs.vip)

[核心特性](#核心特性) · [架构流程](#架构流程) · [快速部署](#快速部署) · [API 参考](#api-参考) · [安全建议](#安全建议)

</div>

---

## 概览

**WiHub** 是一款面向自动化工作流、AI 生成物与静态报告分发的轻量级 HTML 发布枢纽。无需 Composer、无需框架、无需独立数据库服务——将代码放入任意 PHP 空间即可通过签名接口安全上传单页 HTML，并立即获得可访问的永久预览链接。

## 核心特性

| 维度 | 能力说明 |
| :--- | :--- |
| **零依赖部署** | 纯原生 PHP（7.4+），单文件配置，支持任意共享主机、宝塔面板或容器环境。 |
| **HMAC-SHA256 鉴权** | 客户端通过 `public_key` + `secret` 本地签名，密钥永不明文传输，支持多客户端独立授权。 |
| **双重防重放** | 强制校验 `±300s` 时间戳窗口，并结合 SQLite 对 `(public_key, nonce)` 去重与自动过期清理。 |
| **完整性保护** | 可选 `body_hash`（文件内容 SHA-256），服务端二次比对，防止传输过程被篡改。 |
| **双通道传参** | 认证字段同时支持 `multipart/form-data` POST 字段与 `X-*` HTTP 请求头。 |
| **规整归档** | 按日期自动分片存储至 `/previews/YYYYMMDD/{timestamp}_{slug}.html`，天然避免命名冲突。 |

## 架构流程

```mermaid
sequenceDiagram
    autonumber
    participant C as Client / Agent
    participant A as POST /api/upload.php
    participant DB as SQLite (previews.db)
    participant FS as /previews/YYYYMMDD/

    C->>C: 生成 timestamp 与随机 nonce<br/>计算 HMAC-SHA256(secret, query)
    C->>A: 上传 HTML + 签名参数（表单或 Header）
    A->>A: 校验时间窗 (±300s) 与 HMAC 签名
    A->>DB: 写入并去重 (public_key, nonce)
    A->>A: 校验 .html 扩展名、HTML 结构与可选 body_hash
    A->>FS: 写入 {timestamp}_{slug}.html
    A->>DB: 记录上传元数据
    A-->>C: 200 OK { "success": true, "url": "..." }
```

## 快速部署

### 1. 获取代码并初始化配置

```bash
git clone https://github.com/William-Z0314/WiHub.git
cd WiHub
cp config.example.php config.php
```

### 2. 配置客户端密钥

使用高强度随机字符串（建议 ≥ 32 位）编辑 `config.php`：

```bash
openssl rand -hex 24
```

```php
// config.php
return [
    'keys' => [
        'my_client' => 'your_generated_48_char_hex_secret',
    ],
    'upload_dir'  => __DIR__ . '/previews',
    'date_format' => 'Ymd',
    'allowed_ext' => 'html',
    'sqlite_path' => __DIR__ . '/previews.db', // 不需要记录时可设为 null
];
```

### 3. 设置目录权限或本地运行

- **生产环境（Nginx / Apache + PHP-FPM）**：将站点根目录指向项目路径，确保 PHP 运行用户（如 `www`）对 `previews/` 及项目根目录（用于创建 `previews.db`）具备写权限。
- **本地开发预览**：

```bash
php -S 127.0.0.1:8000
```

访问 `http://127.0.0.1:8000` 即可查看内置接口文档页。

## API 参考

### 上传接口

```http
POST /api/upload.php
Content-Type: multipart/form-data
```

#### 请求参数

| 参数名 | 等效 Header | 类型 | 必填 | 说明 |
| :--- | :--- | :--- | :---: | :--- |
| `public_key` | `X-Public-Key` | `string` | 是 | 客户端公钥标识（对应 `config.php` 中 `keys` 键名） |
| `timestamp` | `X-Timestamp` | `int` | 是 | Unix 时间戳（秒），允许与服务端偏差 `±300s` |
| `nonce` | `X-Nonce` | `string` | 是 | 每次请求唯一的随机字符串 |
| `sign` | `X-Sign` | `string` | 是 | HMAC-SHA256 十六进制小写签名 |
| `body_hash` | `X-Body-Hash` | `string` | 否 | 文件原始字节的 SHA-256 十六进制摘要 |
| `file` | — | `file` | 是 | 待上传的 `.html` 文件（需包含 `<html` 或 `<body` 标签） |

#### 签名算法

```text
string_to_sign = "public_key={public_key}&timestamp={timestamp}&nonce={nonce}"
sign           = lowercase_hex(HMAC_SHA256(secret, string_to_sign))
```

#### 调用示例

<details open>
<summary><b>cURL</b></summary>

```bash
PUBLIC_KEY="my_client"
SECRET="your_generated_48_char_hex_secret"
FILE_PATH="./report.html"

TIMESTAMP=$(date +%s)
NONCE=$(openssl rand -hex 8)
BODY_HASH=$(openssl dgst -sha256 "$FILE_PATH" | awk '{print $NF}')
SIGN=$(printf "public_key=%s&timestamp=%s&nonce=%s" "$PUBLIC_KEY" "$TIMESTAMP" "$NONCE" \
  | openssl dgst -sha256 -hmac "$SECRET" | awk '{print $NF}')

curl -X POST "https://hub.wizs.vip/api/upload.php" \
  -H "X-Public-Key: $PUBLIC_KEY" \
  -H "X-Timestamp: $TIMESTAMP" \
  -H "X-Nonce: $NONCE" \
  -H "X-Sign: $SIGN" \
  -H "X-Body-Hash: $BODY_HASH" \
  -F "file=@$FILE_PATH"
```

</details>

<details>
<summary><b>Python</b></summary>

```python
import hashlib, hmac, secrets, time, requests

PUBLIC_KEY = "my_client"
SECRET = "your_generated_48_char_hex_secret"
ENDPOINT = "https://hub.wizs.vip/api/upload.php"

with open("report.html", "rb") as f:
    raw = f.read()

ts = str(int(time.time()))
nonce = secrets.token_hex(8)
msg = f"public_key={PUBLIC_KEY}&timestamp={ts}&nonce={nonce}".encode()
sign = hmac.new(SECRET.encode(), msg, hashlib.sha256).hexdigest()
body_hash = hashlib.sha256(raw).hexdigest()

resp = requests.post(
    ENDPOINT,
    headers={
        "X-Public-Key": PUBLIC_KEY,
        "X-Timestamp": ts,
        "X-Nonce": nonce,
        "X-Sign": sign,
        "X-Body-Hash": body_hash,
    },
    files={"file": ("report.html", raw, "text/html")},
    timeout=15,
)
print(resp.json())
```

</details>

#### 响应示例与状态码

```json
{
  "success": true,
  "url": "https://hub.wizs.vip/previews/20261226/1798210974_report.html"
}
```

| HTTP 状态码 | 含义 |
| :---: | :--- |
| `200` | 上传成功，返回可访问的 `url` |
| `400` | 缺少参数、文件非 `.html`、内容无效或 `body_hash` 不匹配 |
| `401` | 时间戳超出 `±300s`、未知 `public_key` 或签名校验失败 |
| `409` | 检测到重复请求（相同 `nonce` 已使用） |
| `500` | 服务端目录创建或文件写入失败 |

## 目录结构

```text
WiHub/
├── index.php            # 服务首页与内置 API 文档
├── config.example.php   # 配置模板（部署时复制为 config.php）
├── api/
│   └── upload.php       # HMAC 签名鉴权与 HTML 上传接口
├── assets/
│   └── logo.png         # 本地品牌 Logo 与 Favicon
└── previews/            # 上传后的 HTML 预览存储目录（运行期生成 YYYYMMDD/）
```

## 安全建议

> [!IMPORTANT]
> 生产环境务必在 Web 服务器中禁止外部直接下载 SQLite 数据库与敏感文件，例如在 Nginx 中添加：
> ```nginx
> location ~* \.(db|sqlite|sqlite3)$ {
>     deny all;
> }
> ```

> [!TIP]
> - `config.php` 已加入 `.gitignore`，切勿将真实签名密钥提交至公开仓库。
> - 建议全站启用 HTTPS，并按需在服务端为 `/previews/` 配置独立的 `Content-Security-Policy` 响应头。

---

<div align="center">
  <sub>Built with simplicity · Powered by PHP &amp; SQLite</sub>
</div>
