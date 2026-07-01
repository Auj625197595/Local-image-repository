'use strict';
// 配置持久化：API 地址、Token、备份根目录、切掉的首字节数

const { app } = require('electron');
const fs = require('fs');
const path = require('path');

const DEFAULTS = {
  apiBase: '',            // 如 https://img.example.com
  token: '',              // X-Api-Token
  backupRoot: '',         // 本地备份根目录（如 E:\ImageBedBackup），服务器 rel_path 在此之下原样还原
  prefix: 1,              // 服务端开头塞的字节数：仅用于内存里算 hash 校验、拖拽预览切首字节；本地始终原样存储
};

function configPath() {
  return path.join(app.getPath('userData'), 'config.json');
}

function load() {
  try {
    const raw = fs.readFileSync(configPath(), 'utf8');
    return Object.assign({}, DEFAULTS, JSON.parse(raw));
  } catch (e) {
    return Object.assign({}, DEFAULTS);
  }
}

function save(partial) {
  const merged = Object.assign({}, load(), partial);
  fs.mkdirSync(path.dirname(configPath()), { recursive: true });
  fs.writeFileSync(configPath(), JSON.stringify(merged, null, 2), 'utf8');
  return merged;
}

module.exports = { load, save, DEFAULTS };
