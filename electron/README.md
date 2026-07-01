# 图床备份客户端（Electron）

Windows 桌面端，负责冷备份与一键回传。

## 功能

- 自动下载服务器上 `status=PENDING_BACKUP` 的文件
- **路径与服务器完全一致**：服务器 `2026/07/01/xxxx.jpg` → 本地 `<备份根目录>/2026/07/01/xxxx.jpg`
- 下载后切掉首字节（破坏魔数），本地可直接预览
- 校验 MD5 后上报 `BACKED_UP`
- 可选盘符并记忆（配置保存到用户目录）
- 一键回传：从本地选文件 → 上传 → 服务端再次破坏魔数落盘 + 刷新 CDN

## 运行

```bash
cd electron
npm install
npm start
```

> 依赖 Electron 28+（主进程使用 Node 18 的全局 `fetch` / `FormData` / `Blob`）。

## 使用

1. 填写「API 地址」「API Token」「备份根目录」并保存
   - API 地址即服务端站点根，如 `https://img.example.com`
   - Token = 服务端 `config/imagebed.php` 的 `api_token`
2. 「开始备份」：自动拉取并下载待备份文件
3. 「一键回传」：选择本地备份中的文件（需位于备份根目录下，会自动推算 `rel_path`），点回传

## 路径一致性说明

服务器 `rel_path`（如 `2026/07/01/abcd12345678.jpg`）在本地的落盘位置是
`<备份根目录>/2026/07/01/abcd12345678.jpg`。回传时按相对路径还原成同一个 `rel_path`，
保证来回一致。

## 打包（可选）

```bash
npm run dist     # 用 electron-builder 打包 Windows 安装包（输出 dist/）
```

## 目录结构

```
electron/
├── main.js         主进程：窗口、IPC、对话框
├── preload.js      contextBridge 安全桥
├── index.html      界面
├── renderer.js     渲染逻辑
├── style.css
└── lib/
    ├── config.js   配置持久化（userData/config.json）
    ├── api.js      HTTP：listPending / download / reportDone / restore
    └── backup.js   备份核心：下载→切首字节→落盘→hash 校验→上报
```
