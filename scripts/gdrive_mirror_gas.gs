/**
 * gdrive_mirror_gas.gs — Google Apps Script Web App Bridge untuk Mirror Google Drive.
 *
 * Cara Deploy:
 * 1. Buka https://script.google.com -> New Project.
 * 2. Tempel seluruh isi file ini.
 * 3. Ubah MIRROR_SECRET menjadi string acak yang kuat (sama dengan gas_secret di storage_config.php).
 * 4. Deploy -> New deployment -> Type: Web app.
 *    - Execute as: Me
 *    - Who has access: Anyone
 * 5. Salin Web App URL ke storage_config.php ('gas_url').
 */

const MIRROR_SECRET = 'GANTI_DENGAN_SECRET_ACAK_MIN_32_KARAKTER';
const ROOT_FOLDER_NAME = 'UKMI_POLMED_MIRROR';

function doPost(e) {
  try {
    const raw = (e && e.postData && e.postData.contents) ? e.postData.contents : '{}';
    const data = JSON.parse(raw);

    if (!data || data.secret !== MIRROR_SECRET) {
      return jsonOut({ ok: false, error: 'unauthorized' });
    }

    const action = String(data.action || '');
    const root = getOrCreateRootFolder();

    if (action === 'ping') {
      return jsonOut({
        ok: true,
        folder_id: root.getId(),
        folder_name: root.getName(),
        ts: new Date().toISOString()
      });
    }

    if (action === 'put') {
      const res = putSingleItem(root, data);
      return jsonOut(res);
    }

    if (action === 'put_batch') {
      const items = Array.isArray(data.items) ? data.items : [];
      const results = items.map(function (item) {
        try {
          return putSingleItem(root, item);
        } catch (err) {
          return { ok: false, key: item && item.key ? item.key : '', error: String(err) };
        }
      });
      return jsonOut({ ok: true, results: results });
    }

    if (action === 'get') {
      const file = findTargetFile(root, data.file_id || '', data.key || '');
      if (!file) {
        return jsonOut({ ok: false, error: 'not_found' });
      }
      const blob = file.getBlob();
      return jsonOut({
        ok: true,
        file_id: file.getId(),
        mime: blob.getContentType() || 'application/octet-stream',
        size: file.getSize(),
        content_b64: Utilities.base64Encode(blob.getBytes())
      });
    }

    if (action === 'delete') {
      const file = findTargetFile(root, data.file_id || '', data.key || '');
      if (!file) {
        return jsonOut({ ok: true, deleted: false, reason: 'not_found' });
      }
      file.setTrashed(true);
      return jsonOut({ ok: true, deleted: true, file_id: file.getId() });
    }

    if (action === 'tg_put') {
      return jsonOut(tgProxyPut(data));
    }

    if (action === 'tg_get') {
      return jsonOut(tgProxyGet(data));
    }

    if (action === 'tg_delete') {
      return jsonOut(tgProxyDelete(data));
    }

    return jsonOut({ ok: false, error: 'unknown_action' });
  } catch (err) {
    return jsonOut({ ok: false, error: String(err) });
  }
}

function getOrCreateRootFolder() {
  const it = DriveApp.getFoldersByName(ROOT_FOLDER_NAME);
  if (it.hasNext()) {
    return it.next();
  }
  return DriveApp.createFolder(ROOT_FOLDER_NAME);
}

function getOrCreatePathFolder(root, segments) {
  let curr = root;
  for (let i = 0; i < segments.length; i++) {
    const name = segments[i];
    if (!name) continue;
    const it = curr.getFoldersByName(name);
    curr = it.hasNext() ? it.next() : curr.createFolder(name);
  }
  return curr;
}

function putSingleItem(root, item) {
  const key = String(item.key || '').replace(/^\/+/, '');
  if (!key) {
    return { ok: false, error: 'empty_key' };
  }
  const mime = String(item.mime || 'application/octet-stream');
  const bytes = Utilities.base64Decode(String(item.content_b64 || ''));
  const parts = key.split('/').filter(Boolean);
  const fileName = parts.pop();
  const folder = getOrCreatePathFolder(root, parts);

  // Timpa file lama dengan nama sama agar tidak menumpuk duplikat
  const existing = folder.getFilesByName(fileName);
  while (existing.hasNext()) {
    existing.next().setTrashed(true);
  }

  const blob = Utilities.newBlob(bytes, mime, fileName);
  const created = folder.createFile(blob);
  return {
    ok: true,
    key: key,
    file_id: created.getId(),
    size: created.getSize()
  };
}

