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

  document.addEventListener('DOMContentLoaded', function () {
    applyTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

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

    // Confirm prompt pada tombol/form berbahaya
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        const msg = el.getAttribute('data-confirm') || 'Apakah Anda yakin?';
        if (!window.confirm(msg)) {
          ev.preventDefault();
        }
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

    // Cegah double-submit saat upload ZIP
    document.querySelectorAll('form[data-loading]').forEach(function (form) {
      form.addEventListener('submit', function () {
        const btn = form.querySelector('button[type="submit"]');
        if (btn) {
          btn.disabled = true;
          const lbl = btn.querySelector('.btn-lbl');
          const msg = form.getAttribute('data-loading') || 'Memproses...';
          if (lbl) {
            lbl.textContent = msg;
          } else {
            btn.setAttribute('title', msg);
          }
        }
      });
    });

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
