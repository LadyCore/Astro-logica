(() => {
  const root = document.getElementById("horoscope-personal-root");
  if (!root) return;

  let boot;
  try {
    boot = JSON.parse(root.getAttribute("data-boot") || "{}");
  } catch (_) {
    return;
  }

  const LS_FP = "astro_horoscope_fp";
  const i18n = boot.i18n || {};
  const packCfg = boot.pack && typeof boot.pack === "object" ? boot.pack : null;
  const form = document.getElementById("horoscope-personal-form");
  const fpInput = document.getElementById("horoscope-fingerprint");
  const quotaLine = document.getElementById("horoscope-quota-line");

  const noticeRoot = document.getElementById("horoscope-notice-root");
  const noticeBackdrop = document.getElementById("horoscope-notice-backdrop");
  const noticeClose = document.getElementById("horoscope-notice-close");
  const packCtaBtn = document.getElementById("horoscope-notice-pack-cta");
  const noticeLead = document.getElementById("horoscope-notice-lead");
  const noticePrice = document.getElementById("horoscope-notice-price");
  const noticeHint = document.getElementById("horoscope-notice-hint");

  let packLoading = false;
  let checkoutUrl = null;

  const fingerprint = ensureFingerprint();
  if (fpInput) fpInput.value = fingerprint;

  if (boot.pay_required) {
    openNotice();
  }

  refreshQuota();

  if (form) {
    form.addEventListener("submit", () => {
      if (fpInput) fpInput.value = fingerprint;
    });
  }

  if (noticeClose) noticeClose.addEventListener("click", closeNotice);
  if (noticeBackdrop) noticeBackdrop.addEventListener("click", closeNotice);
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") closeNotice();
  });

  if (packCtaBtn) {
    packCtaBtn.addEventListener("click", async () => {
      if (packLoading) return;
      if (checkoutUrl) {
        window.location.href = checkoutUrl;
        return;
      }
      if (!boot.pack_endpoint) return;
      packLoading = true;
      packCtaBtn.disabled = true;
      packCtaBtn.textContent = i18n.loading || "…";
      try {
        const res = await fetch(boot.pack_endpoint, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify({ fingerprint }),
        });
        const data = await res.json().catch(() => ({}));
        if (data.quota) applyQuota(data.quota);
        if (!res.ok || data.error) {
          if (noticeLead) {
            noticeLead.textContent =
              data.message || i18n.error || i18n.unavailable || "Error";
          }
          if (noticeHint && packCfg && packCfg.contact_email) {
            noticeHint.textContent = (i18n.hint || "").replace(
              ":email",
              packCfg.contact_email
            );
          }
          return;
        }
        if (data.checkout_url) {
          checkoutUrl = data.checkout_url;
          window.location.href = checkoutUrl;
          return;
        }
        if (data.limited === false) {
          closeNotice();
          return;
        }
        if (noticeLead) noticeLead.textContent = i18n.unavailable || "Pago no disponible";
      } catch (_) {
        if (noticeLead) noticeLead.textContent = i18n.error || "Error";
      } finally {
        packLoading = false;
        packCtaBtn.disabled = false;
        packCtaBtn.textContent = i18n.cta || "Pagar";
      }
    });
  }

  function ensureFingerprint() {
    try {
      let fp = localStorage.getItem(LS_FP);
      if (!fp || !/^[a-zA-Z0-9_-]{8,64}$/.test(fp)) {
        fp =
          "h" +
          Math.random().toString(36).slice(2) +
          Date.now().toString(36) +
          Math.random().toString(36).slice(2);
        fp = fp.replace(/[^a-zA-Z0-9_-]/g, "").slice(0, 48);
        localStorage.setItem(LS_FP, fp);
      }
      return fp;
    } catch (_) {
      return "anon" + Date.now().toString(36);
    }
  }

  function applyQuota(quota) {
    if (!quota || typeof quota !== "object") return;
    const remaining =
      typeof quota.remaining === "number"
        ? quota.remaining
        : Math.max(0, (quota.limit || 1) - (quota.used || 0));
    if (quotaLine && i18n.remaining) {
      quotaLine.textContent = String(i18n.remaining).replace(
        ":count",
        String(remaining)
      );
    }
  }

  async function refreshQuota() {
    if (!boot.quota_endpoint) return;
    try {
      const res = await fetch(boot.quota_endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ fingerprint }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.quota) applyQuota(data.quota);
    } catch (_) {}
  }

  function openNotice() {
    if (!noticeRoot) return;
    noticeRoot.hidden = false;
    document.body.classList.add("has-astro-notice");
    if (noticePrice && packCfg) {
      const amount = (i18n.amount || "")
        .replace(":ars", String(packCfg.price_ars || ""))
        .replace(":currency", String(packCfg.currency || "ARS"));
      const usd = (i18n.amount_usd || "").replace(
        ":usd",
        String(packCfg.price_usd || "1.25")
      );
      noticePrice.textContent = [amount, usd].filter(Boolean).join(" · ");
    }
    if (packCtaBtn) {
      const enabled = !!(packCfg && packCfg.enabled);
      packCtaBtn.hidden = false;
      packCtaBtn.disabled = !enabled;
      packCtaBtn.textContent = enabled
        ? i18n.cta || "Pagar"
        : i18n.unavailable || "Pago no disponible";
    }
  }

  function closeNotice() {
    if (!noticeRoot) return;
    noticeRoot.hidden = true;
    document.body.classList.remove("has-astro-notice");
  }
})();
