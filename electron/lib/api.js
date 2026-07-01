'use strict';
// HTTP 客户端：与服务端 /api/* 交互。
// 依赖 Node 18+ 全局 fetch / FormData / Blob（Electron 28+）。

function base(apiBase) {
  return String(apiBase || '').replace(/\/+$/, '');
}

function errFrom(res, body) {
  let msg = 'HTTP ' + res.status;
  try {
    const j = typeof body === 'string' ? JSON.parse(body) : body;
    if (j && j.message) msg = j.message;
  } catch (_) {}
  return new Error(msg);
}

/**
 * 拉取待备份列表
 * @returns {Promise<Array>} items
 */
async function listPending(apiBase, token) {
  const res = await fetch(base(apiBase) + '/api/backup/list', {
    headers: { 'X-Api-Token': token },
  });
  const text = await res.text();
  if (!res.ok) throw errFrom(res, text);
  const json = JSON.parse(text);
  if (json.code !== 0) throw new Error(json.message || '拉取失败');
  return (json.data && json.data.items) || [];
}

/**
 * 下载图片（落盘为「破坏魔数后」的字节，未切首字节）
 * @returns {Promise<Buffer>}
 */
async function downloadBytes(apiBase, relPath) {
  const url = base(apiBase) + '/' + relPath.split('/').map(encodeURIComponent).join('/');
  const res = await fetch(url);
  if (!res.ok) throw errFrom(res, await res.text());
  const ab = await res.arrayBuffer();
  return Buffer.from(ab);
}

/**
 * 上报已备份
 */
async function reportDone(apiBase, token, { rel_path, hash, backup_drive, backup_path }) {
  const body = new URLSearchParams();
  body.set('rel_path', rel_path);
  body.set('hash', hash || '');
  if (backup_drive) body.set('backup_drive', backup_drive);
  if (backup_path) body.set('backup_path', backup_path);

  const res = await fetch(base(apiBase) + '/api/backup/done', {
    method: 'POST',
    headers: { 'X-Api-Token': token, 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body.toString(),
  });
  const text = await res.text();
  if (!res.ok) throw errFrom(res, text);
  const json = JSON.parse(text);
  if (json.code !== 0) throw new Error(json.message || '上报失败');
  return json.data;
}

/**
 * 一键回传：上传本地原样字节（已破坏魔数的版本）+ rel_path，服务端直接落盘
 */
async function restore(apiBase, token, relPath, fileBuffer, originalName) {
  const form = new FormData();
  form.set('rel_path', relPath);
  // 服务器期望 file 字段是真实文件内容（原样字节）
  form.set('file', new Blob([fileBuffer]), originalName || path_base(relPath));

  const res = await fetch(base(apiBase) + '/api/restore', {
    method: 'POST',
    headers: { 'X-Api-Token': token },
    body: form,
  });
  const text = await res.text();
  if (!res.ok) throw errFrom(res, text);
  const json = JSON.parse(text);
  if (json.code !== 0) throw new Error(json.message || '回传失败');
  return json.data;
}

function path_base(p) {
  const parts = String(p).split(/[\\/]/);
  return parts[parts.length - 1] || 'file.bin';
}

module.exports = { listPending, downloadBytes, reportDone, restore };
