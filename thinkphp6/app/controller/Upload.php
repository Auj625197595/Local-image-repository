<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use app\model\File as FileModel;
use app\service\Cdn;
use app\service\ImageProcessor;
use app\service\Storage;
use think\db\exception\PDOException;

/**
 * 上传：类型校验 → 压缩 → MD5 去重 → 塞首字节 → 入库 → 返回带 CDN 的链接
 */
class Upload extends BaseController
{
    public function index()
    {
        $file = $this->request->file('file');
        if (!$file) {
            return json_err('未收到上传文件（字段名应为 file）');
        }

        // 1. 类型白名单校验
        $proc = new ImageProcessor();
        $ext  = strtolower($file->getOriginalExtension());
        if (!$proc->validateExt($ext)) {
            return json_err('不支持的文件类型：' . $ext);
        }

        // 2. 压缩 + 算 hash（基于干净内容）+ 体积校验
        try {
            $info = $proc->process($file->getPathname(), $ext);
        } catch (\Throwable $e) {
            return json_err($e->getMessage());
        }
        if ($info['size'] === 0) {
            return json_err('图片解析失败');
        }

        $cdn     = new Cdn();
        $storage = new Storage();

        // 3. MD5 去重：同图优先直接返回之前的图片
        $exists = FileModel::findByHash($info['hash']);
        if ($exists && $exists->status === FileModel::STATUS_ACTIVE) {
            if ($storage->exists($exists->rel_path)) {
                return $this->dedupResponse($exists, $cdn, '命中去重，返回旧链接');
            }

            // 记录还在但物理文件丢了，补写后继续返回同一个旧链接。
            $storage->writeObfuscated($exists->rel_path, $info['data']);
            $exists->save([
                'storage_name'  => basename($exists->rel_path),
                'original_name' => $file->getOriginalName(),
                'mime_type'     => $info['mime'],
                'ext'           => $info['ext'],
                'size'          => strlen($proc->obfuscate($info['data'])),
                'width'         => $info['width'],
                'height'        => $info['height'],
                'deleted_at'    => null,
                'notified'      => 0,
            ]);
            $cdn->purgeRelPaths([$exists->rel_path]);
            return $this->dedupResponse($exists->refresh(), $cdn, '命中去重，已补写旧文件');
        }

        if ($exists && $exists->status === FileModel::STATUS_DELETED) {
            $storage->writeObfuscated($exists->rel_path, $info['data']);
            $exists->save([
                'storage_name'  => basename($exists->rel_path),
                'original_name' => $file->getOriginalName(),
                'mime_type'     => $info['mime'],
                'ext'           => $info['ext'],
                'size'          => strlen($proc->obfuscate($info['data'])),
                'width'         => $info['width'],
                'height'        => $info['height'],
                'status'        => FileModel::STATUS_ACTIVE,
                'backup_drive'  => null,
                'backup_path'   => null,
                'backup_at'     => null,
                'deleted_at'    => null,
                'notified'      => 0,
            ]);

            $cdn->purgeRelPaths([$exists->rel_path]);

            return json_ok([
                'dedup'     => true,
                'restored'  => true,
                'id'        => $exists->id,
                'url'       => $cdn->urlOf($exists->rel_path),
                'rel_path'  => $exists->rel_path,
                'hash'      => $exists->hash,
                'mime_type' => $info['mime'],
                'size'      => $exists->size,
                'width'     => $info['width'],
                'height'    => $info['height'],
            ], '命中已删除记录，已复活原链接');
        }

        // 4. 先入库占位，再落盘；并发重复上传时回查已有记录兜底
        $relPath = $proc->buildRelPath($info['hash'], $info['ext']);
        $size    = strlen($proc->obfuscate($info['data']));
        $row     = null;
        for ($i = 0; $i < 3; $i++) {
            try {
                $row = FileModel::create([
                    'storage_name'  => basename($relPath),
                    'original_name' => $file->getOriginalName(),
                    'hash'          => $info['hash'],
                    'mime_type'     => $info['mime'],
                    'ext'           => $info['ext'],
                    'size'          => $size,
                    'width'         => $info['width'],
                    'height'        => $info['height'],
                    'rel_path'      => $relPath,
                    'status'        => FileModel::STATUS_ACTIVE,
                    'access_count'  => 0,
                    'notified'      => 0,
                ]);
                break;
            } catch (PDOException $e) {
                if (!$this->isDuplicateKey($e)) {
                    throw $e;
                }

                $concurrent = FileModel::findByHash($info['hash']);
                if ($concurrent && $concurrent->status === FileModel::STATUS_ACTIVE) {
                    return $this->dedupResponse($concurrent, $cdn, '命中并发去重，返回旧链接');
                }

                $relExists = FileModel::findByRelPath($relPath);
                if ($relExists && strcasecmp($relExists->hash, $info['hash']) === 0) {
                    if ($relExists->status === FileModel::STATUS_ACTIVE) {
                        return $this->dedupResponse($relExists, $cdn, '命中路径并发冲突，返回旧链接');
                    }

                    return json_err('同图记录状态异常，请稍后重试');
                }

                // 极小概率不同图片首 12 位 hash 撞名，换个文件名重试。
                $relPath = $proc->buildRelPath($info['hash'] . bin2hex(random_bytes(2)), $info['ext']);
            }
        }
        if (!$row) {
            return json_err('上传冲突，请重试');
        }

        // 5. 落盘（破坏魔数）
        try {
            $storage->writeObfuscated($relPath, $info['data']);
        } catch (\Throwable $e) {
            $row->delete();
            throw $e;
        }

        // 6. 返回 CDN 链接
        return json_ok([
            'dedup'     => false,
            'id'        => $row->id,
            'url'       => $cdn->urlOf($relPath),
            'rel_path'  => $relPath,
            'hash'      => $info['hash'],
            'mime_type' => $info['mime'],
            'size'      => $row->size,
            'width'     => $info['width'],
            'height'    => $info['height'],
        ], '上传成功');
    }

    private function dedupResponse(FileModel $row, Cdn $cdn, string $message)
    {
        return json_ok([
            'dedup'     => true,
            'id'        => $row->id,
            'url'       => $cdn->urlOf($row->rel_path),
            'rel_path'  => $row->rel_path,
            'hash'      => $row->hash,
            'mime_type' => $row->mime_type,
            'size'      => $row->size,
            'width'     => $row->width,
            'height'    => $row->height,
        ], $message);
    }

    private function isDuplicateKey(\Throwable $e): bool
    {
        $message = $e->getMessage();
        return str_contains($message, '1062') || str_contains($message, 'Duplicate entry');
    }
}