function findTargetFile(root, fileId, key) {
  if (fileId) {
    try {
      const f = DriveApp.getFileById(String(fileId));
      if (f && !f.isTrashed()) {
        return f;
      }
    } catch (e) {
      // Fallback ke pencarian berdasarkan key
    }
  }
  const cleanKey = String(key || '').replace(/^\/+/, '');
  if (!cleanKey) return null;
  const parts = cleanKey.split('/').filter(Boolean);
  const fileName = parts.pop();
  let curr = root;
  for (let i = 0; i < parts.length; i++) {
    const it = curr.getFoldersByName(parts[i]);
    if (!it.hasNext()) return null;
    curr = it.next();
  }
  const files = curr.getFilesByName(fileName);
  return files.hasNext() ? files.next() : null;
}

function jsonOut(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function tgProxyPut(data) {
  const token = String(data.bot_token || '').trim();
  const chatId = String(data.chat_id || '').trim();
  const key = String(data.key || '').replace(/^\/+/, '');
  const mime = String(data.mime || 'application/octet-stream');
  if (!token || !chatId || !key) {
    return { ok: false, error: 'tg_proxy_missing_params' };
  }
  const bytes = Utilities.base64Decode(String(data.content_b64 || ''));
  const fileName = key.split('/').pop() || 'object.bin';
  const blob = Utilities.newBlob(bytes, mime, fileName);

  const resp = UrlFetchApp.fetch('https://api.telegram.org/bot' + token + '/sendDocument', {
    method: 'post',
    muteHttpExceptions: true,
    payload: {
      chat_id: chatId,
      caption: key,
      disable_content_type_detection: 'true',
      document: blob
    }
  });
  const code = resp.getResponseCode();
  const json = JSON.parse(resp.getContentText() || '{}');
  const res = json && json.result ? json.result : null;
  const media = res
    ? (res.document || res.sticker || res.animation || res.video || res.audio || res.voice || null)
    : null;
  if (!json || !json.ok || !media || !media.file_id) {
    return {
      ok: false,
      error: 'telegram_api_error',
      code: code,
      retry_after: (json && json.parameters && json.parameters.retry_after) ? Number(json.parameters.retry_after) : 0,
      response: json
    };
  }
  return {
    ok: true,
    file_id: String(media.file_id),
    message_id: Number(res.message_id || 0),
    size: Number(media.file_size || bytes.length),
    mime: String(media.mime_type || mime)
  };
}

function tgProxyGet(data) {
  const token = String(data.bot_token || '').trim();
  const fileId = String(data.file_id || '').trim();
  if (!token || !fileId) {
    return { ok: false, error: 'tg_proxy_missing_params' };
  }
  const resp = UrlFetchApp.fetch('https://api.telegram.org/bot' + token + '/getFile?file_id=' + encodeURIComponent(fileId), {
    method: 'get',
    muteHttpExceptions: true
  });
  const json = JSON.parse(resp.getContentText() || '{}');
  const filePath = (json && json.ok && json.result && json.result.file_path) ? String(json.result.file_path) : '';
  if (!filePath) {
    return { ok: false, error: 'telegram_getfile_failed', response: json };
  }
  const dlResp = UrlFetchApp.fetch('https://api.telegram.org/file/bot' + token + '/' + filePath.replace(/^\/+/, ''), {
    method: 'get',
    muteHttpExceptions: true
  });
  if (dlResp.getResponseCode() < 200 || dlResp.getResponseCode() >= 300) {
    return { ok: false, error: 'telegram_download_failed', code: dlResp.getResponseCode() };
  }
  return {
    ok: true,
    content_b64: Utilities.base64Encode(dlResp.getBlob().getBytes())
  };
}

function tgProxyDelete(data) {
  const token = String(data.bot_token || '').trim();
  const chatId = String(data.chat_id || '').trim();
  const messageId = Number(data.message_id || 0);
  if (!token || !chatId || messageId <= 0) {
    return { ok: false, error: 'tg_proxy_missing_params' };
  }
  const resp = UrlFetchApp.fetch('https://api.telegram.org/bot' + token + '/deleteMessage', {
    method: 'post',
    muteHttpExceptions: true,
    payload: {
      chat_id: chatId,
      message_id: String(messageId)
    }
  });
  const json = JSON.parse(resp.getContentText() || '{}');
  return { ok: Boolean(json && json.ok) };
}
