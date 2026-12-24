(() => {
  const root = document.getElementById("natal-gift-root");
  if (!root) return;

  const backdrop = document.getElementById("natal-gift-backdrop");
  const closeBtn = document.getElementById("natal-gift-close");
  const skipBtn = document.getElementById("natal-gift-skip");
  const form = document.getElementById("natal-gift-form");
  const emailInput = document.getElementById("natal-gift-email");
  const tokenInput = document.getElementById("natal-gift-token");
  const statusEl = document.getElementById("natal-gift-status");
  const submitBtn = document.getElementById("natal-gift-submit");
  const lead = document.getElementById("natal-gift-lead");

  const close = () => {
    root.hidden = true;
    document.body.classList.remove("has-astro-notice");
  };

  const showStatus = (text, isError) => {
    if (!statusEl) return;
    statusEl.hidden = !text;
    statusEl.textContent = text || "";
    statusEl.classList.toggle("is-error", Boolean(isError));
  };

  if (closeBtn) closeBtn.addEventListener("click", close);
  if (skipBtn) skipBtn.addEventListener("click", close);
  if (backdrop) backdrop.addEventListener("click", close);
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && !root.hidden) close();
  });

  if (emailInput) {
    window.setTimeout(() => emailInput.focus(), 80);
  }

  if (!form) return;

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const email = emailInput ? emailInput.value.trim() : "";
    const token = tokenInput ? tokenInput.value : "";
    if (!email) {
      showStatus(form.getAttribute("data-error-email") || "Revisá el correo e intentá de nuevo.", true);
      return;
    }
    if (submitBtn) submitBtn.disabled = true;
    showStatus("", false);
    try {
      const res = await fetch("/carta-astral/regalo-email", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ claim_token: token, email }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        showStatus(data.message || form.getAttribute("data-error") || "No pudimos guardar el correo. Probá de nuevo.", true);
        if (submitBtn) submitBtn.disabled = false;
        return;
      }
      if (lead) lead.textContent = data.message || lead.textContent;
      form.hidden = true;
      showStatus("", false);
      window.setTimeout(close, 1800);
    } catch (_) {
      showStatus(form.getAttribute("data-error") || "No pudimos guardar el correo. Probá de nuevo.", true);
      if (submitBtn) submitBtn.disabled = false;
    }
  });
})();
