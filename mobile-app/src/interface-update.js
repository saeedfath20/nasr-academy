const downloadIcon = '<svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 16v4h14v-4"/></svg>';
const readyIcon = '<svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>';
const storageKey = 'nasr-staged-interface';

function versionSequence(version) {
  if (typeof version !== 'string' || !/^\d{1,3}\.\d{1,3}\.\d{1,3}$/.test(version)) return 0;
  const [major, minor, patch] = version.split('.').map(Number);
  return major * 1000000 + minor * 1000 + patch;
}

function fromHex(value) {
  if (typeof value !== 'string' || value.length > 4096 || !/^(?:[a-f0-9]{2})+$/i.test(value)) throw new Error('Invalid release signature');
  return Uint8Array.from(value.match(/../g), byte => parseInt(byte, 16));
}

async function signedVersion(envelope, trust) {
  const {payload, signature} = envelope;
  if (typeof payload !== 'string' || payload.length > 262144) throw new Error('Invalid release manifest');
  const algorithm = 'RSASSA-PKCS1-v1_5';
  const key = await crypto.subtle.importKey('spki', fromHex(trust.publicKey), {name: algorithm, hash: 'SHA-256'}, false, ['verify']);
  if (!await crypto.subtle.verify(algorithm, key, fromHex(signature), new TextEncoder().encode(payload))) throw new Error('Invalid release signature');
  const release = JSON.parse(payload);
  if (release.schema !== 1 || release.protocol !== 1 || release.appId !== trust.appId || release.shellAbi !== trust.shellAbi) return '';
  const sequence = versionSequence(release.version);
  return sequence === release.sequence && sequence > trust.sequence ? release.version : '';
}

export function interfaceUpdate(config, updater, request, closeApp) {
  const trust = config.update;
  const endpoint = new URL(trust.endpoint);
  if (endpoint.protocol !== 'https:' || endpoint.origin !== new URL(config.api).origin) return;

  let host, checking, lastCheck = 0, continueLogin;
  let staged;
  try { staged = sessionStorage.getItem(storageKey); } catch {}
  let version = versionSequence(staged) > trust.sequence ? staged : '';
  let stage = version ? 'ready' : 'idle';
  let error = '';

  function render() {
    if (!host?.isConnected) return;
    host.hidden = !version;
    if (!version) { host.replaceChildren(); return; }
    const ready = stage === 'ready' || stage === 'installing';
    const downloading = stage === 'downloading';
    const title = ready ? 'به‌روزرسانی آمادهٔ نصب است' : 'نسخهٔ جدید نصر آماده است';
    const status = ready ? 'برای تکمیل نصب، پس از بسته‌شدن برنامه، نصر را دوباره باز کن.'
      : downloading ? 'در حال دانلود و بررسی بستهٔ به‌روزرسانی…' : 'می‌توانی نسخهٔ جدید را از همین‌جا دریافت کنی.';
    const action = ready ? 'نصب به‌روزرسانی' : error ? 'تلاش دوباره' : 'به‌روزرسانی';
    host.innerHTML = `<section class="app-update" data-update-stage="${stage}" aria-labelledby="nasr-update-title">
      <div class="app-update-heading"><span class="app-update-icon">${ready ? readyIcon : downloadIcon}</span><div><h2 id="nasr-update-title">${title}</h2><span class="app-update-version">نسخه <bdi>${version}</bdi></span></div></div>
      <p class="app-update-status" role="status">${status}</p>
      ${downloading || ready ? `<div class="app-update-progress" role="progressbar" aria-label="دانلود نسخهٔ جدید"${ready ? ' aria-valuenow="100" aria-valuemin="0" aria-valuemax="100"' : ''}><span></span></div>` : ''}
      ${error ? `<p class="app-update-error" role="alert">${error}</p>` : ''}
      <div class="app-update-actions">
        ${downloading ? '' : `<button class="nasr-button primary" type="button" data-update-action ${stage === 'installing' ? 'disabled' : ''}>${action}</button>`}
        ${continueLogin ? '<button class="nasr-button text" type="button" data-update-continue>ادامهٔ ورود</button>' : ''}
      </div>
    </section>`;
    host.querySelector('[data-update-action]')?.addEventListener('click', ready ? install : download);
    host.querySelector('[data-update-continue]')?.addEventListener('click', () => {
      const resume = continueLogin;
      continueLogin = null;
      render();
      resume();
    });
  }

  async function check() {
    if (checking) return checking;
    if (stage !== 'idle' || !navigator.onLine || Date.now() - lastCheck < 300000) return;
    lastCheck = Date.now();
    checking = (async () => {
      try {
        const response = await request(endpoint.href);
        if (response.status !== 200 || new URL(response.url || endpoint.href).origin !== endpoint.origin) return;
        version = await signedVersion(response.data, trust);
        if (version) stage = 'available';
      } catch {} finally { checking = null; render(); }
    })();
    return checking;
  }

  async function download() {
    if (stage !== 'available') return;
    stage = 'downloading';error = '';render();
    try {
      const result = await updater.check();
      if (result.status !== 'ready' || versionSequence(result.version) <= trust.sequence) throw new Error('Update was not staged');
      version = result.version;
      try { sessionStorage.setItem(storageKey, version); } catch {}
      stage = 'ready';
    } catch {
      stage = 'available';
      error = 'دانلود یا بررسی بسته کامل نشد. دوباره تلاش کن.';
    }
    render();
  }

  async function install() {
    if (stage !== 'ready') return;
    stage = 'installing';error = '';render();
    try { await closeApp(); }
    catch { stage = 'ready';error = 'برای تکمیل نصب، نصر را ببند و دوباره باز کن.';render(); }
  }

  const refresh = () => { if (host?.isConnected) void check(); };
  window.addEventListener('nasr:resume', refresh);
  window.addEventListener('online', refresh);
  return {
    mount(element) { host = element;render();refresh(); },
    async beforeAutomaticLogin() {
      let timeout;
      try { await Promise.race([check(), new Promise(resolve => {timeout = setTimeout(resolve, 2200);})]); }
      finally { clearTimeout(timeout); }
      if (!version || !host?.isConnected) return;
      return new Promise(resolve => {continueLogin = resolve;render();});
    }
  };
}
