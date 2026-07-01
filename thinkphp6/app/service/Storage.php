<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Config;

/**
 * 物理文件读写。文件以「破坏魔数后」的字节落盘。
 */
class Storage
{
    private string $root;

    public function __construct()
    {
        $this->root = (string) (Config::get('imagebed.storage_root') ?? (runtime_path() . 'storage'));
        $this->ensureDir($this->root);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function absolutePath(string $relPath): string
    {
        $relPath = ltrim($relPath, '/\\');
        // 防穿越
        $relPath = str_replace(['..', '\\'], ['', '/'], $relPath);
        return rtrim($this->root, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    }

    public function exists(string $relPath): bool
    {
        return is_file($this->absolutePath($relPath));
    }

    /**
     * 读落盘字节（已破坏魔数的版本）
     */
    public function readRaw(string $relPath): string
    {
        $data = @file_get_contents($this->absolutePath($relPath));
        return $data === false ? '' : $data;
    }

    /**
     * 把干净内容破坏魔数后落盘
     */
    public function writeObfuscated(string $relPath, string $cleanData): void
    {
        $path = $this->absolutePath($relPath);
        $this->ensureDir(dirname($path));
        $obf = (new ImageProcessor())->obfuscate($cleanData);
        file_put_contents($path, $obf);
    }

    /**
     * 直接写原始字节（已是破坏后版本，比如回传时客户端按协议送来的）
     */
    public function writeRaw(string $relPath, string $data): void
    {
        $path = $this->absolutePath($relPath);
        $this->ensureDir(dirname($path));
        file_put_contents($path, $data);
    }

    public function delete(string $relPath): bool
    {
        $path = $this->absolutePath($relPath);
        return is_file($path) ? @unlink($path) : true;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }
}
