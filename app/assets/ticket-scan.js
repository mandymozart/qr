(() => {
  const page = document.getElementById('scanner');
  const video = page.querySelector('video');
  const dialog = page.querySelector('dialog');
  const manual = document.getElementById('manual-entry');
  const hint = page.querySelector('.hint');
  const canvas = document.createElement('canvas');
  const context = canvas.getContext('2d', { willReadFrequently: true });
  const labels = page.dataset;
  let busy = false;
  let previous = '';
  let lastSeen = 0;
  let timer;
  let generation = 0;

  function showResult(ok, title, details) {
    dialog.dataset.ok = String(ok);
    document.getElementById('result-title').textContent = title;
    document.getElementById('details').textContent = details;
    dialog.showModal();
  }
  async function admit(value) {
    if (busy || dialog.open) return;
    busy = true;
    try {
      const response = await fetch(location.href, {
        method: 'POST', credentials: 'same-origin',
        body: new URLSearchParams({ csrf: labels.csrf, ticket: value }),
      });
      if (!response.ok) throw new Error('Check-in unavailable');
      const result = await response.json();
      if (result.ok) {
        const t = result.ticket;
        const lines = [t.event, t.code];
        if (t.holder) lines.push(labels.holder + ' · ' + t.holder);
        lines.push(labels.buyer + ' · ' + t.buyer);
        showResult(true, labels.success, lines.join('\n'));
        manual.reset();
      } else {
        showResult(false, labels.invalid, result.message);
      }
    } catch {
      showResult(false, labels.unknown, '');
    } finally {
      busy = false;
    }
  }
  function scan() {
    if (!busy && !dialog.open && !manual.closest('details').open && video.readyState >= 2 && video.videoWidth) {
      const scale = Math.min(1, 800 / Math.max(video.videoWidth, video.videoHeight));
      canvas.width = Math.round(video.videoWidth * scale);
      canvas.height = Math.round(video.videoHeight * scale);
      context.drawImage(video, 0, 0, canvas.width, canvas.height);
      const frame = context.getImageData(0, 0, canvas.width, canvas.height);
      const result = window.jsQR(frame.data, frame.width, frame.height);
      if (result) {
        lastSeen = performance.now();
        if (result.data !== previous) {
          previous = result.data;
          if (/^TKT-[2-9A-HJKMNP-Z]{4}-[2-9A-HJKMNP-Z]{4}$/.test(result.data)) admit(result.data);
          else showResult(false, labels.invalid, '');
        }
      } else if (performance.now() - lastSeen > 900) {
        previous = '';
      }
    }
    timer = setTimeout(scan, 150);
  }
  function stop() {
    generation++;
    clearTimeout(timer);
    video.srcObject?.getTracks().forEach(track => track.stop());
    video.srcObject = null;
  }
  async function start() {
    const current = ++generation;
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
      if (current !== generation) { stream.getTracks().forEach(track => track.stop()); return; }
      video.srcObject = stream;
      await video.play();
      if (current === generation) { hint.textContent = labels.instructions; scan(); }
    } catch {
      if (current === generation) { stop(); hint.textContent = labels.unavailable; manual.closest('details').open = true; }
    }
  }
  manual.addEventListener('submit', event => { event.preventDefault(); admit(manual.elements.ticket.value.trim()); });
  dialog.addEventListener('close', () => { lastSeen = performance.now(); });
  window.addEventListener('pagehide', stop);
  window.addEventListener('pageshow', () => { if (!document.hidden) start(); });
  document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); else start(); });
})();
