# TyUpyun

将 Typecho 附件存储到又拍云，支持 CDN 加速、图片处理与 Token 防盗链。

## 插件说明

- **兼容版本**：Typecho 1.3.0
- **作者**：湘铭呀
- **GitHub**：https://github.com/xiangmingya/tyupyun

## 功能特性

- 📤 **上传/修改/删除**：自动将 Typecho 附件存储到又拍云对象存储
- 🚀 **CDN 加速**：自动将附件 URL 替换为又拍云 CDN 域名
- 🖼️ **图片处理**：支持自定义缩略图样式（版本名或参数）
- 🔄 **图片转码**：支持 webp/jpg/png/avif 格式转换
- 🔒 **Token 防盗链**：可选开启 `_upt` 参数保护资源不被盗用

## 安装方法

### 方法一：从 GitHub 安装（推荐）

1. 前往 [GitHub 仓库](https://github.com/xiangmingya/tyupyun) 下载最新版本
2. 解压下载的 ZIP 文件
3. 将解压后的 `TyUpyun` 文件夹复制到 Typecho 的 `usr/plugins/` 目录
4. 确保文件夹名称为 `TyUpyun`（不要改名）

### 方法二：克隆仓库

```bash
cd /your/typecho/path/usr/plugins
git clone https://github.com/xiangmingya/tyupyun.git TyUpyun
```

## 配置教程

### 1. 又拍云准备工作

1. 登录 [又拍云控制台](https://console.upyun.com/)
2. 创建一个**云存储服务**（如 `your-bucket`）
3. 创建或使用一个**操作员账号**，并确保该操作员具有**读写权限**
4. 记录以下信息：
   - 服务名（bucket）：如 `your-bucket`
   - 操作员账号：如 `admin`
   - 操作员密码：如 `your-password`
5. （可选）配置 CDN 域名或使用又拍云默认域名

### 2. Typecho 插件配置

1. 登录 Typecho 后台
2. 进入 **插件管理**
3. 找到 **TyUpyun** 并点击 **启用**
4. 点击 **设置** 进入配置页面，填写以下信息：

| 配置项 | 说明 | 示例 |
|--------|------|------|
| 又拍云服务名(bucket) | 又拍云控制台创建的服务名 | `myblog` |
| 操作员(operator) | 具有读写权限的操作员账号 | `admin` |
| 操作员密码(password) | 操作员密码 | `******` |
| CDN 域名 | 又拍云 CDN 域名，不填则不做 URL 替换 | `https://static.example.com` |
| 远端存储路径前缀 | 又拍云中保存文件的路径前缀 | `/uploads` |
| Token 防盗链 | 是否开启 `_upt` 防盗链 | 关闭/开启 |
| Token Key | 防盗链密钥（开启防盗链时必填） | `your-token-key` |
| Token 有效期(秒) | 防盗链链接有效期 | `600` |
| 图片处理样式 | 缩略图样式（版本名或参数） | `!small` 或 `?imageView2/2/w/300` |
| 图片转码输出格式 | 强制转换为指定格式 | webp/jpg/png/avif |

### 3. 常见配置示例

#### 示例 1：基础使用（仅存储）

```
又拍云服务名(bucket): myblog
操作员: admin
操作员密码: ******
CDN 域名: (留空)
```

#### 示例 2：CDN 加速

```
又拍云服务名(bucket): myblog
操作员: admin
操作员密码: ******
CDN 域名: https://static.example.com
远端存储路径前缀: /uploads
```

#### 示例 3：CDN + 图片处理 + 防盗链

```
又拍云服务名(bucket): myblog
操作员: admin
操作员密码: ******
CDN 域名: https://static.example.com
远端存储路径前缀: /uploads
Token 防盗链: 开启
Token Key: mysecretkey123
Token 有效期: 600
图片处理样式: !thumb
图片转码输出格式: webp
```

## 使用效果

### 上传附件

当你通过 Typecho 后台上传图片、文件时，文件会自动上传到又拍云，不再占用服务器空间。

### 文章中显示

插件会自动将文章中的附件链接替换为又拍云 CDN 链接：

- 原始链接：`https://yourblog.com/usr/uploads/2026/03/abc.jpg`
- 替换后：`https://static.example.com/usr/uploads/2026/03/abc.jpg`

### 开启防盗链后

链接会自动附加 `_upt` 参数：

```
https://static.example.com/usr/uploads/2026/03/abc.jpg?_upt=abcd1234567890
```

## 常见问题

### Q: 上传失败怎么办？

A: 请检查以下配置：
1. 又拍云操作员是否具有读写权限
2. bucket 名称是否填写正确
3. 操作员账号密码是否正确

### Q: CDN 链接不生效？

A: 请确保：
1. CDN 域名已绑定到又拍云服务
2. CDN 域名已填写在插件配置中
3. 又拍云 CDN 已配置正确的回源地址

### Q: 图片转码不生效？

A: 又拍云图片处理需要在 CDN 控制台开启相应功能。如果选择 `webp` 格式，请确保已在又拍云 CDN 控制台开启「自适应 WebP」或手动配置图片处理规则。

### Q: 如何迁移已有附件到又拍云？

A: 当前版本暂不支持一键迁移。你需要：
1. 手动将 `usr/uploads` 目录下的文件上传到又拍云对应路径
2. 或自行编写脚本批量上传

## 更新日志

### v0.1.0 (2026-03-14)
- 首次发布
- 支持上传/修改/删除到又拍云
- 支持 CDN 加速
- 支持图片缩略图处理
- 支持图片转码
- 支持 Token 防盗链

## License

MIT License
