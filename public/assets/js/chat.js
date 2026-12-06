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
  const limit = Number(boot.limit) || 3;
  const i18n = boot.i18n || {};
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

  let conversationId = null;
  let busy = false;
  // Soft limit per normalized birth-form name: same name keeps count; new name resets.
  let used = Math.max(
    Number(boot.used) || 0,
    readStoredUsed(personKey)
  );
  used = Math.min(limit, Math.max(0, used));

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
    if (storedKey !== key) return 0; // different person → fresh 3 queries
    return Math.max(0, parseInt(data.u, 10) || 0);
  }

  function persistUsed(next) {
    used = Math.min(limit, Math.max(0, next));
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

  function syncQuotaUi() {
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
            persistUsed(limit);
            showStatus(data.message || i18n.limit || "", "error");
          } else {
            showStatus(data.message || i18n.error || "", "error");
          }
          return;
        }

        if (!statelessChart && data.conversation_id) {
          conversationId = data.conversation_id;
        }
        if (data.quota && typeof data.quota.used === "number") {
          persistUsed(data.quota.used);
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
