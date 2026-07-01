'use strict';
// 图床备份客户端 —— 主进程

const { app, BrowserWindow, ipcMain, dialog } = require('electron');
const path = require('path');
const config = require('./lib/config');
const backupLib = require('./lib/backup');

let win;

function createWindow() {
  win = new BrowserWindow({
    width: 820,
    height: 720,
    title: '图床备份客户端',
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
    },
  });

  win.loadFile('index.html');
}

function send(channel, payload) {
  if (win && !win.isDestroyed()) win.webContents.send(channel, payload);
}

app.whenReady().then(() => {
  createWindow();
  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow();
  });
});

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit();
});

// ===== IPC：配置 =====
ipcMain.handle('config:get', () => config.load());

ipcMain.handle('config:save', (_e, partial) => config.save(partial || {}));

// ===== IPC：选择备份目录 =====
ipcMain.handle('dialog:pickBackupDir', async () => {
  const result = await dialog.showOpenDialog(win, {
    title: '选择备份根目录',
    properties: ['openDirectory'],
  });
  if (result.canceled || !result.filePaths.length) return null;
  return result.filePaths[0];
});

// ===== IPC：选择要回传的文件（默认从备份根目录选）=====
ipcMain.handle('dialog:pickRestoreFile', async () => {
  const cfg = config.load();
  const result = await dialog.showOpenDialog(win, {
    title: '选择要回传的文件',
    defaultPath: cfg.backupRoot || undefined,
    properties: ['openFile'],
  });
  if (result.canceled || !result.filePaths.length) return null;
  const absPath = result.filePaths[0];

  // 推算 rel_path：相对备份根目录的路径（与服务器一致）
  let relPath = '';
  if (cfg.backupRoot) {
    const root = path.resolve(cfg.backupRoot);
    const rel = path.relative(root, path.resolve(absPath));
    relPath = rel.split(path.sep).join('/'); // 统一成正斜杠
  }
  return { absPath, relPath };
});

// ===== IPC：执行备份（进度通过 backup:progress 推送）=====
ipcMain.handle('backup:run', async () => {
  const cfg = config.load();
  try {
    const summary = await backupLib.runBackup(cfg, (msg) => send('backup:progress', msg));
    return { ok: true, summary };
  } catch (e) {
    send('backup:progress', '错误：' + e.message);
    return { ok: false, error: e.message };
  }
});

// ===== IPC：一键回传单个文件 =====
ipcMain.handle('restore:run', async (_e, { absPath, relPath }) => {
  const cfg = config.load();
  try {
    send('restore:progress', '回传中：' + relPath);
    const data = await backupLib.restoreOne(cfg, absPath, relPath);
    send('restore:progress', '✓ 已回传：' + (data && data.url ? data.url : relPath));
    return { ok: true, data };
  } catch (e) {
    send('restore:progress', '✗ 回传失败：' + e.message);
    return { ok: false, error: e.message };
  }
});
