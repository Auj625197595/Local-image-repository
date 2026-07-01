'use strict';
// preload：通过 contextBridge 暴露受控的 API 给渲染进程

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('api', {
  config: {
    get: () => ipcRenderer.invoke('config:get'),
    save: (partial) => ipcRenderer.invoke('config:save', partial),
  },
  pickBackupDir: () => ipcRenderer.invoke('dialog:pickBackupDir'),
  pickRestoreFile: () => ipcRenderer.invoke('dialog:pickRestoreFile'),
  runBackup: () => ipcRenderer.invoke('backup:run'),
  runRestore: (absPath, relPath) => ipcRenderer.invoke('restore:run', { absPath, relPath }),
  on: (channel, cb) => {
    const valid = ['backup:progress', 'restore:progress'];
    if (valid.includes(channel)) {
      const listener = (_e, payload) => cb(payload);
      ipcRenderer.on(channel, listener);
      return () => ipcRenderer.removeListener(channel, listener);
    }
  },
});
