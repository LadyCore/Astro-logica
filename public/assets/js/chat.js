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

  const LS_USED = "astro_chat_used";
  const LS_FP = "astro_chat_fp";
  const COOKIE_USED = "astro_chat_used";
  const limit = Number(boot.limit) || 3;
  const i18n = boot.i18n || {};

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
  let used = Math.max(
    Number(boot.used) || 0,
    readLocalUsed(),
    readCookieUsed()
  );
  used = Math.min(limit, Math.max(0, used));

  const fingerprint = ensureFingerprint();

  function remaining() {
    return Math.max(0, limit - used);
  }

  function readLocalUsed() {
    try {
      return Math.max(0, parseInt(localStorage.getItem(LS_USED) || "0", 10) || 0);
    } catch (_) {
      return 0;
    }
  }

  function readCookieUsed() {
    const m = document.cookie.match(/(?:^|;\s*)astro_chat_used=(\d+)/);
    return m ? Math.max(0, parseInt(m[1], 10) || 0) : 0;
  }

  function persistUsed(next) {
    used = Math.min(limit, Math.max(0, next));
    try {
      localStorage.setItem(LS_USED, String(used));
    } catch (_) {}
    document.cookie =
      COOKIE_USED + "=" + used + ";path=/;max-age=2592000;samesite=lax";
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
    openBtn.classList.remove("is-enter");
    // Force reflow so the entrance bounce runs every time the FAB appears.
    void openBtn.offsetWidth;
    openBtn.classList.add("is-enter");
    openBtn.addEventListener(
      "animationend",
      () => openBtn.classList.remove("is-enter"),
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
        const res = await fetch(boot.endpoint, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify({
            message,
            profile: boot.profile,
            locale: boot.locale || "es",
            conversation_id: conversationId,
            fingerprint,
            idempotency_key: idempotency,
          }),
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

        if (data.conversation_id) {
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
