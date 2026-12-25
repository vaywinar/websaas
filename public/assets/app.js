(function () {
  const storageKey = 'websaas_theme';
  const sidebarKey = 'websaas_sidebar_collapsed';
  const root = document.documentElement;

  if (localStorage.getItem(sidebarKey) === '1' && window.innerWidth > 760) {
    root.classList.add('sidebar-collapsed');
  }

  function applyTheme(theme) {
    if (theme === 'dark') {
      root.setAttribute('data-theme', 'dark');
    } else {
      root.removeAttribute('data-theme');
    }
    const btn = document.getElementById('themeToggle');
    if (btn) {
      btn.textContent = theme === 'dark' ? '☀' : '☾';
      btn.title = theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap';
    }
  }

  const saved = localStorage.getItem(storageKey);
  if (saved) {
    applyTheme(saved);
  } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
    applyTheme('dark');
  }

  // Toast Notification API
  function ensureToastStack() {
    let stack = document.getElementById('wsToastStack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'wsToastStack';
      stack.className = 'ws-toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    return stack;
  }

  function toastIcon(type) {
    if (type === 'ok') {
      return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>';
    }
    if (type === 'error' || type === 'danger') {
      return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>';
    }
    if (type === 'warning') {
      return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>';
  }

  function showToast(type, message, durationMs) {
    if (!message) return;
    const normType = ['ok', 'error', 'danger', 'warning', 'info'].indexOf(type) !== -1 ? type : 'info';
    const stack = ensureToastStack();
    const el = document.createElement('div');
    el.className = 'ws-toast ws-toast-' + normType;
    el.setAttribute('role', 'status');

    const icon = document.createElement('span');
    icon.className = 'ws-toast-icon';
    icon.innerHTML = toastIcon(normType);

    const msg = document.createElement('div');
    msg.className = 'ws-toast-msg';
    msg.textContent = String(message);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'ws-toast-close';
    closeBtn.setAttribute('aria-label', 'Tutup pesan');
    closeBtn.textContent = '×';

    const bar = document.createElement('div');
    bar.className = 'ws-toast-bar';

    const ttl = durationMs || 4500;
    bar.style.animationDuration = (ttl / 1000) + 's';

    let removed = false;
    const dismiss = function () {
      if (removed) return;
      removed = true;
      el.classList.add('hide');
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 220);
    };
    closeBtn.addEventListener('click', dismiss);

    el.appendChild(icon);
    el.appendChild(msg);
    el.appendChild(closeBtn);
    el.appendChild(bar);
    stack.appendChild(el);

    setTimeout(dismiss, ttl);
  }
  window.wsToast = showToast;

  // Custom Confirmation Modal API
  let activeModalResolve = null;
  function ensureModal() {
    let backdrop = document.getElementById('wsConfirmModal');
    if (backdrop) return backdrop;

    backdrop = document.createElement('div');
    backdrop.id = 'wsConfirmModal';
    backdrop.className = 'ws-modal-backdrop';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-labelledby', 'wsModalTitle');

    backdrop.innerHTML =
      '<div class="ws-modal">' +
        '<div class="ws-modal-head">' +
          '<h3 class="ws-modal-title" id="wsModalTitle">Konfirmasi Aksi</h3>' +
          '<button type="button" class="ws-toast-close" id="wsModalClose" aria-label="Tutup">&times;</button>' +
        '</div>' +
        '<div class="ws-modal-body" id="wsModalBody"></div>' +
        '<div class="ws-modal-foot">' +
          '<button type="button" class="btn btn-secondary" id="wsModalCancel"><span class="btn-lbl">Batal</span></button>' +
          '<button type="button" class="btn btn-primary" id="wsModalOk"><span class="btn-lbl">Ya, Lanjutkan</span></button>' +
        '</div>' +
      '</div>';

    document.body.appendChild(backdrop);

    const close = function (confirmed) {
      backdrop.classList.remove('open');
      const resolve = activeModalResolve;
      activeModalResolve = null;
      if (resolve) resolve(Boolean(confirmed));
    };

    backdrop.querySelector('#wsModalClose').addEventListener('click', function () { close(false); });
    backdrop.querySelector('#wsModalCancel').addEventListener('click', function () { close(false); });
    backdrop.querySelector('#wsModalOk').addEventListener('click', function () { close(true); });
    backdrop.addEventListener('click', function (ev) {
      if (ev.target === backdrop) close(false);
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && backdrop.classList.contains('open')) {
        close(false);
      }
    });

    return backdrop;
  }

  function openConfirm(opts) {
    const backdrop = ensureModal();
    const titleEl = backdrop.querySelector('#wsModalTitle');
    const bodyEl = backdrop.querySelector('#wsModalBody');
    const okBtn = backdrop.querySelector('#wsModalOk');
    const okLbl = okBtn.querySelector('.btn-lbl');

    titleEl.textContent = (opts && opts.title) || 'Konfirmasi Aksi';
    bodyEl.textContent = (opts && opts.message) || 'Apakah Anda yakin ingin melanjutkan aksi ini?';
    okLbl.textContent = (opts && opts.okText) || 'Ya, Lanjutkan';

    okBtn.classList.remove('btn-primary', 'btn-danger', 'btn-secondary');
    if (opts && opts.variant === 'danger') {
      okBtn.classList.add('btn-danger');
    } else {
      okBtn.classList.add('btn-primary');
    }

    backdrop.classList.add('open');
    okBtn.focus();

    return new Promise(function (resolve) {
      activeModalResolve = resolve;
    });
  }
  window.wsConfirm = openConfirm;

  function setFormLoading(form) {
    const msg = form.getAttribute('data-loading') || 'Memproses...';
    const btn = form.querySelector('button[type="submit"]');
    if (btn) {
      btn.disabled = true;
      const lbl = btn.querySelector('.btn-lbl');
      if (lbl) {
        lbl.textContent = msg;
      } else {
        btn.setAttribute('title', msg);
      }
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    applyTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

    // Render toast otomatis dari flash server (data attributes)
    document.querySelectorAll('[data-ws-toast]').forEach(function (node) {
      const t = node.getAttribute('data-ws-toast') || 'info';
      const m = node.getAttribute('data-ws-msg') || '';
      if (m) showToast(t, m);
      if (node.parentNode) node.parentNode.removeChild(node);
    });

    const themeBtn = document.getElementById('themeToggle');
    if (themeBtn) {
      themeBtn.addEventListener('click', function () {
        const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        localStorage.setItem(storageKey, next);
        applyTheme(next);
      });
    }

    const menuBtn = document.getElementById('mobileMenuBtn');
    const sidebar = document.getElementById('sidebar');
    if (menuBtn && sidebar) {
      menuBtn.addEventListener('click', function () {
        if (window.innerWidth <= 760) {
          sidebar.classList.toggle('open');
        } else {
          const collapsed = root.classList.toggle('sidebar-collapsed');
          localStorage.setItem(sidebarKey, collapsed ? '1' : '0');
        }
      });
      document.addEventListener('click', function (ev) {
        if (window.innerWidth <= 760 && sidebar.classList.contains('open') && !sidebar.contains(ev.target) && !menuBtn.contains(ev.target)) {
          sidebar.classList.remove('open');
        }
      });
    }

    // Intercept semua form dengan data-confirm -> tampilkan modal custom (bukan window.confirm)
    document.addEventListener('submit', function (ev) {
      const form = ev.target;
      if (!(form instanceof HTMLFormElement)) return;

      if (form.dataset.wsConfirmed === '1') {
        delete form.dataset.wsConfirmed;
        if (form.hasAttribute('data-loading')) {
          setFormLoading(form);
        }
        return;
      }

      const submitter = ev.submitter || null;
      const confirmMsg = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
      if (!confirmMsg) {
        if (form.hasAttribute('data-loading')) {
          setFormLoading(form);
        }
        return;
      }

      ev.preventDefault();
      const title = (submitter && submitter.getAttribute('data-confirm-title')) || form.getAttribute('data-confirm-title') || 'Konfirmasi Aksi';
      const okText = (submitter && submitter.getAttribute('data-confirm-ok')) || form.getAttribute('data-confirm-ok') || 'Ya, Lanjutkan';
      const variant = (submitter && submitter.getAttribute('data-confirm-variant')) || form.getAttribute('data-confirm-variant') || (submitter && submitter.classList.contains('btn-danger') ? 'danger' : 'primary');

      openConfirm({ title: title, message: confirmMsg, okText: okText, variant: variant }).then(function (ok) {
        if (!ok) return;
        // Jika tombol submit punya atribut name, kirim lewat hidden input sementara
        if (submitter && submitter.name) {
          const h = document.createElement('input');
          h.type = 'hidden';
          h.name = submitter.name;
          h.value = submitter.value || '';
          form.appendChild(h);
        }
        form.dataset.wsConfirmed = '1';
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else {
          if (form.hasAttribute('data-loading')) {
            setFormLoading(form);
          }
          form.submit();
        }
      });
    }, true);

    // Intercept link non-form dengan data-confirm
    document.addEventListener('click', function (ev) {
      const link = ev.target.closest('a[data-confirm]');
      if (!link) return;
      ev.preventDefault();
      openConfirm({
        title: link.getAttribute('data-confirm-title') || 'Konfirmasi',
        message: link.getAttribute('data-confirm') || 'Lanjutkan?',
        okText: link.getAttribute('data-confirm-ok') || 'Ya, Lanjutkan',
        variant: link.getAttribute('data-confirm-variant') || (link.classList.contains('btn-danger') ? 'danger' : 'primary')
      }).then(function (ok) {
        if (ok) window.location.href = link.href;
      });
    });

    // Dropzone & preview nama file ZIP
    const dropzone = document.getElementById('zipDropzone');
    const zipInput = document.getElementById('zipFileInput');
    const zipLabel = document.getElementById('zipFileName');
    if (zipInput && zipLabel) {
      const updateFileLabel = function () {
        const f = zipInput.files && zipInput.files[0];
        if (!f) {
          zipLabel.textContent = 'Belum ada file dipilih';
          return;
        }
        const mb = (f.size / 1048576).toFixed(2);
        zipLabel.textContent = f.name + ' (' + mb + ' MB)';
        if (!f.name.toLowerCase().endsWith('.zip')) {
          showToast('error', 'File harus berformat .zip!');
        }
      };
      zipInput.addEventListener('change', updateFileLabel);
      if (dropzone) {
        ['dragenter', 'dragover'].forEach(function (evt) {
          dropzone.addEventListener(evt, function (e) {
            e.preventDefault();
            dropzone.classList.add('dragover');
          });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
          dropzone.addEventListener(evt, function (e) {
            e.preventDefault();
            dropzone.classList.remove('dragover');
          });
        });
        dropzone.addEventListener('drop', function (e) {
          if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            zipInput.files = e.dataTransfer.files;
            updateFileLabel();
          }
        });
      }
    }

    // Preview subdomain realtime di form tambah tenant
    const slugInput = document.getElementById('slugInput');
    const slugPreview = document.getElementById('slugPreview');
    if (slugInput && slugPreview) {
      const base = slugPreview.getAttribute('data-base') || 'eduvay.my.id';
      const sync = function () {
        const val = (slugInput.value || '').toLowerCase().replace(/[^a-z0-9-]/g, '');
        slugPreview.textContent = 'https://' + (val || 'namasekolah') + '.' + base;
      };
      slugInput.addEventListener('input', sync);
      sync();
    }
  });
})();
