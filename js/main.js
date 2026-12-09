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
    if (input.type === "checkbox") return "Serve il consenso per poterti ricontattare.";
    for (const key of Object.keys(MESSAGES)) if (v[key]) return MESSAGES[key];
    return "Valore non valido.";
  };

  const validateField = (input) => {
    const field = input.closest(".field");
    const box = field && field.querySelector(".field__error");
    const message = errorFor(input);
    if (field) field.classList.toggle("has-error", Boolean(message));
    if (box) box.textContent = message;
    input.setAttribute("aria-invalid", message ? "true" : "false");
    return !message;
  };

  const controls = Array.from(
    form.querySelectorAll("input[required], select[required], textarea[required]")
  );

  controls.forEach((input) => {
    input.addEventListener("blur", () => validateField(input));
    input.addEventListener("input", () => {
      if (input.getAttribute("aria-invalid") === "true") validateField(input);
    });
  });

  // Esito dopo un invio senza JavaScript (redirect da preventivo.php)
  const esito = new URLSearchParams(window.location.search).get("esito");
  if (esito === "ok") showStatus("ok", "Richiesta inviata. Ti ricontatteremo entro 2 giorni lavorativi.");
  if (esito === "errore") showStatus("error", "Invio non riuscito. Riprova o scrivici direttamente via email.");

  form.addEventListener("submit", async (event) => {
    event.preventDefault();

    const invalid = controls.filter((input) => !validateField(input));
    if (invalid.length) {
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
      showStatus("ok", "Richiesta inviata. Ti ricontatteremo entro 2 giorni lavorativi.");
    } catch (error) {
      showStatus("error", `${error.message} Riprova tra poco o scrivici direttamente via email.`);
    } finally {
      submit.removeAttribute("aria-busy");
      submit.disabled = false;
      status.focus();
    }
  });
})();
