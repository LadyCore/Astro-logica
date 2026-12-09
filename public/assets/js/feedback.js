(() => {
  const root = document.getElementById("astro-feedback");
  if (!root) return;

  const fab = document.getElementById("astro-feedback-fab");
  const panel = document.getElementById("astro-feedback-panel");
  const backdrop = document.getElementById("astro-feedback-backdrop");
  const closeBtn = document.getElementById("astro-feedback-close");
  const form = document.getElementById("astro-feedback-form");
  const statusEl = document.getElementById("astro-feedback-status");
  const submitBtn = document.getElementById("astro-feedback-submit");
  const endpoint = root.getAttribute("data-endpoint") || "/api/feedback";

  const setOpen = (open) => {
    root.classList.toggle("is-open", open);
    if (fab) fab.setAttribute("aria-expanded", open ? "true" : "false");
    if (panel) panel.hidden = !open;
    if (backdrop) backdrop.hidden = !open;
    if (open) {
      const first = document.getElementById("astro-feedback-type");
      if (first) first.focus({ preventScroll: true });
    }
  };

  const showStatus = (kind, message) => {
    if (!statusEl) return;
    statusEl.hidden = !message;
    statusEl.textContent = message || "";
    statusEl.classList.remove("is-ok", "is-error");
    if (message) statusEl.classList.add(kind === "ok" ? "is-ok" : "is-error");
  };

  fab?.addEventListener("click", (e) => {
    e.preventDefault();
    setOpen(!root.classList.contains("is-open"));
  });
  closeBtn?.addEventListener("click", () => setOpen(false));
  backdrop?.addEventListener("click", () => setOpen(false));
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && root.classList.contains("is-open")) {
      setOpen(false);
    }
  });

  form?.addEventListener("submit", async (e) => {
    e.preventDefault();
    showStatus("", "");

    const type = /** @type {HTMLSelectElement|null} */ (document.getElementById("astro-feedback-type"))?.value || "";
    const message = /** @type {HTMLTextAreaElement|null} */ (document.getElementById("astro-feedback-message"))?.value || "";
    const email = /** @type {HTMLInputElement|null} */ (document.getElementById("astro-feedback-email"))?.value || "";
    const website = /** @type {HTMLInputElement|null} */ (document.getElementById("astro-feedback-website"))?.value || "";

    if (!message.trim()) {
      showStatus("error", "Escribí un mensaje breve.");
      return;
    }

    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.classList.add("is-busy");
    }

    try {
      const res = await fetch(endpoint, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          type,
          message,
          email,
          website,
          page_url: window.location.href,
        }),
      });
      let data = null;
      try {
        data = await res.json();
      } catch (_) {
        data = null;
      }
      const ok = res.ok && data && data.ok;
      const msg =
        (data && data.message) ||
        (ok ? "Gracias. Recibimos tu mensaje." : "No pudimos enviar el mensaje. Probá de nuevo.");
      showStatus(ok ? "ok" : "error", msg);
      if (ok) {
        form.reset();
      }
    } catch (_) {
      showStatus("error", "No pudimos enviar el mensaje. Probá de nuevo.");
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.classList.remove("is-busy");
      }
    }
  });
})();
