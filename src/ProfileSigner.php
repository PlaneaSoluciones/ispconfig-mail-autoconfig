<?php

declare(strict_types=1);

namespace MailAutoconfig;

use RuntimeException;

/**
 * Signs a configuration profile (CMS/PKCS#7, DER) so iOS and macOS show it as verified.
 * Optional: unsigned profiles install too, flagged as "Not Verified".
 */
final class ProfileSigner
{
    public function __construct(
        private readonly string $certPath,
        private readonly string $keyPath,
        private readonly ?string $chainPath = null,
    ) {
    }

    public function sign(string $profile): string
    {
        foreach (array_filter([$this->certPath, $this->keyPath, $this->chainPath]) as $file) {
            if (!is_readable($file)) {
                throw new RuntimeException("Not readable: $file");
            }
        }
        $tmp = sys_get_temp_dir();
        $in = tempnam($tmp, 'mcin');
        $out = tempnam($tmp, 'mcout');
        if ($in === false || $out === false) {
            throw new RuntimeException('Cannot create temporary files');
        }
        try {
            file_put_contents($in, $profile);
            $ok = openssl_pkcs7_sign(
                $in,
                $out,
                'file://' . $this->certPath,
                'file://' . $this->keyPath,
                [],
                PKCS7_BINARY,
                $this->chainPath,
            );
            if (!$ok) {
                throw new RuntimeException('openssl_pkcs7_sign failed: ' . (string) openssl_error_string());
            }
            return self::smimeToDer((string) file_get_contents($out));
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    /**
     * openssl_pkcs7_sign writes S/MIME (headers + base64); Apple wants the raw DER.
     */
    private static function smimeToDer(string $smime): string
    {
        $parts = preg_split("/\r?\n\r?\n/", $smime, 2);
        $body = is_array($parts) && isset($parts[1]) ? $parts[1] : '';
        $der = base64_decode(preg_replace('/\s+/', '', $body) ?? '', true);
        if ($der === false || $der === '') {
            throw new RuntimeException('Unexpected output from openssl_pkcs7_sign');
        }
        return $der;
    }
}
