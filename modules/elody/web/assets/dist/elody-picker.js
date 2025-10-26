(function() {
  // Initialize Mirador viewer inside a given preview container div
  function initMiradorFor(el) {
    if (!el) return;
    if (el.dataset.miradorReady === '1') return; // don't init twice

    const manifestUrl = el.getAttribute('data-mirador-manifest');
    const containerId = el.id;
    if (!manifestUrl || !containerId) return;

    // Mirador is loaded globally via asset bundle (mirador.min.js)
    if (typeof Mirador === 'undefined') {
      // If Mirador isn't ready yet, try again shortly
      setTimeout(() => initMiradorFor(el), 50);
      return;
    }

    Mirador.viewer({
      id: containerId,
      windows: [{
        manifestId: manifestUrl,
        sideBarOpen: false,
        showSidePanel: false,
        allowClose: false,          // geen X-knop
      }],
      window: {
        sideBarOpen: false,
        showSidePanel: false,
      },
      workspaceControlPanel: {
        enabled: false,             // verberg workspace knoppen
      },
      workspace: {
        showZoomControls: false,    // optioneel: verberg zoomknoppen
      },
    });

    el.dataset.miradorReady = '1';
  }

  // Find all preview containers and init Mirador in them
  function scanMirador(root) {
    const scope = root || document;
    scope.querySelectorAll('[data-mirador-container]').forEach(initMiradorFor);
  }
  function initPicker($field) {
    const input = $field.querySelector('input[type="text"]');
    const btn = $field.querySelector('[data-elody-open]');
    const modal = $field.querySelector('[data-elody-modal]');
    const overlay = $field.querySelector('[data-elody-overlay]');
    const searchInput = $field.querySelector('[data-elody-q]');
    const list = $field.querySelector('[data-elody-results]');

    // optional Mirador preview area in this field
    const preview = $field.querySelector('[data-mirador-container]');

    // If there is no modal / button etc (i.e. this isn't a full picker field), just init Mirador and bail.
    if (!btn || !modal || !overlay || !searchInput || !list || !input) {
      scanMirador($field);
      return;
    }

    function openModal() {
      modal.style.display = 'block';
      overlay.style.display = 'block';
      searchInput.focus();
      searchInput.select();
    }
    function closeModal() {
      modal.style.display = 'none';
      overlay.style.display = 'none';
      list.innerHTML = '';
    }

    btn.addEventListener('click', openModal);
    overlay.addEventListener('click', closeModal);
    const closeBtn = modal.querySelector('[data-elody-close]');
    if (closeBtn) {
      closeBtn.addEventListener('click', closeModal);
    }

    async function search(q) {
      const url = Craft.getCpUrl('elody/search', { q });
      const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!res.ok) return;
      const data = await res.json();
      list.innerHTML = '';
      (data.items || []).forEach(item => {
        const li = document.createElement('li');
        li.className = 'elody-result';
        li.innerHTML = `
        <button type="button" class="btn select" data-uuid="${item.uuid}" style="display:flex;align-items:center;justify-content:flex-start;gap:10px;padding-left:0px;text-align:left;height:auto;width:100%;">
            ${item.thumb ? `<img src="${item.thumb}" alt="" loading="lazy" style="width:56px;height:56px;object-fit:cover;border-radius:6px;margin-right:8px;">` : ''}
            <span>${item.title || item.uuid}</span>
        </button>`;
        li.querySelector('button').addEventListener('click', () => {
          input.value = item.uuid;
          input.dispatchEvent(new Event('input', { bubbles: true }));
          closeModal();

          // if this field has a mirador preview block, update it
          if (preview) {
            const manifestUrl = Craft.getCpUrl('elody/manifest', { id: item.uuid });
            preview.setAttribute('data-mirador-manifest', manifestUrl);

            // allow re-init if it was already initialized
            delete preview.dataset.miradorReady;

            initMiradorFor(preview);
          }
        });
        list.appendChild(li);
      });
    }

    searchInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        search(searchInput.value.trim());
      }
    });

    const goBtn = modal.querySelector('[data-elody-go]');
    if (goBtn) {
      goBtn.addEventListener('click', () => {
        search(searchInput.value.trim());
      });
    }

    // render preview on load if value already present
    scanMirador($field);
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-elody-field]').forEach(initPicker);
  });

  // Watch for dynamically added fields (Matrix blocks, etc.)
  const obs = new MutationObserver((muts) => {
    muts.forEach((m) => {
      m.addedNodes.forEach((node) => {
        if (!(node instanceof HTMLElement)) return;
        // new pickers inside this node
        node.querySelectorAll('[data-elody-field]').forEach(($field) => {
          initPicker($field);
          scanMirador($field);
        });
        // or if the node itself IS a field
        if (node.matches && node.matches('[data-elody-field]')) {
          initPicker(node);
          scanMirador(node);
        }
      });
    });
  });

  obs.observe(document.documentElement, {
    childList: true,
    subtree: true,
  });
})();