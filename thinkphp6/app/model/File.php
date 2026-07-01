<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 图床文件元数据
 *
 * @property int    $id
 * @property string $storage_name
 * @property string $original_name
 * @property string $hash
 * @property string $mime_type
 * @property string $ext
 * @property int    $size
 * @property int    $width
 * @property int    $height
 * @property string $rel_path
 * @property string $status
 * @property string $last_access_at
 * @property int    $access_count
 * @property string $backup_drive
 * @property string $backup_path
 * @property string $backup_at
 * @property string $deleted_at
 * @property int    $notified
 * @property string $created_at
 * @property string $updated_at
 */
class File extends Model
{
    // 自动时间戳：datetime 格式，字段名映射到 created_at / updated_at
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime         = 'created_at';
    protected $updateTime         = 'updated_at';

    // 表名 = 前缀 + 'files'（即 t_files），与 sql/files.sql 保持一致
    protected $name = 'files';

    protected $type = [
        'size'         => 'integer',
        'width'        => 'integer',
        'height'       => 'integer',
        'access_count' => 'integer',
        'notified'     => 'integer',
    ];

    // ===== 状态常量 =====
    // 文件只有两个状态：active（可用）/ deleted（已从服务器删除，可被回传复活）。
    // 备份与否不看 status，只看 backup_at：NULL=未备份，非空=已备份。
    public const STATUS_ACTIVE  = 'active';
    public const STATUS_DELETED = 'deleted';

    /**
     * 按干净内容 hash 查重，命中返回模型，否则 null
     */
    public static function findByHash(string $hash): ?static
    {
        return static::where('hash', $hash)->find() ?: null;
    }

    /**
     * 按 rel_path 查找
     */
    public static function findByRelPath(string $relPath): ?static
    {
        return static::where('rel_path', $relPath)->find() ?: null;
    }
}
