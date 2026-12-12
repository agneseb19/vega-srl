/* Vega SRL — menu mobile e invio del form preventivo. Nessuna dipendenza. */

(() => {
  "use strict";

  /* ---------- Menu mobile ---------- */

  const toggle = document.querySelector(".nav-toggle");
  const nav = document.getElementById("site-nav");

  if (toggle && nav) {
    const label = toggle.querySelector(".nav-toggle__label");

    const setOpen = (open) => {
      toggle.setAttribute("aria-expanded", String(open));
      nav.classList.toggle("is-open", open);
      if (label) label.textContent = open ? "Chiudi" : "Menu";
    };

    toggle.addEventListener("click", () => {
      setOpen(toggle.getAttribute("aria-expanded") !== "true");
    });

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && nav.classList.contains("is-open")) {
        setOpen(false);
        toggle.focus();
      }
    });

    window.matchMedia("(min-width: 60.0625rem)").addEventListener("change", (mq) => {
      if (mq.matches) setOpen(false);
    });
  }

  /* ---------- Tragitto da Tivoli (home) ---------- */

  const planner = document.querySelector(".planner");

  if (planner) {
    const options = planner.querySelectorAll(".planner__option");
    const road = planner.querySelector(".planner__road");
    const out = (name) => planner.querySelectorAll(`[data-out="${name}"]`);

    const choose = (option) => {
      const { city, km, time } = option.dataset;
      options.forEach((o) => o.setAttribute("aria-pressed", String(o === option)));
      out("city").forEach((el) => { el.textContent = city; });
      out("km").forEach((el) => { el.textContent = km; });
      out("time").forEach((el) => { el.textContent = time; });
      out("link").forEach((el) => {
        el.href = `contatti.html?destinazione=${encodeURIComponent(city)}#preventivo`;
      });
      if (road) {
        road.classList.remove("is-drawing");
        void road.offsetWidth; // riavvia l'animazione
        road.classList.add("is-drawing");
      }
    };

    options.forEach((option) => option.addEventListener("click", () => choose(option)));
  }

  /* ---------- Servizi: indice che segue lo scorrimento laterale (telefono) ---------- */

  const svcNav = document.querySelector(".svc-nav");
  const svcTrack = document.querySelector(".section--services .stack");

  if (svcNav && svcTrack) {
    const links = Array.from(svcNav.querySelectorAll("a"));
    const cards = links.map((a) => document.querySelector(a.getAttribute("href")));
    const isCarousel = () => svcTrack.scrollWidth > svcTrack.clientWidth + 1;

    const setCurrent = (index) => {
      links.forEach((a, i) => {
        if (i === index) a.setAttribute("aria-current", "true");
        else a.removeAttribute("aria-current");
      });
      const link = links[index];
      svcNav.scrollTo({ left: link.offsetLeft - svcNav.clientWidth / 2 + link.offsetWidth / 2, behavior: "smooth" });
    };

    links.forEach((a, i) => {
      a.addEventListener("click", (event) => {
        if (!isCarousel() || !cards[i]) return;
        event.preventDefault();
        const padding = parseFloat(getComputedStyle(svcTrack).scrollPaddingLeft) || 0;
        svcTrack.scrollTo({ left: cards[i].offsetLeft - padding, behavior: "smooth" });
      });
    });

    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting && isCarousel()) setCurrent(cards.indexOf(entry.target));
        });
      },
      { root: svcTrack, threshold: 0.6 }
    );
    cards.forEach((card) => card && observer.observe(card));
  }

  /* ---------- Form preventivo ---------- */

  const form = document.getElementById("quote-form");
  if (!form) return;

  const status = document.getElementById("form-status");
  const submit = form.querySelector('[type="submit"]');
  const startedAt = form.querySelector('[name="t"]');

  // Destinazione scelta in home (contatti.html?destinazione=…)
  const destParam = new URLSearchParams(window.location.search).get("destinazione");
  const destField = form.querySelector('[name="destinazione"]');
  if (destParam && destField && !destParam.startsWith("Un'altra")) destField.value = destParam;
  if (startedAt) startedAt.value = String(Date.now());

  const MESSAGES = {
    valueMissing: "Campo obbligatorio.",
    typeMismatch: "Inserisci un indirizzo email valido.",
    patternMismatch: "Controlla il formato.",
    tooShort: "Testo troppo breve.",
  };

  const showStatus = (type, text) => {
    status.className = `form-status form-status--${type}`;
    status.textContent = text;
  };

  const errorFor = (input) => {
    const v = input.validity;
    if (v.valid) return "";
    if (input.type === "radio") return "Sceglietene uno.";
    for (const key of Object.keys(MESSAGES)) if (v[key]) return MESSAGES[key];
    return "Valore non valido.";
  };

  const validateField = (input) => {
    const field = input.closest(".field");
    const box = field && field.querySelector(".field__error");
    const message = errorFor(input);
    if (field) field.classList.toggle("has-error", Boolean(message));
    if (box) box.textContent = message;
    if (input.type === "radio") {
      const group = field && field.matches('[role="radiogroup"]') ? field : input;
      group.setAttribute("aria-invalid", message ? "true" : "false");
    } else {
      input.setAttribute("aria-invalid", message ? "true" : "false");
    }
    return !message;
  };

  // Un solo controllo per gruppo di scelte: il primo radio obbligatorio
  const requiredIn = (root) =>
    Array.from(root.querySelectorAll("input[required], select[required], textarea[required]"));

  const controls = requiredIn(form);

  controls.forEach((input) => {
    if (input.type === "radio") {
      form.querySelectorAll(`input[name="${input.name}"]`).forEach((radio) =>
        radio.addEventListener("change", () => validateField(input))
      );
      return;
    }
    input.addEventListener("blur", () => validateField(input));
    input.addEventListener("input", () => {
      if (input.getAttribute("aria-invalid") === "true") validateField(input);
    });
  });

  /* Passi: con JavaScript si vede un passo alla volta; senza, tutto il modulo */

  const steps = Array.from(form.querySelectorAll("[data-step]"));
  const progress = document.querySelector(".progress");
  const quote = form.closest(".quote");
  let current = 0;

  const showStep = (index, { focus = true } = {}) => {
    current = index;
    steps.forEach((step, i) => { step.hidden = i !== index; });
    if (progress) {
      Array.from(progress.children).forEach((li, i) => {
        li.classList.toggle("is-current", i === index);
        li.classList.toggle("is-done", i < index);
      });
    }
    if (!focus) return;
    const barHeight = document.querySelector(".bar")?.offsetHeight || 0;
    if (quote && quote.getBoundingClientRect().top < barHeight) {
      quote.scrollIntoView({ behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
    }
    steps[index].querySelector(".step__title").focus({ preventScroll: true });
  };

  const stepIsValid = (step) => {
    const invalid = requiredIn(step).filter((input) => !validateField(input));
    if (invalid.length) invalid[0].focus();
    return !invalid.length;
  };

  if (steps.length > 1) {
    form.classList.add("is-stepped");
    if (progress) progress.hidden = false;
    showStep(0, { focus: false });

    form.addEventListener("click", (event) => {
      const nav = event.target.closest("[data-nav]");
      if (!nav) return;
      if (nav.dataset.nav === "back") showStep(Math.max(0, current - 1));
      if (nav.dataset.nav === "next" && stepIsValid(steps[current])) showStep(current + 1);
    });
  }

  // Recapiti mostrati con ogni errore di invio, così la richiesta non va persa
  const CONTACTS = "Scrivici a info@vegalogisticsolution.com o chiamaci al +39 347 303 5212 o al +39 393 565 7724.";

  // Esito dopo un invio senza JavaScript (redirect da preventivo.php)
  const esito = new URLSearchParams(window.location.search).get("esito");
  if (esito === "ok") showStatus("ok", "Richiesta inviata. Ti ricontatteremo entro 2 giorni lavorativi.");
  if (esito === "errore") showStatus("error", `Invio non riuscito. ${CONTACTS}`);

  form.addEventListener("submit", async (event) => {
    event.preventDefault();

    const invalid = controls.filter((input) => !validateField(input));
    if (invalid.length) {
      const stepWithError = steps.findIndex((step) => step.contains(invalid[0]));
      if (form.classList.contains("is-stepped") && stepWithError !== current) showStep(stepWithError);
      invalid[0].focus();
      showStatus("error", "Alcuni campi vanno completati prima dell'invio.");
      return;
    }

    submit.setAttribute("aria-busy", "true");
    submit.disabled = true;
    showStatus("ok", "Invio in corso…");

    try {
      const response = await fetch(form.action, {
        method: "POST",
        body: new FormData(form),
        headers: { Accept: "application/json" },
      });
      const data = await response.json().catch(() => ({}));

      if (!response.ok || !data.ok) {
        throw new Error(data.message || "Invio non riuscito.");
      }

      form.reset();
      if (startedAt) startedAt.value = String(Date.now());
      if (form.classList.contains("is-stepped")) showStep(0, { focus: false });
      showStatus("ok", "Richiesta inviata. Ti ricontatteremo entro 2 giorni lavorativi.");
    } catch (error) {
      // TypeError = rete assente o server irraggiungibile: il suo testo è tecnico e in inglese
      const reason = error instanceof TypeError ? "Invio non riuscito: il server non risponde." : error.message;
      showStatus("error", `${reason} ${CONTACTS}`);
    } finally {
      submit.removeAttribute("aria-busy");
      submit.disabled = false;
      status.focus();
    }
  });
})();
