<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Config;

/**
 * 图片处理：类型校验 → 压缩 → 算 hash → 塞首字节破坏魔数
 *
 * 注意：所有 hash 都基于"干净内容"（破坏魔数之前）计算。
 */
class ImageProcessor
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = Config::get('imagebed', []);
    }

    /**
     * 校验扩展名是否在白名单
     */
    public function validateExt(string $ext): bool
    {
        $ext = strtolower(ltrim($ext, '.'));
        return in_array($ext, $this->cfg['allowed_exts'] ?? [], true);
    }

    public function mimeOf(string $ext): string
    {
        $ext = strtolower(ltrim($ext, '.'));
        return $this->cfg['ext_mime'][$ext] ?? 'application/octet-stream';
    }

    /**
     * 处理上传的临时文件，返回干净内容及其元信息
     *
     * @return array{data:string,hash:string,size:int,width:int,height:int,ext:string,mime:string}
     */
    public function process(string $tmpPath, string $ext): array
    {
        $ext = strtolower(ltrim($ext, '.'));
        $maxWidth = (int) ($this->cfg['max_width'] ?? 1080);
        $maxSize  = (int) ($this->cfg['max_size'] ?? 5 * 1024 * 1024);

        // 先尝试压缩，得到干净二进制
        if (extension_loaded('imagick')) {
            [$data, $width, $height] = $this->compressWithImagick($tmpPath, $ext, $maxWidth);
        } else {
            [$data, $width, $height] = $this->compressWithGd($tmpPath, $ext, $maxWidth);
        }

        $size = strlen($data);
        if ($size > $maxSize) {
            throw new \RuntimeException('压缩后体积仍超过 ' . round($maxSize / 1024 / 1024, 1) . 'MB，已拒绝上传');
        }

        return [
            'data'   => $data,
            'hash'   => md5($data),
            'size'   => $size,
            'width'  => $width,
            'height' => $height,
            'ext'    => $ext,
            'mime'   => $this->mimeOf($ext),
        ];
    }

    /**
     * Imagick 压缩
     */
    private function compressWithImagick(string $tmpPath, string $ext, int $maxWidth): array
    {
        try {
            $im = new \Imagick($tmpPath);
            // 动图保留所有帧
            if ($ext === 'gif') {
                $im = $im->coalesceImages();
            }

            $needResize = false;
            $firstW = $im->getImageWidth();
            if ($firstW > $maxWidth) {
                $needResize = true;
            }

            foreach ($im as $frame) {
                if ($needResize) {
                    $frame->resizeImage($maxWidth, 0, \Imagick::FILTER_LANCZOS, 1);
                }
                $frame->stripImage(); // 去除 EXIF/元数据
            }

            $im->setImageFormat($ext === 'jpg' ? 'jpeg' : $ext);
            $this->applyQuality($im, $ext);

            $data = $ext === 'gif' ? $im->getImagesBlob() : $im->getImageBlob();
            $width  = $needResize ? $maxWidth : $firstW;
            $height = (int) round($width * ($im->getImageHeight() / max(1, $im->getImageWidth())));

            $im->clear();
            return [$data, $width, $height];
        } catch (\Throwable $e) {
            // Imagick 解析失败 → 退回原图（仍走后续大小校验）
            return [$this->readRaw($tmpPath), 0, 0];
        }
    }

    private function applyQuality(\Imagick $im, string $ext): void
    {
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                $im->setImageCompression(\Imagick::COMPRESSION_JPEG);
                $im->setImageCompressionQuality(82);
                break;
            case 'png':
                $im->setImageCompressionQuality(9); // 0-9 zlib 级别
                break;
            case 'webp':
                $im->setImageCompressionQuality(82);
                break;
        }
    }

    /**
     * GD 压缩（无 Imagick 时退路；不支持动图帧，GIF 直接读原图）
     */
    private function compressWithGd(string $tmpPath, string $ext, int $maxWidth): array
    {
        if (!function_exists('gd_info')) {
            return [$this->readRaw($tmpPath), 0, 0];
        }

        try {
            switch ($ext) {
                case 'jpg':
                case 'jpeg':
                    $src = imagecreatefromjpeg($tmpPath);
                    break;
                case 'png':
                    $src = imagecreatefrompng($tmpPath);
                    break;
                case 'gif':
                    // GD 不保留动图帧，GIF 直接读原图
                    return [$this->readRaw($tmpPath), 0, 0];
                case 'webp':
                    $src = imagecreatefromwebp($tmpPath);
                    break;
                default:
                    return [$this->readRaw($tmpPath), 0, 0];
            }
            if (!$src) {
                return [$this->readRaw($tmpPath), 0, 0];
            }

            $origW = imagesx($src);
            $origH = imagesy($src);
            if ($origW > $maxWidth) {
                $newW = $maxWidth;
                $newH = (int) round($origH * ($maxWidth / $origW));
            } else {
                $newW = $origW;
                $newH = $origH;
            }

            $dst = imagecreatetruecolor($newW, $newH);
            // PNG/WebP 保留透明
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

            ob_start();
            switch ($ext) {
                case 'jpg':
                case 'jpeg':
                    imagejpeg($dst, null, 82);
                    break;
                case 'png':
                    imagepng($dst, null, 9);
                    break;
                case 'webp':
                    imagewebp($dst, null, 82);
                    break;
            }
            $data = (string) ob_get_clean();

            imagedestroy($src);
            imagedestroy($dst);
            return [$data, $newW, $newH];
        } catch (\Throwable $e) {
            return [$this->readRaw($tmpPath), 0, 0];
        }
    }

    private function readRaw(string $tmpPath): string
    {
        $data = @file_get_contents($tmpPath);
        return $data === false ? '' : $data;
    }

    // ===== 反直链：破坏 / 还原 =====

    /**
     * 在干净内容开头塞字节，破坏魔数
     */
    public function obfuscate(string $cleanData): string
    {
        $prefix = str_repeat(
            $this->cfg['prefix_byte'] ?? "\x00",
            (int) ($this->cfg['prefix_bytes'] ?? 1)
        );
        return $prefix . $cleanData;
    }

    /**
     * 切掉开头塞的字节，还原干净内容（备份/回传用）
     */
    public function deobfuscate(string $data): string
    {
        $n = (int) ($this->cfg['prefix_bytes'] ?? 1);
        return substr($data, $n);
    }

    /**
     * 生成相对路径：YYYY/MM/DD/<hash前12位>.<ext>
     */
    public function buildRelPath(string $hash, string $ext): string
    {
        [$y, $m, $d] = explode('-', date('Y-m-d'));
        $name = substr($hash, 0, 12) . '.' . $ext;
        return $y . '/' . $m . '/' . $d . '/' . $name;
    }
}
