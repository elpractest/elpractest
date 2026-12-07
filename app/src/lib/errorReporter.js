// Tiny SDK-free GlitchTip reporter (same file lives in app/src/lib and
// web/src/lib — keep them identical). Off unless a DSN is passed in.
//
// PII rule: students' answers and emails must never leave the browser. We send
// only the error type, a masked message, stack frames (file basename:line) and
// the page PATH — never the query string, hash, cookies, storage, form values
// or user data.

export function maskText(text) {
  return String(text ?? '')
    .replace(/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/g, '[email]')
    .replace(/\b[A-Za-z0-9_-]{32,}\b/g, '[token]')
    .replace(/\d{5,}/g, '[num]')
    .slice(0, 500);
}

export function maskPath(pathname) {
  return String(pathname || '/').replace(/\/\d+(?=\/|$)/g, '/{id}');
}

export function parseDsn(dsn) {
  try {
    const u = new URL(dsn);
    const project = u.pathname.replace(/^\/|\/$/g, '');
    if (!u.username || !project) return null;
    return { key: u.username, project, origin: u.origin };
  } catch {
    return null;
  }
}

function frames(stack) {
  const out = [];
  for (const line of String(stack || '').split('\n').slice(1, 41)) {
    const m = line.match(/(?:at\s+)?(?:(.*?)\s*[@(])?(?:https?:\/\/[^\s)]*\/)?([^\s/():@]+?):(\d+)(?::(\d+))?\)?\s*$/);
    if (m) out.push({ function: (m[1] || '?').trim(), filename: m[2], lineno: Number(m[3]) });
  }
  return out.reverse();
}

export function buildEvent(error, { pathname = '/', environment = 'production', release } = {}) {
  const err = error instanceof Error ? error : new Error(typeof error === 'string' ? error : 'Non-error thrown');
  const event = {
    event_id: Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join(''),
    timestamp: new Date().toISOString().slice(0, 19),
    platform: 'javascript',
    level: 'error',
    environment,
    exception: {
      values: [{ type: err.name || 'Error', value: maskText(err.message), stacktrace: { frames: frames(err.stack) } }],
    },
    request: { url: maskPath(pathname) },
    tags: { route: maskPath(pathname) },
  };
  if (release) event.release = release;
  return event;
}

let sent = 0;

export function initErrorReporter(dsn, opts = {}) {
  const parsed = dsn ? parseDsn(dsn) : null;
  if (!parsed || typeof window === 'undefined') return false;
  const url = `${parsed.origin}/api/${parsed.project}/store/?sentry_version=7&sentry_key=${parsed.key}&sentry_client=practest-js%2F1.0`;
  const report = (error) => {
    if (sent >= 10) return; // per page-load cap
    sent += 1;
    try {
      const event = buildEvent(error, { pathname: window.location.pathname, ...opts });
      // text/plain keeps this a CORS "simple" request (no preflight).
      fetch(url, { method: 'POST', body: JSON.stringify(event), headers: { 'Content-Type': 'text/plain;charset=UTF-8' }, keepalive: true, credentials: 'omit' }).catch(() => {});
    } catch {
      /* never break the page */
    }
  };
  window.addEventListener('error', (e) => report(e.error || e.message));
  window.addEventListener('unhandledrejection', (e) => report(e.reason));
  window.__practestReportError = report;
  return true;
}
