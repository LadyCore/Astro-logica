(() => {
  const root = document.getElementById("astro-chat-root");
  if (!root) return;

  let boot;
  try {
    boot = JSON.parse(root.getAttribute("data-boot") || "{}");
  } catch (_) {
    return;
  }
  if (!boot || !boot.profile || !boot.endpoint) return;

  const LS_QUOTA = "astro_chat_quota";
  const LS_FP = "astro_chat_fp";
  const LS_RATE = "astro_chat_rate_invite";
  const COOKIE_QUOTA = "astro_chat_quota";
  const i18n = boot.i18n || {};
  const packCfg = boot.pack && typeof boot.pack === "object" ? boot.pack : null;
  const personKey =
    boot.person_key ||
    normalizePersonKey((boot.profile && boot.profile.name) || "");
  const sobreUrl = boot.sobre_url || "/sobre";

  const openBtn = document.getElementById("astro-chat-open");
  const closeBtn = document.getElementById("astro-chat-close");
  const backdrop = document.getElementById("astro-chat-backdrop");
  const panel = document.getElementById("astro-chat-panel");
  const form = document.getElementById("astro-chat-form");
  const input = document.getElementById("astro-chat-input");
  const sendBtn = document.getElementById("astro-chat-send");
  const messages = document.getElementById("astro-chat-messages");
  const statusEl = document.getElementById("astro-chat-status");
  const quotaEl = document.getElementById("astro-chat-quota");
  const packPanel = document.getElementById("astro-chat-pack");
  const packPanelTitle = document.getElementById("astro-chat-pack-title");
  const packPanelLead = document.getElementById("astro-chat-pack-lead");
  const packPanelPrice = document.getElementById("astro-chat-pack-price");
  const packPanelCta = document.getElementById("astro-chat-pack-cta");

  const noticeRoot = document.getElementById("astro-notice-root");
  const noticeBackdrop = document.getElementById("astro-notice-backdrop");
  const noticeClose = document.getElementById("astro-notice-close");
  const noticePay = document.getElementById("astro-notice-pay");
  const noticeRate = document.getElementById("astro-notice-rate");
  const noticeTitle = document.getElementById("astro-notice-title");
  const noticeLead = document.getElementById("astro-notice-lead");
  const noticePrice = document.getElementById("astro-notice-price");
  const noticeHint = document.getElementById("astro-notice-hint");
  const packCtaBtn = document.getElementById("astro-notice-pack-cta");
  const rateTitleEl = document.getElementById("astro-notice-rate-title");
  const rateLeadEl = document.getElementById("astro-notice-rate-lead");
  const rateCtaEl = document.getElementById("astro-notice-rate-cta");

  let conversationId = null;
  let busy = false;
  let packLoading = false;
  let packRequested = false;
  let checkoutUrl = null;
  let noticeMode = null; // "pay" | "rate" | null
  let buyPromptTimer = null;
  let buyPanelTimer = null;
  let deferBuyPrompt = false;
  const BUY_PANEL_DELAY_MS = 700;
  const BUY_PROMPT_DELAY_MS = 6500;
  let freeCap = Math.max(1, Number(boot.free) || 1);
  let bonus = Math.max(0, Number(boot.bonus) || 0);
  // Server boot is authoritative for paid credits; localStorage may only raise used.
  let limit = Math.max(1, Number(boot.limit) || freeCap);
  let used = Math.max(0, Number(boot.used) || 0);
  const storedUsed = readStoredUsed(personKey);
  if (storedUsed > used) used = storedUsed;
  // If server says we still have remaining (after payment), never stay blocked on stale LS.
  if (typeof boot.remaining === "number" && boot.remaining > 0) {
    used = Math.min(used, Math.max(0, limit - boot.remaining));
  }
  persistUsed(used);

  const fingerprint = ensureFingerprint();
  const chartType = String((boot.chart && boot.chart.type) || "natal").toLowerCase();
  // Solar/transit/synastry/composite: inject chart context every turn so natal thread
  // memory cannot overwrite the on-screen relationship / return / transit chart.
  const statelessChart =
    chartType === "solar" ||
    chartType === "transit" ||
    chartType === "synastry" ||
    chartType === "composite";

  function remaining() {
    return Math.max(0, limit - used);
  }

  function normalizePersonKey(name) {
    let s = String(name || "")
      .trim()
      .toLowerCase()
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "");
    s = s.replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "");
    return (s || "anon").slice(0, 48);
  }

  function readQuotaRecord() {
    try {
      const raw = localStorage.getItem(LS_QUOTA);
      if (raw) {
        const data = JSON.parse(raw);
        if (data && typeof data === "object") return data;
      }
    } catch (_) {}
    const m = document.cookie.match(/(?:^|;\s*)astro_chat_quota=([^;]+)/);
    if (m) {
      try {
        return JSON.parse(decodeURIComponent(m[1]));
      } catch (_) {}
    }
    return null;
  }

  function readStoredUsed(key) {
    const data = readQuotaRecord();
    if (!data) return 0;
    const storedKey = normalizePersonKey(data.k || "");
    if (storedKey !== key) return 0; // different person → fresh free queries
    return Math.max(0, parseInt(data.u, 10) || 0);
  }

  function persistUsed(next) {
    used = Math.max(0, next);
    const payload = JSON.stringify({ k: personKey, u: used });
    try {
      localStorage.setItem(LS_QUOTA, payload);
      localStorage.removeItem("astro_chat_used"); // drop legacy flat counter
    } catch (_) {}
    document.cookie =
      COOKIE_QUOTA +
      "=" +
      encodeURIComponent(payload) +
      ";path=/;max-age=2592000;samesite=lax";
    document.cookie = "astro_chat_used=;path=/;max-age=0;samesite=lax";
  }

  function applyQuota(quota) {
    if (!quota || typeof quota !== "object") return;
    if (typeof quota.free === "number" && quota.free > 0) {
      freeCap = quota.free;
    }
    if (typeof quota.bonus === "number" && quota.bonus >= 0) {
      bonus = quota.bonus;
    }
    if (typeof quota.limit === "number" && quota.limit > 0) {
      limit = quota.limit;
    }
    if (typeof quota.used === "number") {
      persistUsed(quota.used);
    } else if (typeof quota.remaining === "number" && quota.remaining >= 0) {
      persistUsed(Math.max(0, limit - quota.remaining));
    }
  }

  async function refreshQuotaFromServer() {
    if (!boot.quota_endpoint) return;
    try {
      const res = await fetch(boot.quota_endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          fingerprint,
          profile: { name: (boot.profile && boot.profile.name) || "" },
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.quota) {
        applyQuota(data.quota);
        syncQuotaUi();
      }
    } catch (_) {
      // keep boot quota
    }
  }

  function ensureFingerprint() {
    try {
      const cached = localStorage.getItem(LS_FP);
      if (cached && /^[a-zA-Z0-9_-]{8,64}$/.test(cached)) return cached;
    } catch (_) {}

    const parts = [
      navigator.userAgent || "",
      navigator.language || "",
      String(screen.width || 0),
      String(screen.height || 0),
      String(screen.colorDepth || 0),
      Intl.DateTimeFormat().resolvedOptions().timeZone || "",
    ].join("|");
    let hash = 2166136261;
    for (let i = 0; i < parts.length; i++) {
      hash ^= parts.charCodeAt(i);
      hash = Math.imul(hash, 16777619);
    }
    const fp = ("fp" + (hash >>> 0).toString(16) + parts.length.toString(16)).slice(
      0,
      32
    );
    try {
      localStorage.setItem(LS_FP, fp);
    } catch (_) {}
    return fp;
  }

  function remainingLabel(count) {
    const template = i18n.remaining || "Queries left: :count";
    return template.replace(":count", String(count));
  }

  function fillTemplate(template, vars) {
    let out = String(template || "");
    Object.keys(vars || {}).forEach((key) => {
      out = out.replace(new RegExp(":" + key, "g"), String(vars[key]));
    });
    return out;
  }

  function formatArsAmount(value) {
    const n = Math.round(Number(value));
    if (!Number.isFinite(n) || n <= 0) {
      return String(value || "");
    }
    try {
      return n.toLocaleString("es-AR");
    } catch (_) {
      return String(n);
    }
  }

  function hadPaidCredits() {
    return bonus > 0 || used > freeCap;
  }

  function rateInviteSeen() {
    try {
      const raw = localStorage.getItem(LS_RATE);
      if (!raw) return false;
      const data = JSON.parse(raw);
      return data && data.k === personKey && data.v === 1;
    } catch (_) {
      return false;
    }
  }

  function markRateInviteSeen() {
    try {
      localStorage.setItem(LS_RATE, JSON.stringify({ k: personKey, v: 1 }));
    } catch (_) {}
  }

  function closeNotice() {
    if (!noticeRoot) return;
    noticeRoot.hidden = true;
    noticeMode = null;
    if (noticePay) noticePay.hidden = true;
    if (noticeRate) noticeRate.hidden = true;
    document.body.classList.remove("has-astro-notice");
  }

  function openNotice(mode) {
    if (!noticeRoot) return;
    noticeMode = mode;
    noticeRoot.hidden = false;
    document.body.classList.add("has-astro-notice");
    if (noticePay) noticePay.hidden = mode !== "pay";
    if (noticeRate) noticeRate.hidden = mode !== "rate";
  }

  function renderPayNotice(pack, url) {
    const queries = (pack && pack.queries) || 3;
    const enabled = !!(pack && pack.enabled);
    const contact = (pack && pack.contact_email) || "astro.logica.uge@gmail.com";

    if (noticeTitle) {
      noticeTitle.textContent = fillTemplate(i18n.pack_title || "", {
        count: queries,
      });
    }

    if (!enabled) {
      if (noticeLead) {
        noticeLead.textContent =
          (i18n.limit || "") +
          " " +
          (i18n.pack_unavailable || "");
      }
      if (noticePrice) noticePrice.textContent = "";
      if (packCtaBtn) packCtaBtn.hidden = true;
      if (noticeHint) {
        noticeHint.textContent = fillTemplate(i18n.pack_support || "", {
          email: contact,
        });
      }
      openNotice("pay");
      return;
    }

    if (noticeLead) {
      const limitLine = i18n.limit || "";
      const packLead = fillTemplate(i18n.pack_lead || "", {
        count: queries,
        usd: (pack && pack.price_usd) || "1.25",
      });
      noticeLead.textContent = [limitLine, packLead].filter(Boolean).join(" ");
    }
    if (noticePrice) {
      const arsRaw = (pack && pack.price_ars) || "";
      const ars = formatArsAmount(arsRaw);
      const currency = (pack && pack.currency) || "ARS";
      const usd = (pack && pack.price_usd) || "1.25";
      const amountLine = fillTemplate(i18n.pack_amount || "", {
        ars: ars,
        currency: currency,
      });
      const usdLine = fillTemplate(i18n.pack_amount_usd || "", { usd: usd });
      const fxNote =
        pack && pack.fx_tracks_oficial
          ? i18n.pack_fx_note || ""
          : "";
      noticePrice.textContent = [amountLine, usdLine, fxNote]
        .filter(Boolean)
        .join(" · ");
    }
    if (packCtaBtn) {
      packCtaBtn.hidden = false;
      packCtaBtn.disabled = packLoading;
      packCtaBtn.textContent = i18n.pack_cta || "Pagar con Mercado Pago";
    }
    if (noticeHint) {
      noticeHint.textContent = fillTemplate(i18n.pack_hint || "", {
        email: contact,
      });
    }
    checkoutUrl = url || checkoutUrl || null;
    renderBuyPrompt(pack);
    openNotice("pay");
  }

  function renderRateNotice() {
    if (rateTitleEl) {
      rateTitleEl.textContent = i18n.rate_title || "";
    }
    if (rateLeadEl) {
      const paidLine = i18n.limit_paid || "";
      const invite = i18n.rate_lead || "";
      rateLeadEl.textContent = [paidLine, invite].filter(Boolean).join(" ");
    }
    if (rateCtaEl) {
      rateCtaEl.textContent = i18n.rate_cta || "";
      rateCtaEl.setAttribute("href", sobreUrl);
    }
    markRateInviteSeen();
    openNotice("rate");
  }

  async function ensurePackCheckout() {
    if (remaining() > 0) {
      if (noticeMode === "pay") closeNotice();
      return null;
    }
    if (checkoutUrl) {
      renderPayNotice(boot.pack || packCfg, checkoutUrl);
      return checkoutUrl;
    }
    // Always show panel (enabled checkout or clear "no disponible").
    if (!packCfg || !packCfg.enabled) {
      renderPayNotice(packCfg || { enabled: false, queries: 3 }, null);
      return null;
    }
    if (!boot.pack_endpoint) {
      renderPayNotice({ enabled: false, queries: 3 }, null);
      return null;
    }
    if (packLoading || packRequested) {
      renderPayNotice(boot.pack || packCfg, checkoutUrl);
      return checkoutUrl;
    }
    packLoading = true;
    packRequested = true;
    renderPayNotice(packCfg, null);
    if (noticeLead) {
      noticeLead.textContent = i18n.pack_loading || noticeLead.textContent;
    }
    try {
      const res = await fetch(boot.pack_endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          fingerprint,
          profile: { name: (boot.profile && boot.profile.name) || "" },
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (data.pack) {
        boot.pack = data.pack;
      }
      if (data.quota) applyQuota(data.quota);

      // Unlocked since last paint — clear pack UI.
      if (remaining() > 0 || data.limited === false) {
        checkoutUrl = null;
        packRequested = false;
        closeNotice();
        syncQuotaUi();
        return null;
      }

      if (!res.ok || data.error) {
        packRequested = false;
        if (data.code === "pack_not_configured") {
          renderPayNotice(
            Object.assign({}, boot.pack || packCfg || {}, { enabled: false }),
            null
          );
          return null;
        }
        renderPayNotice(boot.pack || packCfg, null);
        if (noticeHint) {
          noticeHint.textContent = data.message || i18n.pack_error || "";
        }
        return null;
      }

      checkoutUrl = data.checkout_url || null;
      renderPayNotice(data.pack || packCfg, checkoutUrl);
      return checkoutUrl;
    } catch (_) {
      packRequested = false;
      renderPayNotice(boot.pack || packCfg, null);
      if (noticeHint) {
        noticeHint.textContent = i18n.pack_error || "";
      }
      return null;
    } finally {
      packLoading = false;
      if (packCtaBtn) packCtaBtn.disabled = false;
      syncQuotaUi(true);
    }
  }

  function packPriceLine(pack) {
    const arsRaw = (pack && pack.price_ars) || "";
    const ars = formatArsAmount(arsRaw);
    const currency = (pack && pack.currency) || "ARS";
    const usd = (pack && pack.price_usd) || "1.25";
    const amountLine = fillTemplate(i18n.pack_amount || "", {
      ars: ars,
      currency: currency,
    });
    const usdLine = fillTemplate(i18n.pack_amount_usd || "", { usd: usd });
    const fxNote =
      pack && pack.fx_tracks_oficial ? i18n.pack_fx_note || "" : "";
    return [amountLine, usdLine, fxNote].filter(Boolean).join(" · ");
  }

  function hideBuyPrompt() {
    if (buyPromptTimer) {
      clearTimeout(buyPromptTimer);
      buyPromptTimer = null;
    }
    if (buyPanelTimer) {
      clearTimeout(buyPanelTimer);
      buyPanelTimer = null;
    }
    deferBuyPrompt = false;
    if (packPanel) packPanel.hidden = true;
    root.classList.remove("has-pack");
  }

  function renderBuyPrompt(pack) {
    if (!packPanel || remaining() > 0 || hadPaidCredits()) {
      hideBuyPrompt();
      return;
    }
    const cfg = pack || boot.pack || packCfg || {};
    const queries = cfg.queries || 3;
    const enabled = !!cfg.enabled;
    if (packPanelTitle) {
      packPanelTitle.textContent = fillTemplate(i18n.pack_title || "", {
        count: queries,
      });
    }
    if (packPanelLead) {
      packPanelLead.textContent = [i18n.limit || "", enabled ? "" : i18n.pack_unavailable || ""]
        .filter(Boolean)
        .join(" ");
    }
    if (packPanelPrice) {
      // Keep the panel prompt short so the free answer stays readable.
      packPanelPrice.textContent = "";
      packPanelPrice.hidden = true;
    }
    if (packPanelCta) {
      packPanelCta.hidden = false;
      packPanelCta.disabled = packLoading;
      packPanelCta.textContent = enabled
        ? i18n.pack_cta || "Pagar con Mercado Pago"
        : i18n.pack_unavailable || "";
    }
    packPanel.hidden = false;
    root.classList.add("has-pack");
  }

  function scheduleBuyPromptAfterAnswer() {
    if (remaining() > 0) {
      hideBuyPrompt();
      return;
    }
    if (hadPaidCredits()) {
      hideBuyPrompt();
      return;
    }
    // Paint the free answer first, then show how to buy more questions.
    deferBuyPrompt = true;
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        scrollLatestAnswerIntoView();
        if (buyPanelTimer) clearTimeout(buyPanelTimer);
        buyPanelTimer = setTimeout(() => {
          buyPanelTimer = null;
          deferBuyPrompt = false;
          if (remaining() <= 0 && !hadPaidCredits()) {
            renderBuyPrompt(boot.pack || packCfg);
            scrollLatestAnswerIntoView();
          }
        }, BUY_PANEL_DELAY_MS);
        if (buyPromptTimer) clearTimeout(buyPromptTimer);
        buyPromptTimer = setTimeout(() => {
          buyPromptTimer = null;
          if (remaining() <= 0 && !hadPaidCredits() && noticeMode === null) {
            showLimitNotice({ afterPaid: false });
          }
        }, BUY_PROMPT_DELAY_MS);
      });
    });
  }

  function showLimitNotice(opts) {
    const options = opts || {};
    const afterPaid = !!options.afterPaid || (hadPaidCredits() && remaining() <= 0);
    if (afterPaid) {
      if (!rateInviteSeen() || options.forceRate) {
        renderRateNotice();
        return;
      }
      // Already invited once this person — fall back to pay pack if they want more.
      ensurePackCheckout();
      return;
    }
    ensurePackCheckout();
  }

  function syncQuotaUi(fromPackFetch) {
    const left = remaining();
    if (quotaEl) {
      quotaEl.textContent = remainingLabel(left);
      quotaEl.classList.toggle("is-limited", left <= 0);
    }
    const blocked = left <= 0;
    // Keep the composer usable after the free answer so a later question can
    // open the pay popup. Only lock it while a request is in flight.
    if (input) input.disabled = busy;
    if (sendBtn) sendBtn.disabled = busy;
    if (!blocked) {
      checkoutUrl = null;
      packRequested = false;
      hideBuyPrompt();
      if (noticeMode === "pay") closeNotice();
    } else if (!hadPaidCredits() && !deferBuyPrompt) {
      renderBuyPrompt(boot.pack || packCfg);
    } else if (hadPaidCredits()) {
      hideBuyPrompt();
    }
  }

  function showStatus(text, kind) {
    if (!statusEl) return;
    if (!text) {
      statusEl.hidden = true;
      statusEl.textContent = "";
      statusEl.className = "astro-chat-status";
      return;
    }
    // Limit / pay copy belongs in the page popup — keep chat status for loading/errors only.
    if (kind === "error" && (text === (i18n.limit || "") || text === (i18n.limit_paid || ""))) {
      statusEl.hidden = true;
      statusEl.textContent = "";
      statusEl.className = "astro-chat-status";
      return;
    }
    statusEl.hidden = false;
    statusEl.textContent = text;
    statusEl.className = "astro-chat-status is-" + (kind || "info");
  }

  function scrollLatestAnswerIntoView() {
    if (!messages) return;
    const bubbles = messages.querySelectorAll(".astro-chat-bubble.is-assistant");
    const last = bubbles.length ? bubbles[bubbles.length - 1] : null;
    if (last && typeof last.scrollIntoView === "function") {
      last.scrollIntoView({ block: "nearest", inline: "nearest" });
    }
    messages.scrollTop = messages.scrollHeight;
  }

  function appendMessage(role, text) {
    if (!messages || !text) return;
    const row = document.createElement("div");
    row.className = "astro-chat-bubble is-" + role;
    row.textContent = text;
    messages.appendChild(row);
    scrollLatestAnswerIntoView();
  }

  function setOpen(open) {
    if (!panel || !openBtn) return;
    // Never leave the panel visible unless the user explicitly opened it.
    panel.hidden = !open;
    if (backdrop) backdrop.hidden = !open;
    root.classList.toggle("is-open", open);
    openBtn.setAttribute("aria-expanded", open ? "true" : "false");
    if (open) {
      setTimeout(() => input && input.focus(), 80);
    }
  }

  // After calculate: show ONLY the closed FAB. Never auto-open the panel.
  setOpen(false);
  root.hidden = false;
  if (openBtn) {
    const playFabEnter = () => {
      openBtn.classList.remove("is-enter");
      // Double rAF so layout/paint finish before the exaggerated bounce.
      void openBtn.offsetWidth;
      requestAnimationFrame(() => {
        requestAnimationFrame(() => {
          openBtn.classList.add("is-enter");
        });
      });
    };
    playFabEnter();
    openBtn.addEventListener(
      "animationend",
      (ev) => {
        if (ev && ev.animationName && ev.animationName !== "astro-chat-fab-enter") {
          return;
        }
        openBtn.classList.remove("is-enter");
      },
      { once: true }
    );
  }
  appendMessage("assistant", i18n.welcome || "");
  syncQuotaUi();
  // Re-read server credits after payment / admin Activar without full reload races.
  refreshQuotaFromServer();

  openBtn &&
    openBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      setOpen(!root.classList.contains("is-open"));
    });
  closeBtn && closeBtn.addEventListener("click", () => setOpen(false));
  backdrop && backdrop.addEventListener("click", () => setOpen(false));
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      if (noticeRoot && !noticeRoot.hidden) {
        closeNotice();
        return;
      }
      if (root.classList.contains("is-open")) {
        setOpen(false);
      }
    }
  });

  noticeClose && noticeClose.addEventListener("click", () => closeNotice());
  noticeBackdrop && noticeBackdrop.addEventListener("click", () => closeNotice());

  async function startPackCheckout() {
    if (packLoading) return;
    if (!checkoutUrl) {
      const url = await ensurePackCheckout();
      if (!url) return;
    }
    if (checkoutUrl) {
      window.location.href = checkoutUrl;
    }
  }

  packCtaBtn &&
    packCtaBtn.addEventListener("click", () => {
      startPackCheckout();
    });
  packPanelCta &&
    packPanelCta.addEventListener("click", () => {
      showLimitNotice({ afterPaid: hadPaidCredits() });
    });

  form &&
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (busy) return;
      if (remaining() <= 0) {
        showLimitNotice({ afterPaid: hadPaidCredits() });
        syncQuotaUi();
        return;
      }

      const message = (input.value || "").trim();
      if (!message) return;

      const usedBefore = used;
      const bonusBefore = bonus;
      busy = true;
      syncQuotaUi();
      appendMessage("user", message);
      input.value = "";
      showStatus(i18n.loading || "", "loading");

      const idempotency =
        "chat-" +
        Date.now().toString(36) +
        "-" +
        Math.random().toString(36).slice(2, 10);

      try {
        const payload = {
          message,
          profile: boot.profile,
          // Always re-send calculated placements (incl. Asc) so every turn matches the UI.
          chart: boot.chart || null,
          // Product replies are always Spanish (UI i18n may still be EN).
          locale: "es",
          fingerprint,
          idempotency_key: idempotency,
        };
        // Natal keeps thread memory; solar/transit omit conversation_id (server uses memory=request).
        if (!statelessChart && conversationId) {
          payload.conversation_id = conversationId;
        }

        const res = await fetch(boot.endpoint, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify(payload),
        });
        const data = await res.json().catch(() => ({}));

        if (!res.ok || data.error) {
          if (res.status === 429 || data.code === "chat_limit") {
            if (data.quota) applyQuota(data.quota);
            else persistUsed(limit);
            if (data.pack) boot.pack = data.pack;
            showLimitNotice({
              afterPaid: hadPaidCredits(),
              forceRate: bonusBefore > 0 || usedBefore >= freeCap,
            });
          } else {
            showStatus(data.message || i18n.error || "", "error");
          }
          return;
        }

        if (!statelessChart && data.conversation_id) {
          conversationId = data.conversation_id;
        }
        if (data.quota) {
          applyQuota(data.quota);
        } else {
          persistUsed(used + 1);
        }
        appendMessage("assistant", data.reply || "");
        showStatus("", "");
        if (remaining() <= 0 && !hadPaidCredits()) {
          // Answer first; buy prompt after it is on screen. Do not cover it yet.
          scheduleBuyPromptAfterAnswer();
        }
      } catch (_) {
        showStatus(i18n.error || "", "error");
      } finally {
        busy = false;
        syncQuotaUi();
      }
    });

  input &&
    input.addEventListener("keydown", (e) => {
      if (e.key === "Enter" && !e.shiftKey) {
        e.preventDefault();
        form && form.requestSubmit();
      }
    });
})();
