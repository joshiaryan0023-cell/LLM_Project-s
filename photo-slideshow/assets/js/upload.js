(() => {
  const form = document.getElementById('form');
  const fileInput = document.getElementById('photos');
  const previews = document.getElementById('previews');
  const msg = document.getElementById('msg');
  const btn = document.getElementById('submit');
  const bar = document.getElementById('progress');
  const maxFiles = +form.dataset.maxFiles;
  const maxBytes = +form.dataset.maxMb * 1048576;
  const okTypes = ['image/jpeg', 'image/png', 'image/webp'];

  function say(text, cls) { msg.textContent = text; msg.className = cls || ''; }

  // Client-side checks are only a convenience; the server re-validates everything.
  function problems() {
    const out = [];
    const files = [...fileInput.files];
    if (files.length > maxFiles) out.push(`Please choose at most ${maxFiles} photos.`);
    files.forEach(f => {
      if (!okTypes.includes(f.type)) out.push(`${f.name}: only JPG, PNG or WebP.`);
      else if (f.size > maxBytes) out.push(`${f.name}: larger than ${form.dataset.maxMb} MB.`);
    });
    return out;
  }

  fileInput.addEventListener('change', () => {
    previews.innerHTML = '';
    [...fileInput.files].slice(0, maxFiles).forEach(f => {
      const d = document.createElement('div');
      if (okTypes.includes(f.type)) {
        const img = document.createElement('img');
        img.src = URL.createObjectURL(f);
        img.onload = () => URL.revokeObjectURL(img.src);
        d.appendChild(img);
      }
      if (!okTypes.includes(f.type) || f.size > maxBytes) {
        const s = document.createElement('small');
        s.textContent = !okTypes.includes(f.type) ? 'Not allowed' : 'Too large';
        d.appendChild(s);
      }
      previews.appendChild(d);
    });
    const p = problems();
    say(p.join(' '), p.length ? 'err' : '');
  });

  form.addEventListener('submit', e => {
    e.preventDefault();
    const p = problems();
    if (!form.name.value.trim()) p.push('Please enter your name.');
    if (form.pin && !/^\d{4}$/.test(form.pin.value)) p.push('PIN must be 4 digits.');
    if (!fileInput.files.length) p.push('Please choose at least one photo.');
    if (!form.consent.checked) p.push('Please tick the consent box.');
    if (p.length) return say(p.join(' '), 'err');

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/upload.php');
    xhr.upload.onprogress = ev => { if (ev.lengthComputable) { bar.hidden = false; bar.value = ev.loaded / ev.total * 100; } };
    xhr.onload = () => {
      btn.disabled = false; bar.hidden = true;
      let r = {};
      try { r = JSON.parse(xhr.responseText); } catch (_) {}
      if (xhr.status === 200 && r.ok) {
        let t = `Thanks ${r.name}! ${r.uploaded} photo${r.uploaded > 1 ? 's' : ''} sent to the screen.`;
        if (r.returning) t += ' Your earlier photos will play too.';
        if (r.rejected && r.rejected.length) t += ' Skipped: ' + r.rejected.map(x => `${x.file} (${x.reason})`).join('; ');
        say(t, 'ok');
        fileInput.value = ''; previews.innerHTML = '';
        setTimeout(() => location.reload(), 3500); // refresh so the page recognises the device
      } else {
        let t = r.error || 'Upload failed. Please try again.';
        if (r.rejected && r.rejected.length) t += ' ' + r.rejected.map(x => `${x.file}: ${x.reason}`).join(' ');
        say(t, 'err');
      }
    };
    xhr.onerror = () => { btn.disabled = false; bar.hidden = true; say('Network error. Please try again.', 'err'); };
    btn.disabled = true; say('Uploading…');
    xhr.send(new FormData(form));
  });
})();
