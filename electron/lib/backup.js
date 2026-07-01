'use strict';
// 备份核心：下载（原样字节）→ 内存切首字节仅用于 hash 校验 → 按服务器一致路径原样落盘 → 上报

const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const api = require('./api');

function md5(buf) {
  return crypto.createHash('md5').update(buf).digest('hex');
}

/**
 * 备份单个文件
 * 本地存的是「裂开的」原样字节（与服务端落盘一致），不做任何加解密。
 */
async function backupOne(cfg, item) {
  const relPath = item.rel_path;
  if (!relPath) throw new Error('缺少 rel_path');

  // 1. 下载（破坏魔数后的原样字节）
  const obf = await api.downloadBytes(cfg.apiBase, relPath);

  // 2. hash 校验：对「干净内容」算 MD5（仅内存里切首字节，落盘仍写原样）
  const prefix = Number(cfg.prefix) > 0 ? Number(cfg.prefix) : 0;
  const clean = prefix > 0 ? obf.slice(prefix) : obf;
  const hash = md5(clean);
  if (item.hash && hash.toLowerCase() !== String(item.hash).toLowerCase()) {
    throw new Error('hash 不一致，跳过：' + relPath);
  }

  // 3. 按服务器一致路径落盘（直接写「裂开的」原样字节）
  const absPath = path.join(cfg.backupRoot, relPath.split('/').join(path.sep));
  fs.mkdirSync(path.dirname(absPath), { recursive: true });
  fs.writeFileSync(absPath, obf);

  // 4. 上报已备份（hash 是干净内容的，服务端据此校验）
  const backupDrive = parseDrive(cfg.backupRoot);
  await api.reportDone(cfg.apiBase, cfg.token, {
    rel_path: relPath,
    hash: hash,
    backup_drive: backupDrive,
    backup_path: absPath,
  });

  return { relPath, absPath, hash, size: obf.length };
}

/**
 * 执行一轮备份
 * @param {object}   cfg        配置
 * @param {function} onProgress (msg) 日志回调
 */
async function runBackup(cfg, onProgress) {
  onProgress = onProgress || (() => {});
  if (!cfg.apiBase || !cfg.token) throw new Error('请先设置 API 地址和 Token');
  if (!cfg.backupRoot) throw new Error('请先选择备份目录');

  const items = await api.listPending(cfg.apiBase, cfg.token);
  onProgress(`待备份：${items.length} 个`);

  let ok = 0;
  let fail = 0;
  let i = 0;
  for (const item of items) {
    i++;
    try {
      const r = await backupOne(cfg, item);
      ok++;
      onProgress(`[${i}/${items.length}] ✓ ${r.relPath}`);
    } catch (e) {
      fail++;
      onProgress(`[${i}/${items.length}] ✗ ${item.rel_path} — ${e.message}`);
    }
  }

  onProgress(`完成：成功 ${ok}，失败 ${fail}`);
  return { total: items.length, ok, fail };
}

/**
 * 一键回传：读取本地原样字节（裂开的）直接上传回服务器，服务端原样落盘
 * @param {string} absPath 本地文件绝对路径
 * @param {string} relPath 对应服务器 rel_path（相对 backupRoot）
 */
async function restoreOne(cfg, absPath, relPath) {
  const obf = fs.readFileSync(absPath);
  return api.restore(cfg.apiBase, cfg.token, relPath, obf, path.basename(absPath));
}

function parseDrive(root) {
  const m = String(root || '').match(/^([A-Za-z]:)/);
  return m ? m[1] : '';
}

module.exports = { backupOne, runBackup, restoreOne, md5 };
