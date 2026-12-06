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
  const COOKIE_QUOTA = "astro_chat_quota";
  const i18n = boot.i18n || {};
  const packCfg = boot.pack && typeof boot.pack === "object" ? boot.pack : null;
  const personKey =
    boot.person_key ||
    normalizePersonKey((boot.profile && boot.profile.name) || "");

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
  const packEl = document.getElementById("astro-chat-pack");
  const packTitleEl = document.getElementById("astro-chat-pack-title");
  const packLeadEl = document.getElementById("astro-chat-pack-lead");
  const packBankEl = document.getElementById("astro-chat-pack-bank");
  const packCodeLabelEl = document.getElementById("astro-chat-pack-code-label");
  const packCodeEl = document.getElementById("astro-chat-pack-code");
  const packHintEl = document.getElementById("astro-chat-pack-hint");
  const packCopyBtn = document.getElementById("astro-chat-pack-copy");

  let conversationId = null;
  let busy = false;
  let packLoading = false;
  let packRequested = false;
  let redeemCode = null;
  // Server boot is authoritative for paid credits; localStorage may only raise used.
  let limit = Math.max(1, Number(boot.limit) || 3);
  let used = Math.max(0, Number(boot.used) || 0);
  const storedUsed = readStoredUsed(personKey);
  if (storedUsed > used) used = storedUsed;
  // If server says we still have remaining (after Activar), never stay blocked on stale LS.
  if (typeof boot.remaining === "number" && boot.remaining > 0) {
    used = Math.min(used, Math.max(0, limit - boot.remaining));
  }
  persistUsed(used);

  const fingerprint = ensureFingerprint();
  const chartType = String((boot.chart && boot.chart.type) || "natal").toLowerCase();
  // Solar/transit: FreeAstroAPI has no solar-return chat tool; each turn is stateless with
  // full calculated placements so natal thread memory cannot overwrite the on-screen chart.
  const statelessChart = chartType === "solar" || chartType === "transit";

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

  function bankRows(pack) {
    const rows = [];
    if (pack.holder) {
      rows.push([i18n.pack_holder || "Holder", pack.holder]);
    }
    if (pack.alias && pack.alias !== "—") {
      rows.push([i18n.pack_alias || "Alias", pack.alias]);
    }
    if (pack.cbu && pack.cbu !== "—") {
      rows.push([i18n.pack_cbu || "CBU", pack.cbu]);
    }
    if (pack.contact_email) {
      rows.push([i18n.pack_email || "Email", pack.contact_email]);
    }
    if (pack.price_ars) {
      rows.push([
        fillTemplate(i18n.pack_amount_ars || "ARS :ars", { ars: pack.price_ars }),
        "",
      ]);
    }
    rows.push([
      fillTemplate(i18n.pack_amount_usd || "USD :usd", { usd: pack.price_usd || "1.25" }),
      "",
    ]);
    return rows;
  }

  function setPackVisible(visible) {
    root.classList.toggle("has-pack", !!visible);
    if (packEl && !visible) packEl.hidden = true;
  }

  function renderPackPanel(pack, code) {
    if (!packEl || !pack || !pack.enabled) {
      setPackVisible(false);
      return;
    }
    const queries = pack.queries || 3;
    if (packTitleEl) {
      packTitleEl.textContent = fillTemplate(i18n.pack_title || "", {
        count: queries,
      });
    }
    if (packLeadEl) {
      packLeadEl.textContent = fillTemplate(i18n.pack_lead || "", {
        usd: pack.price_usd || "1.25",
      });
    }
    if (packBankEl) {
      packBankEl.innerHTML = "";
      bankRows(pack).forEach(([label, value]) => {
        const li = document.createElement("li");
        if (value) {
          const strong = document.createElement("strong");
          strong.textContent = label + ": ";
          li.appendChild(strong);
          li.appendChild(document.createTextNode(value));
        } else {
          li.textContent = label;
        }
        packBankEl.appendChild(li);
      });
    }
    if (packCodeLabelEl) {
      packCodeLabelEl.textContent = i18n.pack_code_label || "";
    }
    if (packCodeEl) {
      packCodeEl.textContent = code || "······";
    }
    if (packHintEl) {
      packHintEl.textContent = fillTemplate(i18n.pack_code_hint || "", {
        email: pack.contact_email || "astro.logica.uge@gmail.com",
      });
    }
    if (packCopyBtn) {
      packCopyBtn.hidden = !code;
      packCopyBtn.textContent = i18n.pack_copy || "Copy";
    }
    packEl.hidden = false;
    setPackVisible(true);
  }

  async function ensurePackCode(seedCode) {
    if (remaining() > 0) {
      setPackVisible(false);
      showStatus("", "");
      return null;
    }
    if (redeemCode) {
      renderPackPanel(boot.pack || packCfg, redeemCode);
      return redeemCode;
    }
    if (seedCode) {
      redeemCode = seedCode;
      packRequested = true;
      renderPackPanel(boot.pack || packCfg, redeemCode);
      return redeemCode;
    }
    if (!packCfg || !packCfg.enabled || !boot.pack_endpoint) {
      setPackVisible(false);
      return null;
    }
    if (packLoading || packRequested) {
      if (redeemCode && remaining() <= 0) {
        renderPackPanel(boot.pack || packCfg, redeemCode);
      }
      return redeemCode;
    }
    packLoading = true;
    packRequested = true;
    renderPackPanel(packCfg, null);
    showStatus(i18n.pack_loading || "", "loading");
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
      if (!res.ok || data.error) {
        packRequested = false;
        showStatus(data.message || i18n.pack_error || "", "error");
        return null;
      }
      if (data.quota) applyQuota(data.quota);
      if (data.pack) {
        boot.pack = data.pack;
      }
      // Unlocked since last paint — clear pack UI (do not mint/show a new code).
      if (remaining() > 0 || data.limited === false || !data.code) {
        redeemCode = null;
        packRequested = false;
        setPackVisible(false);
        showStatus("", "");
        syncQuotaUi();
        return null;
      }
      redeemCode = data.code || null;
      renderPackPanel(data.pack || packCfg, redeemCode);
      showStatus(i18n.limit || "", "error");
      return redeemCode;
    } catch (_) {
      packRequested = false;
      showStatus(i18n.pack_error || "", "error");
      return null;
    } finally {
      packLoading = false;
      syncQuotaUi(true);
    }
  }

  function syncQuotaUi(fromPackFetch) {
    const left = remaining();
    if (quotaEl) {
      quotaEl.textContent = remainingLabel(left);
      quotaEl.classList.toggle("is-limited", left <= 0);
    }
    const blocked = left <= 0;
    if (input) input.disabled = blocked || busy;
    if (sendBtn) sendBtn.disabled = blocked || busy;
    if (blocked) {
      showStatus(i18n.limit || "", "error");
      if (!fromPackFetch && packCfg && packCfg.enabled) {
        ensurePackCode(redeemCode);
      } else if (!packCfg || !packCfg.enabled) {
        setPackVisible(false);
      }
    } else {
      redeemCode = null;
      packRequested = false;
      setPackVisible(false);
      // Clear stale limit banner when credits are available again.
      if (statusEl && statusEl.classList.contains("is-error")) {
        const txt = statusEl.textContent || "";
        if (!txt || txt === (i18n.limit || "") || txt === (i18n.pack_loading || "")) {
          showStatus("", "");
        }
      }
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
    statusEl.hidden = false;
    statusEl.textContent = text;
    statusEl.className = "astro-chat-status is-" + (kind || "info");
  }

  function appendMessage(role, text) {
    if (!messages || !text) return;
    const row = document.createElement("div");
    row.className = "astro-chat-bubble is-" + role;
    row.textContent = text;
    messages.appendChild(row);
    messages.scrollTop = messages.scrollHeight;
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
  // Re-read server credits after Activar (person-scoped bonus) without full reload races.
  refreshQuotaFromServer();

  openBtn &&
    openBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      setOpen(!root.classList.contains("is-open"));
    });
  closeBtn && closeBtn.addEventListener("click", () => setOpen(false));
  backdrop && backdrop.addEventListener("click", () => setOpen(false));
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && root.classList.contains("is-open")) {
      setOpen(false);
    }
  });

  packCopyBtn &&
    packCopyBtn.addEventListener("click", async () => {
      if (!redeemCode) return;
      try {
        await navigator.clipboard.writeText(redeemCode);
        packCopyBtn.textContent = i18n.pack_copied || "Copied";
        setTimeout(() => {
          packCopyBtn.textContent = i18n.pack_copy || "Copy";
        }, 1600);
      } catch (_) {
        // Fallback: select code text
        const range = document.createRange();
        range.selectNodeContents(packCodeEl);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
      }
    });

  form &&
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (busy) return;
      if (remaining() <= 0) {
        showStatus(i18n.limit || "", "error");
        syncQuotaUi();
        return;
      }

      const message = (input.value || "").trim();
      if (!message) return;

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
            showStatus(data.message || i18n.limit || "", "error");
            await ensurePackCode(data.redeem_code || null);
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
