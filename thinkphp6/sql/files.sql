-- 图床 files 表
-- 字符集 utf8mb4

CREATE TABLE IF NOT EXISTS `t_files` (
  `id`             BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `storage_name`   VARCHAR(64)       NOT NULL DEFAULT ''        COMMENT '存储名（hash前缀+扩展名，防冲突）',
  `original_name`  VARCHAR(255)      NOT NULL DEFAULT ''        COMMENT '原始文件名',
  `hash`           CHAR(32)          NOT NULL DEFAULT ''        COMMENT '干净内容（破坏魔数之前）的 MD5',
  `mime_type`      VARCHAR(64)       NOT NULL DEFAULT ''        COMMENT 'MIME 类型',
  `ext`            VARCHAR(16)       NOT NULL DEFAULT ''        COMMENT '扩展名（小写，无点）',
  `size`           INT UNSIGNED      NOT NULL DEFAULT 0         COMMENT '文件大小（字节，破坏后的落盘大小）',
  `width`          INT UNSIGNED      NOT NULL DEFAULT 0         COMMENT '宽',
  `height`         INT UNSIGNED      NOT NULL DEFAULT 0         COMMENT '高',
  `rel_path`       VARCHAR(255)      NOT NULL DEFAULT ''        COMMENT '相对路径 2026/07/01/xxxx.jpg',
  `status`         VARCHAR(24)       NOT NULL DEFAULT 'active'  COMMENT '状态：active=可用 / deleted=已从服务器删除（可回传复活）。备份与否看 backup_at',
  `last_access_at` DATETIME          NULL DEFAULT NULL          COMMENT '最后访问时间（CDN 近似）',
  `access_count`   INT UNSIGNED      NOT NULL DEFAULT 0         COMMENT '访问次数（CDN 近似）',
  `backup_drive`   VARCHAR(16)       NOT NULL DEFAULT ''        COMMENT '客户端备份盘符',
  `backup_path`    VARCHAR(512)      NOT NULL DEFAULT ''        COMMENT '客户端备份绝对路径',
  `backup_at`      DATETIME          NULL DEFAULT NULL          COMMENT '备份完成时间',
  `deleted_at`     DATETIME          NULL DEFAULT NULL          COMMENT '服务器删除时间',
  `notified`       TINYINT(1)        NOT NULL DEFAULT 0         COMMENT '是否已发清理邮件',
  `created_at`     DATETIME          NULL DEFAULT NULL          COMMENT '创建时间',
  `updated_at`     DATETIME          NULL DEFAULT NULL          COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rel_path` (`rel_path`),
  KEY `idx_hash` (`hash`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`),
  KEY `idx_last_access` (`last_access_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='图床文件元数据';
