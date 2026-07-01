'use strict';
// 渲染进程：通过 window.api（preload 暴露）与主进程交互

const $ = (id) => document.getElementById(id);

const els = {
  apiBase: $('apiBase'),
  token: $('token'),
  backupRoot: $('backupRoot'),
  prefix: $('prefix'),
  save: $('save'),
  saveHint: $('saveHint'),
  pickDir: $('pickDir'),

  runBackup: $('runBackup'),
  backupLog: $('backupLog'),

  restoreAbs: $('restoreAbs'),
  restoreRel: $('restoreRel'),
  pickFile: $('pickFile'),
  runRestore: $('runRestore'),
  restoreLog: $('restoreLog'),
};

// 进度日志
function appendLog(el, msg) {
  el.textContent += msg + '\n';
  el.scrollTop = el.scrollHeight;
}

// 加载配置填充表单
async function loadConfig() {
  const cfg = await window.api.config.get();
  els.apiBase.value = cfg.apiBase || '';
  els.token.value = cfg.token || '';
  els.backupRoot.value = cfg.backupRoot || '';
  els.prefix.value = (cfg.prefix != null ? cfg.prefix : 1);
}

// 保存设置
els.save.addEventListener('click', async () => {
  await window.api.config.save({
    apiBase: els.apiBase.value.trim(),
    token: els.token.value.trim(),
    backupRoot: els.backupRoot.value.trim(),
    prefix: Number(els.prefix.value) || 1,
  });
  els.saveHint.textContent = '已保存 ✓';
  setTimeout(() => (els.saveHint.textContent = ''), 1500);
});

// 选择备份目录
els.pickDir.addEventListener('click', async () => {
  const p = await window.api.pickBackupDir();
  if (p) {
    els.backupRoot.value = p;
    await window.api.config.save({ backupRoot: p });
  }
});

// 备份进度订阅
window.api.on('backup:progress', (msg) => appendLog(els.backupLog, msg));

// 执行备份
els.runBackup.addEventListener('click', async () => {
  els.runBackup.disabled = true;
  els.backupLog.textContent = '';
  appendLog(els.backupLog, '开始备份…');
  const res = await window.api.runBackup();
  els.runBackup.disabled = false;
  if (!res.ok) appendLog(els.backupLog, '失败：' + res.error);
});

// 选择回传文件
els.pickFile.addEventListener('click', async () => {
  const r = await window.api.pickRestoreFile();
  if (!r) return;
  els.restoreAbs.value = r.absPath;
  els.restoreRel.textContent = r.relPath || '(无法推算 rel_path，请确认文件位于备份根目录下)';
});

// 回传进度订阅
window.api.on('restore:progress', (msg) => appendLog(els.restoreLog, msg));

// 执行回传
els.runRestore.addEventListener('click', async () => {
  const absPath = els.restoreAbs.value.trim();
  const rel = els.restoreRel.textContent;
  if (!absPath || rel.startsWith('(')) {
    appendLog(els.restoreLog, '请先选择有效的本地文件');
    return;
  }
  els.runRestore.disabled = true;
  const res = await window.api.runRestore(absPath, rel);
  els.runRestore.disabled = false;
  if (!res.ok) appendLog(els.restoreLog, '失败：' + res.error);
});

// ===== 拖拽预览 =====
const dropzone = $('dropzone');
const preview = $('preview');
const dropHint = dropzone.querySelector('.dropzone-hint');

let objectUrls = [];
function clearPreview() {
  objectUrls.forEach((u) => URL.revokeObjectURL(u));
  objectUrls = [];
  preview.innerHTML = '';
}

async function currentPrefix() {
  const cfg = await window.api.config.get();
  return Number(cfg.prefix) > 0 ? Number(cfg.prefix) : 0;
}

function isImageName(name) {
  return /\.(jpe?g|png|gif|webp|bmp|svg)$/i.test(name || '');
}

// 阻止整窗默认拖放（否则松手会把文件当成 URL 打开）
window.addEventListener('dragover', (e) => e.preventDefault());
window.addEventListener('drop', (e) => e.preventDefault());

dropzone.addEventListener('dragenter', (e) => {
  e.preventDefault();
  dropzone.classList.add('drag');
});
dropzone.addEventListener('dragover', (e) => e.preventDefault());
dropzone.addEventListener('dragleave', (e) => {
  e.preventDefault();
  dropzone.classList.remove('drag');
});

dropzone.addEventListener('drop', async (e) => {
  e.preventDefault();
  dropzone.classList.remove('drag');

  const files = Array.from((e.dataTransfer && e.dataTransfer.files) || []);
  const imgs = files.filter((f) => isImageName(f.name));
  if (!imgs.length) {
    dropHint.textContent = '没有可识别的图片文件（支持 jpg/png/gif/webp/bmp/svg）';
    return;
  }

  clearPreview();
  const prefix = await currentPrefix();
  let shown = 0;
  for (const file of imgs) {
    try {
      const buf = await file.arrayBuffer();
      const clean = prefix > 0 ? buf.slice(prefix) : buf;
      const url = URL.createObjectURL(new Blob([clean]));
      objectUrls.push(url);

      const item = document.createElement('div');
      item.className = 'item';
      const img = document.createElement('img');
      img.src = url;
      img.title = file.name;
      const cap = document.createElement('div');
      cap.className = 'cap';
      cap.textContent = file.name;
      item.appendChild(img);
      item.appendChild(cap);
      preview.appendChild(item);
      shown++;
    } catch (_) {
      // 单张失败跳过，不影响其余
    }
  }
  dropHint.textContent = `已显示 ${shown} 张${prefix > 0 ? `（已切掉 ${prefix} 字节）` : ''}`;
});

loadConfig();
