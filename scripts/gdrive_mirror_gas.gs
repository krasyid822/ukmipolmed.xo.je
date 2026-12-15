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
