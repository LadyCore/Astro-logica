(() => {
  const root = document.getElementById("productos-root");
  if (!root) return;

  let boot;
  try {
    boot = JSON.parse(root.getAttribute("data-boot") || "{}");
  } catch (_) {
    return;
  }

  const i18n = boot.i18n || {};
  const chatPack = boot.chat_pack && typeof boot.chat_pack === "object" ? boot.chat_pack : {};
  const nameInput = document.getElementById("productos-chat-name");
  const chatCta = document.getElementById("productos-chat-cta");
  const horoscopeCta = document.getElementById("productos-horoscope-cta");
  const chatStatus = document.getElementById("productos-chat-status");
  const horoscopeStatus = document.getElementById("productos-horoscope-status");

  const LS_CHAT_FP = "astro_chat_fp";
  const LS_HOROSCOPE_FP = "astro_horoscope_fp";
  const LS_CHAT_NAME = "astro_productos_chat_name";

  try {
    const saved = localStorage.getItem(LS_CHAT_NAME);
    if (nameInput && saved) nameInput.value = saved;
  } catch (_) {}

  if (nameInput) {
    nameInput.addEventListener("change", persistName);
    nameInput.addEventListener("blur", persistName);
  }

  if (chatCta) {
    chatCta.addEventListener("click", () => buyChat());
  }
  if (horoscopeCta) {
    horoscopeCta.addEventListener("click", () => buyHoroscope());
  }

  function persistName() {
    if (!nameInput) return;
    try {
      localStorage.setItem(LS_CHAT_NAME, nameInput.value.trim());
    } catch (_) {}
  }

  function setStatus(el, text) {
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || "";
  }

  function setBusy(btn, busy) {
    if (!btn) return;
    btn.disabled = busy || !chatPack.enabled;
    btn.textContent = busy
      ? i18n.loading || "…"
      : chatPack.enabled
        ? i18n.cta || btn.textContent
        : i18n.unavailable || btn.textContent;
  }

  async function buyChat() {
    if (!chatCta || chatCta.disabled) return;
    const name = nameInput ? nameInput.value.trim() : "";
    if (!name) {
      setStatus(chatStatus, i18n.name_required || "");
      if (nameInput) nameInput.focus();
      return;
    }
    persistName();
    setBusy(chatCta, true);
    setStatus(chatStatus, "");
    try {
      const res = await fetch(boot.chat_pack_endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          fingerprint: ensureChatFingerprint(),
          person_name: name,
          advance_purchase: true,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (data.checkout_url) {
        window.location.href = data.checkout_url;
        return;
      }
      setStatus(
        chatStatus,
        data.message || (data.code === "pack_not_configured" ? i18n.unavailable : i18n.error) || ""
      );
    } catch (_) {
      setStatus(chatStatus, i18n.error || "");
    } finally {
      setBusy(chatCta, false);
    }
  }

  async function buyHoroscope() {
    if (!horoscopeCta || horoscopeCta.disabled) return;
    setBusy(horoscopeCta, true);
    setStatus(horoscopeStatus, "");
    try {
      const res = await fetch(boot.horoscope_pack_endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          fingerprint: ensureHoroscopeFingerprint(),
          advance_purchase: true,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (data.checkout_url) {
        window.location.href = data.checkout_url;
        return;
      }
      setStatus(
        horoscopeStatus,
        data.message || (data.code === "pack_not_configured" ? i18n.unavailable : i18n.error) || ""
      );
    } catch (_) {
      setStatus(horoscopeStatus, i18n.error || "");
    } finally {
      setBusy(horoscopeCta, false);
    }
  }

  function ensureChatFingerprint() {
    try {
      const cached = localStorage.getItem(LS_CHAT_FP);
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
    const fp = ("fp" + (hash >>> 0).toString(16) + parts.length.toString(16)).slice(0, 32);
    try {
      localStorage.setItem(LS_CHAT_FP, fp);
    } catch (_) {}
    return fp;
  }

  function ensureHoroscopeFingerprint() {
    try {
      let fp = localStorage.getItem(LS_HOROSCOPE_FP);
      if (!fp || !/^[a-zA-Z0-9_-]{8,64}$/.test(fp)) {
        fp =
          "h" +
          Math.random().toString(36).slice(2) +
          Date.now().toString(36) +
          Math.random().toString(36).slice(2);
        fp = fp.replace(/[^a-zA-Z0-9_-]/g, "").slice(0, 48);
        localStorage.setItem(LS_HOROSCOPE_FP, fp);
      }
      return fp;
    } catch (_) {
      return "anon" + Date.now().toString(36);
    }
  }
})();
