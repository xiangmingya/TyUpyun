<?php

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class TyUpyun_UpyunClient
{
    private string $bucket;
    private string $operator;
    private string $password;
    private string $apiDomain;

    public function __construct(string $bucket, string $operator, string $password, string $apiDomain = 'v0.api.upyun.com')
    {
        $this->bucket = $bucket;
        $this->operator = $operator;
        $this->password = $password;
        $this->apiDomain = $apiDomain;
    }

    /**
     * 生成又拍云 REST API Authorization 签名
     * signature = MD5(METHOD&PATH&DATE&CONTENT-LENGTH&MD5(password))
     */
    private function sign(string $method, string $path, string $date, int $contentLength, string $contentMd5 = ''): string
    {
        $pwdMd5 = md5($this->password);
        $plain = strtoupper($method) . '&' . $path . '&' . $date . '&' . $contentLength . '&' . $pwdMd5;
        return md5($plain);
    }

    private function request(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $url = 'https://' . $this->apiDomain . $path;

        $date = gmdate('D, d M Y H:i:s') . ' GMT';
        $contentLength = $body === null ? 0 : strlen($body);

        $signature = $this->sign($method, $path, $date, $contentLength);
        $auth = 'UPYUN ' . $this->operator . ':' . $signature;

        $baseHeaders = [
            'Authorization: ' . $auth,
            'Date: ' . $date,
            'Content-Length: ' . $contentLength,
        ];

        $allHeaders = array_merge($baseHeaders, $headers);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $allHeaders);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $respBody = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => $respBody,
            'error' => $err,
        ];
    }

    public function put(string $remotePath, string $content, string $contentType = 'application/octet-stream'): array
    {
        $path = '/' . $this->bucket . $remotePath;
        return $this->request('PUT', $path, $content, [
            'Content-Type: ' . $contentType,
        ]);
    }

    public function delete(string $remotePath): array
    {
        $path = '/' . $this->bucket . $remotePath;
        return $this->request('DELETE', $path, null);
    }
}
