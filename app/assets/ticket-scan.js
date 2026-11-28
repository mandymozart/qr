(() => {
  const start = document.getElementById('scan-tickets');
  const panel = document.getElementById('ticket-camera');
  const video = panel.querySelector('video');
  const entry = document.getElementById('ticket-entry');
  const message = document.getElementById('camera-message');
  const canvas = document.createElement('canvas');
  const context = canvas.getContext('2d', { willReadFrequently: true });
  let generation = 0;
  let timer;
  let decoder;

  function closeCamera() {
    generation++;
    clearTimeout(timer);
    video.srcObject?.getTracks().forEach(track => track.stop());
    video.srcObject = null;
    panel.hidden = true;
    start.disabled = false;
    start.setAttribute('aria-expanded', 'false');
  }
  function loadDecoder() {
    if (!decoder) decoder = new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = '/app/assets/jsqr/jsQR.js';
      script.onload = resolve;
      script.onerror = () => { decoder = null; reject(new Error('QR decoder unavailable')); };
      document.head.appendChild(script);
    });
    return decoder;
  }
  function scan() {
    if (video.readyState >= 2 && video.videoWidth) {
      const scale = Math.min(1, 800 / Math.max(video.videoWidth, video.videoHeight));
      canvas.width = Math.round(video.videoWidth * scale);
      canvas.height = Math.round(video.videoHeight * scale);
      context.drawImage(video, 0, 0, canvas.width, canvas.height);
      const frame = context.getImageData(0, 0, canvas.width, canvas.height);
      const result = window.jsQR(frame.data, frame.width, frame.height);
      if (result && /^TKT-[2-9A-HJKMNP-Z]{4}-[2-9A-HJKMNP-Z]{4}$/.test(result.data)) {
        closeCamera();
        entry.elements.ticket.value = result.data;
        message.textContent = message.dataset.found;
        entry.querySelector('button').focus();
        return;
      }
    }
    timer = setTimeout(scan, 150);
  }
  start.addEventListener('click', async () => {
    const current = ++generation;
    message.textContent = '';
    start.disabled = true;
    start.setAttribute('aria-expanded', 'true');
    panel.hidden = false;
    try {
      await loadDecoder();
      if (generation !== current) return;
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
      if (generation !== current) { stream.getTracks().forEach(track => track.stop()); return; }
      video.srcObject = stream;
      await video.play();
      if (generation === current) scan();
    } catch {
      if (generation !== current) return;
      closeCamera();
      message.textContent = message.dataset.error;
    }
  });
  document.getElementById('stop-camera').addEventListener('click', closeCamera);
  window.addEventListener('pagehide', closeCamera);
})();
