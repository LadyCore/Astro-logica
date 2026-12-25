(() => {
  const root = document.documentElement;
  const toggle = document.getElementById("theme-toggle");

  const current = () => root.getAttribute("data-theme") || "dark";

  const setTheme = (theme) => {
    root.setAttribute("data-theme", theme);
    try {
      localStorage.setItem("astro-theme", theme);
    } catch (_) {}
    drawStars();
  };

  if (toggle) {
    toggle.addEventListener("click", () => {
      setTheme(current() === "dark" ? "light" : "dark");
    });
  }

  // Language preference (cookie + localStorage); server renders via ?lang=
  document.querySelectorAll(".lang-btn[data-lang]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const next = btn.getAttribute("data-lang");
      if (next !== "es" && next !== "en") return;
      try {
        localStorage.setItem("astro-lang", next);
        document.cookie = `astro_lang=${next};path=/;max-age=31536000;samesite=lax`;
      } catch (_) {}
    });
  });
  try {
    const serverLang = document.documentElement.getAttribute("data-lang") || "es";
    localStorage.setItem("astro-lang", serverLang);
  } catch (_) {}

  // Nav dropdowns (Cartas, Tu Horóscopo, Productos, …)
  const dropdowns = Array.from(document.querySelectorAll(".nav-dropdown"));
  const closeAllDrops = (except) => {
    dropdowns.forEach((drop) => {
      if (except && drop === except) return;
      const btn = drop.querySelector(".nav-dropdown-toggle");
      const menu = drop.querySelector(".nav-dropdown-menu");
      drop.classList.remove("is-open");
      if (btn) btn.setAttribute("aria-expanded", "false");
      if (menu) menu.hidden = true;
    });
  };
  dropdowns.forEach((drop) => {
    const dropBtn = drop.querySelector(".nav-dropdown-toggle");
    const dropMenu = drop.querySelector(".nav-dropdown-menu");
    if (!dropBtn || !dropMenu) return;
    const closeDrop = () => {
      drop.classList.remove("is-open");
      dropBtn.setAttribute("aria-expanded", "false");
      dropMenu.hidden = true;
    };
    const openDrop = () => {
      closeAllDrops(drop);
      drop.classList.add("is-open");
      dropBtn.setAttribute("aria-expanded", "true");
      dropMenu.hidden = false;
    };
    dropBtn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (drop.classList.contains("is-open")) closeDrop();
      else openDrop();
    });
  });
  document.addEventListener("click", (e) => {
    const hit = dropdowns.some((drop) => drop.contains(e.target));
    if (!hit) closeAllDrops();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") closeAllDrops();
  });

  // Sign picker: keep .is-selected in sync with the checked radio (desktop + mobile).
  document.querySelectorAll(".sign-picker").forEach((picker) => {
    const syncSelected = () => {
      picker.querySelectorAll(".sign-chip").forEach((chip) => {
        const input = chip.querySelector('input[type="radio"]');
        const on = !!(input && input.checked);
        chip.classList.toggle("is-selected", on);
        chip.setAttribute("aria-selected", on ? "true" : "false");
      });
    };
    picker.addEventListener("change", syncSelected);
    picker.addEventListener("click", (e) => {
      const chip = e.target && e.target.closest ? e.target.closest(".sign-chip") : null;
      if (!chip || !picker.contains(chip)) return;
      const input = chip.querySelector('input[type="radio"]');
      if (input && !input.checked) {
        input.checked = true;
        input.dispatchEvent(new Event("change", { bubbles: true }));
      }
      syncSelected();
    });
    syncSelected();
  });

  const canvas = document.getElementById("starfield");
  let ctx;
  let stars = [];
  let w = 0;
  let h = 0;

  function resize() {
    if (!canvas) return;
    w = canvas.width = window.innerWidth * devicePixelRatio;
    h = canvas.height = window.innerHeight * devicePixelRatio;
    canvas.style.width = window.innerWidth + "px";
    canvas.style.height = window.innerHeight + "px";
    seed();
  }

  function seed() {
    const count = Math.min(180, Math.floor((w * h) / 16000));
    stars = Array.from({ length: count }, () => ({
      x: Math.random() * w,
      y: Math.random() * h,
      r: Math.random() * 1.35 * devicePixelRatio + 0.25,
      a: Math.random() * 0.75 + 0.2,
      s: Math.random() * 0.012 + 0.003,
      p: Math.random() * Math.PI * 2,
      gold: Math.random() > 0.82,
    }));
  }

  function drawStars() {
    if (!canvas || !ctx) return;
    const light = current() === "light";
    ctx.clearRect(0, 0, w, h);
    for (const star of stars) {
      const twinkle = 0.55 + Math.sin(performance.now() * star.s + star.p) * 0.45;
      ctx.beginPath();
      if (light) {
        ctx.fillStyle = star.gold
          ? `rgba(138, 106, 50, ${star.a * twinkle * 0.45})`
          : `rgba(60, 45, 25, ${star.a * twinkle * 0.35})`;
      } else {
        ctx.fillStyle = star.gold
          ? `rgba(228, 196, 138, ${star.a * twinkle})`
          : `rgba(180, 210, 255, ${star.a * twinkle * 0.75})`;
      }
      ctx.arc(star.x, star.y, star.r, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  function loop() {
    drawStars();
    requestAnimationFrame(loop);
  }

  if (canvas) {
    ctx = canvas.getContext("2d");
    resize();
    loop();
    window.addEventListener("resize", () => {
      clearTimeout(window.__astroResize);
      window.__astroResize = setTimeout(resize, 120);
    });
  }
})();
