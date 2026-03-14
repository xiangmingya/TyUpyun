<?php
/**
 * TyUpyun - 将 Typecho 附件存储到又拍云，并支持 CDN/图片处理/Token 防盗链。
 * 
 * 目标版本：Typecho 1.3.0
 * 
 * @package TyUpyun
 * @author 湘铭呀
 * @version 0.1.0
 * @link https://github.com/xiangmingya/tyupyun
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;

class TyUpyun_Plugin implements PluginInterface
{
    public static function activate()
    {
        // 1) 接管上传：Upload::uploadHandle($file)
        Typecho\Plugin::factory(Widget\Upload::class)->uploadHandle = [__CLASS__, 'uploadHandle'];

        // 2) 接管修改：Upload::modifyHandle($content, $file)
        Typecho\Plugin::factory(Widget\Upload::class)->modifyHandle = [__CLASS__, 'modifyHandle'];

        // 3) 接管删除：Upload::deleteHandle($content)
        Typecho\Plugin::factory(Widget\Upload::class)->deleteHandle = [__CLASS__, 'deleteHandle'];

        // 4) 接管附件 URL 输出：Upload::attachmentHandle($attachment)
        Typecho\Plugin::factory(Widget\Upload::class)->attachmentHandle = [__CLASS__, 'attachmentHandle'];

        return _t('TyUpyun 已启用');
    }

    public static function deactivate()
    {
        return _t('TyUpyun 已停用');
    }

    public static function config(Form $form)
    {
        $bucket = new \Typecho\Widget\Helper\Form\Element\Text(
            'bucket',
            null,
            '',
            _t('又拍云服务名(bucket)'),
            _t('例如：myservice（即又拍云控制台里的“服务名”）')
        );
        $form->addInput($bucket->addRule('required', _t('必须填写服务名')));

        $operator = new \Typecho\Widget\Helper\Form\Element\Text(
            'operator',
            null,
            '',
            _t('操作员(operator)'),
            _t('用于 REST API 认证的操作员账号')
        );
        $form->addInput($operator->addRule('required', _t('必须填写操作员')));

        $password = new \Typecho\Widget\Helper\Form\Element\Password(
            'password',
            null,
            '',
            _t('操作员密码(password)'),
            _t('用于 REST API 认证；建议使用只具备所需权限的操作员')
        );
        $form->addInput($password->addRule('required', _t('必须填写操作员密码')));

        $cdnDomain = new \Typecho\Widget\Helper\Form\Element\Text(
            'cdnDomain',
            null,
            '',
            _t('CDN 域名'),
            _t('例如：https://static.example.com（不填则不做 URL 替换）')
        );
        $form->addInput($cdnDomain);

        $pathPrefix = new \Typecho\Widget\Helper\Form\Element\Text(
            'pathPrefix',
            null,
            '/uploads',
            _t('远端存储路径前缀'),
            _t('又拍云中保存文件的路径前缀，默认 /uploads；最终对象路径示例：/uploads/2026/03/xxx.jpg')
        );
        $form->addInput($pathPrefix);

        $enableToken = new \Typecho\Widget\Helper\Form\Element\Radio(
            'enableToken',
            array('0' => _t('关闭'), '1' => _t('开启')),
            '0',
            _t('Token 防盗链'),
            _t('开启后将为资源 URL 附加 _upt 参数')
        );
        $form->addInput($enableToken);

        $tokenKey = new \Typecho\Widget\Helper\Form\Element\Text(
            'tokenKey',
            null,
            '',
            _t('Token Key'),
            _t('又拍云 CDN Token 防盗链密钥（仅在开启 Token 时需要）')
        );
        $form->addInput($tokenKey);

        $tokenTtl = new \Typecho\Widget\Helper\Form\Element\Text(
            'tokenTtl',
            null,
            '600',
            _t('Token 有效期(秒)'),
            _t('默认 600 秒')
        );
        $form->addInput($tokenTtl);

        $thumbStyle = new \Typecho\Widget\Helper\Form\Element\Text(
            'thumbStyle',
            null,
            '',
            _t('图片处理样式'),
            _t('可填自定义版本名（如 !small）或参数片段（如 ?imageView2/2/w/300）。留空则不处理')
        );
        $form->addInput($thumbStyle);

        $transcodeFormat = new \Typecho\Widget\Helper\Form\Element\Select(
            'transcodeFormat',
            [
                '' => _t('不强制'),
                'webp' => 'webp',
                'jpg' => 'jpg',
                'png' => 'png',
                'avif' => 'avif'
            ],
            '',
            _t('图片转码输出格式'),
            _t('对图片 URL 自动追加转码参数（依赖又拍云图片处理能力）。如选择 webp，则优先输出 webp。')
        );
        $form->addInput($transcodeFormat);
    }

    public static function personalConfig(Form $form)
    {
        // 暂不提供个人配置
    }

    private static function getOptions(): \Typecho\Config
    {
        return \Typecho\Widget::widget('Widget_Options')->plugin('TyUpyun');
    }

    private static function getClient(): TyUpyun_UpyunClient
    {
        $opt = self::getOptions();
        return new TyUpyun_UpyunClient($opt->bucket, $opt->operator, $opt->password);
    }

    private static function remotePathFromTypechoPath(string $typechoPath): string
    {
        // Typecho 默认附件 path 类似：/usr/uploads/YYYY/MM/filename.ext
        // 我们存到又拍云：{pathPrefix}/YYYY/MM/filename.ext
        $opt = self::getOptions();
        $prefix = rtrim($opt->pathPrefix ?: '/uploads', '/');

        // 取最后的 /YYYY/MM/filename.ext
        $parts = explode('/uploads', $typechoPath, 2);
        $suffix = count($parts) === 2 ? $parts[1] : $typechoPath;
        $suffix = '/' . ltrim($suffix, '/');
        return $prefix . $suffix;
    }

    public static function uploadHandle(array $file)
    {
        // 复制核心默认逻辑：生成安全扩展名、校验类型、按年月生成相对 path
        if (empty($file['name'])) {
            return false;
        }

        $name = $file['name'];
        $ext = self::getSafeName($name);

        if (!\Widget\Upload::checkFileType($ext)) {
            return false;
        }

        $date = new \Typecho\Date();
        $fileName = sprintf('%u', crc32(uniqid())) . '.' . $ext;
        $typechoPath = (defined('__TYPECHO_UPLOAD_DIR__') ? __TYPECHO_UPLOAD_DIR__ : \Widget\Upload::UPLOAD_DIR)
            . '/' . $date->year . '/' . $date->month . '/' . $fileName;

        // 读出内容
        if (isset($file['tmp_name'])) {
            $content = file_get_contents($file['tmp_name']);
        } elseif (isset($file['bytes'])) {
            $content = $file['bytes'];
        } elseif (isset($file['bits'])) {
            $content = $file['bits'];
        } else {
            return false;
        }

        if ($content === false) {
            return false;
        }

        $remotePath = self::remotePathFromTypechoPath($typechoPath);
        $mime = 'application/octet-stream';

        $resp = self::getClient()->put($remotePath, $content, $mime);
        if ((int)$resp['status'] !== 200) {
            return false;
        }

        $size = $file['size'] ?? strlen($content);

        return [
            'name' => $name,
            'path' => $typechoPath,
            'size' => $size,
            'type' => $ext,
            'mime' => $mime
        ];
    }

    public static function modifyHandle(array $content, array $file)
    {
        // 默认策略：覆盖同一路径（远端也覆盖 PUT）
        if (empty($file['name'])) {
            return false;
        }

        $name = $file['name'];
        $ext = self::getSafeName($name);

        if ($content['attachment']->type != $ext) {
            return false;
        }

        $typechoPath = $content['attachment']->path;

        if (isset($file['tmp_name'])) {
            $body = file_get_contents($file['tmp_name']);
        } elseif (isset($file['bytes'])) {
            $body = $file['bytes'];
        } elseif (isset($file['bits'])) {
            $body = $file['bits'];
        } else {
            return false;
        }

        if ($body === false) {
            return false;
        }

        $remotePath = self::remotePathFromTypechoPath($typechoPath);
        $mime = $content['attachment']->mime ?: 'application/octet-stream';

        $resp = self::getClient()->put($remotePath, $body, $mime);
        if ((int)$resp['status'] !== 200) {
            return false;
        }

        $size = $file['size'] ?? strlen($body);

        return [
            'name' => $content['attachment']->name,
            'path' => $typechoPath,
            'size' => $size,
            'type' => $content['attachment']->type,
            'mime' => $mime
        ];
    }

    public static function deleteHandle(array $content): bool
    {
        $typechoPath = $content['attachment']->path;
        $remotePath = self::remotePathFromTypechoPath($typechoPath);
        $resp = self::getClient()->delete($remotePath);

        // 又拍云删除成功 200；如果文件不存在也可能返回 404，这里按“删除完成”处理
        return in_array((int)$resp['status'], [200, 404], true);
    }

    public static function attachmentHandle(\Typecho\Config $attachment): string
    {
        $opt = self::getOptions();
        $cdn = trim((string)($opt->cdnDomain ?? ''));

        // 不配置 CDN 就走系统默认
        if ($cdn === '') {
            $options = \Widget\Options::alloc();
            return \Typecho\Common::url(
                $attachment->path,
                defined('__TYPECHO_UPLOAD_URL__') ? __TYPECHO_UPLOAD_URL__ : $options->siteUrl
            );
        }

        // 将 Typecho path 映射到又拍云对象路径
        $remotePath = self::remotePathFromTypechoPath($attachment->path);
        $url = TyUpyun_Url::join($cdn, $remotePath);

        // 图片处理（仅对图片类型生效）
        $thumb = trim((string)($opt->thumbStyle ?? ''));
        if ($thumb !== '' && !empty($attachment->isImage)) {
            // 允许填写 !style 或 ?query
            if ($thumb[0] === '!' || $thumb[0] === '?') {
                $url .= $thumb;
            } else {
                // 兜底：当作 !style
                $url .= '!' . $thumb;
            }
        }

        // 图片转码输出格式（仅对图片类型生效）
        $fmt = strtolower(trim((string)($opt->transcodeFormat ?? '')));
        if ($fmt !== '' && !empty($attachment->isImage)) {
            // 兼容两种常见配置形态：
            // 1) 你填写的是 ?imageView2/... 这类 query 参数，我们追加 format/webp
            // 2) 你填写的是 !style 版本名，通常也可再追加 query 参数做格式转换（具体取决于又拍云配置）
            // 这里采用更通用的“追加 query 参数”的方式。
            $url = TyUpyun_Url::addQuery($url, ['format' => $fmt]);
        }

        // Token 防盗链
        if ((string)($opt->enableToken ?? '0') === '1') {
            $key = (string)($opt->tokenKey ?? '');
            $ttl = (int)($opt->tokenTtl ?? 600);
            if ($key !== '' && $ttl > 0) {
                $etime = time() + $ttl;
                // Token 只签 path，不含域名与 query
                $token = TyUpyun_Url::makeToken($key, $remotePath, $etime);
                $url = TyUpyun_Url::addQuery($url, ['_upt' => $token]);
            }
        }

        return $url;
    }

    private static function getSafeName(string &$name): string
    {
        // 复制自核心 Upload::getSafeName（私有方法无法直接调用）
        $name = str_replace(['"', '<', '>'], '', $name);
        $name = str_replace('\\', '/', $name);
        $name = false === strpos($name, '/') ? ('a' . $name) : str_replace('/', '/a', $name);
        $info = pathinfo($name);
        $name = substr($info['basename'], 1);

        return isset($info['extension']) ? strtolower($info['extension']) : '';
    }
}
