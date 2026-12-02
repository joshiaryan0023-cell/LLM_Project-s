(() => {
  const idle = document.getElementById('idle');
  const stage = document.getElementById('stage');
  const photo = document.getElementById('photo');
  const caption = document.getElementById('caption');
  const key = document.body.dataset.key;
  const sleep = ms => new Promise(r => setTimeout(r, ms));

  document.addEventListener('click', () => {
    if (!document.fullscreenElement) document.documentElement.requestFullscreen?.().catch(() => {});
  });

  function preload(url) {
    return new Promise(resolve => {
      const i = new Image();
      i.onload = () => resolve(true);
      i.onerror = () => resolve(false);
      i.src = url;
    });
  }

  async function show(item, seconds) {
    const ok = await preload(item.url);
    if (!ok) return; // broken/deleted file: skip silently
    photo.src = item.url;
    caption.textContent = item.previous ? `${item.name}, from an earlier visit` : item.name;
    idle.hidden = true;
    stage.hidden = false;
    requestAnimationFrame(() => { photo.classList.add('on'); caption.classList.add('on'); });
    await sleep(seconds * 1000);
    photo.classList.remove('on');
    caption.classList.remove('on');
    await sleep(800); // fade-out before the next one
  }

  async function loop() {
    for (;;) {
      try {
        const res = await fetch('api/next.php' + (key ? '?key=' + encodeURIComponent(key) : ''), { cache: 'no-store' });
        const data = await res.json();
        if (data.item) {
          await show(data.item, data.duration);
          continue; // immediately ask for the next one
        }
        stage.hidden = true;
        idle.hidden = false;
      } catch (e) { /* network blip: fall through and retry */ }
      await sleep(2000);
    }
  }
  loop();
})();
