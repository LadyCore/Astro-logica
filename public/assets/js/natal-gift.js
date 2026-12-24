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

  const confirmRoot = document.getElementById("natal-gift-confirm-root");
  const confirmBackdrop = document.getElementById("natal-gift-confirm-backdrop");
  const confirmYes = document.getElementById("natal-gift-confirm-yes");
  const confirmNo = document.getElementById("natal-gift-confirm-no");

  let emailSaved = false;
  let declining = false;

  const closeAll = () => {
    root.hidden = true;
    if (confirmRoot) confirmRoot.hidden = true;
    document.body.classList.remove("has-astro-notice");
  };

  const showEmailPopup = () => {
    if (confirmRoot) confirmRoot.hidden = true;
    root.hidden = false;
    document.body.classList.add("has-astro-notice");
    if (emailInput && !emailSaved) {
      window.setTimeout(() => emailInput.focus(), 40);
    }
  };

  const askToDecline = () => {
    if (emailSaved) {
      closeAll();
      return;
    }
    root.hidden = true;
    if (confirmRoot) confirmRoot.hidden = false;
    document.body.classList.add("has-astro-notice");
    if (confirmYes) {
      window.setTimeout(() => confirmYes.focus(), 40);
    }
  };

  const showStatus = (text, isError) => {
    if (!statusEl) return;
    statusEl.hidden = !text;
    statusEl.textContent = text || "";
    statusEl.classList.toggle("is-error", Boolean(isError));
  };

  if (closeBtn) closeBtn.addEventListener("click", askToDecline);
  if (skipBtn) skipBtn.addEventListener("click", askToDecline);
  if (backdrop) backdrop.addEventListener("click", askToDecline);

  if (confirmNo) confirmNo.addEventListener("click", showEmailPopup);
  if (confirmBackdrop) confirmBackdrop.addEventListener("click", showEmailPopup);

  const declineGift = async () => {
    if (declining) return;
    declining = true;
    const token = tokenInput ? tokenInput.value : "";
    if (confirmYes) confirmYes.disabled = true;
    try {
      const res = await fetch("/carta-astral/regalo-declinar", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ claim_token: token }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        if (confirmYes) confirmYes.disabled = false;
        declining = false;
        return;
      }
      closeAll();
    } catch (_) {
      if (confirmYes) confirmYes.disabled = false;
      declining = false;
    }
  };

  if (confirmYes) confirmYes.addEventListener("click", declineGift);

  document.addEventListener("keydown", (e) => {
    if (e.key !== "Escape") return;
    if (confirmRoot && !confirmRoot.hidden) {
      showEmailPopup();
      return;
    }
    if (!root.hidden) askToDecline();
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
      emailSaved = true;
      if (lead) lead.textContent = data.message || lead.textContent;
      form.hidden = true;
      showStatus("", false);
      window.setTimeout(closeAll, 1800);
    } catch (_) {
      showStatus(form.getAttribute("data-error") || "No pudimos guardar el correo. Probá de nuevo.", true);
      if (submitBtn) submitBtn.disabled = false;
    }
  });
})();
